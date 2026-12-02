<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Model;

/**
 * A calendar date with no time and no time zone.
 *
 * Business-day questions are about dates on a wall calendar, not instants.
 * Modelling them with \DateTime invites the classic bugs: "+1 day" across a
 * DST change, or a UTC midnight that is still yesterday in Chicago. This value
 * object does date arithmetic on a day count, so neither can happen.
 *
 * Dates use the proleptic Gregorian calendar and are limited to the years
 * 1 to 9999, the range \DateTimeImmutable can format.
 */
final class CalendarDate implements \Stringable, \JsonSerializable {

  /**
   * Days between 0000-03-01 and 1970-01-01 in the civil algorithm below.
   */
  private const EPOCH_SHIFT = 719468;

  /**
   * Constructs a date. Use the static factories, which validate input.
   *
   * @param int $year
   *   The year, 1 to 9999.
   * @param int $month
   *   The month, 1 to 12.
   * @param int $day
   *   The day of the month.
   */
  private function __construct(
    public readonly int $year,
    public readonly int $month,
    public readonly int $day,
  ) {}

  /**
   * Creates a date from its parts.
   *
   * @throws \InvalidArgumentException
   *   When the parts do not form a real date between 0001-01-01 and
   *   9999-12-31.
   */
  public static function create(int $year, int $month, int $day): self {
    if ($year < 1 || $year > 9999 || !checkdate($month, $day, $year)) {
      throw new \InvalidArgumentException(sprintf('%04d-%02d-%02d is not a valid date between 0001-01-01 and 9999-12-31.', $year, $month, $day));
    }
    return new self($year, $month, $day);
  }

  /**
   * Creates a date from a strict ISO 8601 "YYYY-MM-DD" string.
   *
   * @throws \InvalidArgumentException
   *   When the string is not a valid date in that exact format.
   */
  public static function fromString(string $date): self {
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $matches)) {
      throw new \InvalidArgumentException(sprintf('"%s" is not a date in YYYY-MM-DD format.', $date));
    }
    return self::create((int) $matches[1], (int) $matches[2], (int) $matches[3]);
  }

  /**
   * Returns the calendar date of an instant as seen in a time zone.
   *
   * @param \DateTimeInterface $instant
   *   The instant.
   * @param \DateTimeZone|null $timezone
   *   The time zone whose wall calendar decides the date. NULL uses the
   *   instant's own time zone.
   */
  public static function fromDateTime(\DateTimeInterface $instant, ?\DateTimeZone $timezone = NULL): self {
    $local = \DateTimeImmutable::createFromInterface($instant);
    if ($timezone !== NULL) {
      $local = $local->setTimezone($timezone);
    }
    return self::create((int) $local->format('Y'), (int) $local->format('n'), (int) $local->format('j'));
  }

  /**
   * Creates a date from a count of days since 1970-01-01.
   *
   * @throws \InvalidArgumentException
   *   When the result falls outside the years 1 to 9999.
   */
  public static function fromDayNumber(int $days): self {
    // Howard Hinnant's civil_from_days(); every intermediate is non-negative
    // for years 1 to 9999, so integer division is exact.
    $z = $days + self::EPOCH_SHIFT;
    if ($z < 0) {
      throw new \InvalidArgumentException('Day number is before 0001-01-01.');
    }
    $era = intdiv($z, 146097);
    $doe = $z - $era * 146097;
    $yoe = intdiv($doe - intdiv($doe, 1460) + intdiv($doe, 36524) - intdiv($doe, 146096), 365);
    $doy = $doe - (365 * $yoe + intdiv($yoe, 4) - intdiv($yoe, 100));
    $mp = intdiv(5 * $doy + 2, 153);
    $day = $doy - intdiv(153 * $mp + 2, 5) + 1;
    $month = $mp < 10 ? $mp + 3 : $mp - 9;
    $year = $yoe + $era * 400 + ($month <= 2 ? 1 : 0);
    return self::create($year, $month, $day);
  }

  /**
   * Returns the number of days between 1970-01-01 and this date.
   */
  public function toDayNumber(): int {
    // Howard Hinnant's days_from_civil().
    $y = $this->month <= 2 ? $this->year - 1 : $this->year;
    $era = intdiv($y, 400);
    $yoe = $y - $era * 400;
    $doy = intdiv(153 * ($this->month > 2 ? $this->month - 3 : $this->month + 9) + 2, 5) + $this->day - 1;
    $doe = $yoe * 365 + intdiv($yoe, 4) - intdiv($yoe, 100) + $doy;
    return $era * 146097 + $doe - self::EPOCH_SHIFT;
  }

  /**
   * Returns whether a year is a Gregorian leap year.
   */
  public static function isLeapYear(int $year): bool {
    return ($year % 4 === 0 && $year % 100 !== 0) || $year % 400 === 0;
  }

  /**
   * Returns the number of days in a month.
   */
  public static function daysInMonth(int $year, int $month): int {
    return match ($month) {
      2 => self::isLeapYear($year) ? 29 : 28,
      4, 6, 9, 11 => 30,
      default => 31,
    };
  }

  /**
   * Returns the ISO 8601 day of the week: 1 for Monday to 7 for Sunday.
   */
  public function isoWeekday(): int {
    // 1970-01-01 was a Thursday (ISO 4).
    return (($this->toDayNumber() % 7 + 7 + 3) % 7) + 1;
  }

  /**
   * Returns whether this date falls on a Saturday or a Sunday.
   */
  public function isWeekend(): bool {
    return $this->isoWeekday() >= 6;
  }

  /**
   * Returns the day of the year, 1 for 1 January.
   */
  public function dayOfYear(): int {
    return $this->toDayNumber() - self::create($this->year, 1, 1)->toDayNumber() + 1;
  }

  /**
   * Returns a date a number of calendar days away (negative goes back).
   *
   * @throws \InvalidArgumentException
   *   When the result falls outside the years 1 to 9999.
   */
  public function addDays(int $days): self {
    return $days === 0 ? $this : self::fromDayNumber($this->toDayNumber() + $days);
  }

  /**
   * Returns the number of calendar days from this date to another.
   *
   * Positive when $other is later.
   */
  public function daysUntil(CalendarDate $other): int {
    return $other->toDayNumber() - $this->toDayNumber();
  }

  /**
   * Compares two dates, returning -1, 0 or 1 like the spaceship operator.
   */
  public function compareTo(CalendarDate $other): int {
    return [$this->year, $this->month, $this->day] <=> [$other->year, $other->month, $other->day];
  }

  /**
   * Returns whether two dates are the same day.
   */
  public function equals(CalendarDate $other): bool {
    return $this->compareTo($other) === 0;
  }

  /**
   * Returns whether this date is earlier than another.
   */
  public function isBefore(CalendarDate $other): bool {
    return $this->compareTo($other) < 0;
  }

  /**
   * Returns whether this date is later than another.
   */
  public function isAfter(CalendarDate $other): bool {
    return $this->compareTo($other) > 0;
  }

  /**
   * Returns the instant at a wall-clock time on this date in a time zone.
   *
   * Two DST cases are resolved the same way in every time zone:
   * - A wall time that does not exist, because clocks spring forward, is the
   *   instant the clocks change: 02:30 on a day that jumps from 02:00 to
   *   03:00 is 03:00. A span that lies wholly inside the gap is therefore
   *   empty, and one that crosses it keeps exactly its existing wall times.
   * - A wall time that happens twice, because clocks fall back, is its first
   *   occurrence. PHP alone picks the first one west of Greenwich and the
   *   second one east of it, so this is resolved here.
   *
   * @param \DateTimeZone $timezone
   *   The time zone.
   * @param int $minutes
   *   Minutes after midnight, 0 to 1440. 1440 is midnight at the start of
   *   the next day.
   */
  public function atMinutes(\DateTimeZone $timezone, int $minutes = 0): \DateTimeImmutable {
    if ($minutes < 0 || $minutes > 1440) {
      throw new \InvalidArgumentException('Minutes after midnight must be between 0 and 1440.');
    }
    if ($minutes === 1440) {
      if ($this->year === 9999 && $this->month === 12 && $this->day === 31) {
        // There is no CalendarDate after 9999-12-31; PHP can still express
        // the instant a minute after 23:59.
        return $this->atMinutes($timezone, 1439)->modify('+60 seconds');
      }
      return $this->addDays(1)->atMinutes($timezone, 0);
    }
    // The wall-clock time as if it were UTC; each candidate offset that is
    // really in force at "wall - offset" gives one real occurrence.
    $wall = $this->toDayNumber() * 86400 + $minutes * 60;
    $transitions = $timezone->getTransitions($wall - 172800, $wall + 172800) ?: [];
    if ($transitions === []) {
      // A fixed offset such as "+05:30", or an abbreviation such as "EST",
      // never changes, and PHP lists no transitions for it.
      return (new \DateTimeImmutable('@' . ($wall - $timezone->getOffset(new \DateTimeImmutable('@' . $wall)))))->setTimezone($timezone);
    }
    $occurrences = [];
    foreach (array_unique(array_map(static fn (array $t): int => (int) $t['offset'], $transitions)) as $offset) {
      if ($timezone->getOffset(new \DateTimeImmutable('@' . ($wall - $offset))) === $offset) {
        $occurrences[] = $wall - $offset;
      }
    }
    if ($occurrences !== []) {
      return (new \DateTimeImmutable('@' . min($occurrences)))->setTimezone($timezone);
    }
    // In a spring-forward gap: the instant the clocks change.
    for ($i = 1; $i < count($transitions); $i++) {
      $before = (int) $transitions[$i - 1]['offset'];
      $after = (int) $transitions[$i]['offset'];
      $change = (int) $transitions[$i]['ts'];
      if ($after > $before && $wall >= $change + $before && $wall < $change + $after) {
        return (new \DateTimeImmutable('@' . $change))->setTimezone($timezone);
      }
    }
    throw new \LogicException(sprintf('Could not place %s %02d:%02d in %s.', $this->toString(), intdiv($minutes, 60), $minutes % 60, $timezone->getName()));
  }

  /**
   * Formats the date with a \DateTimeInterface::format() pattern.
   *
   * Time and time zone characters in the pattern describe midnight UTC and
   * carry no meaning.
   */
  public function format(string $format): string {
    return $this->atMinutes(new \DateTimeZone('UTC'))->format($format);
  }

  /**
   * Returns the date as "YYYY-MM-DD".
   */
  public function toString(): string {
    return sprintf('%04d-%02d-%02d', $this->year, $this->month, $this->day);
  }

  /**
   * {@inheritdoc}
   */
  public function __toString(): string {
    return $this->toString();
  }

  /**
   * {@inheritdoc}
   */
  public function jsonSerialize(): string {
    return $this->toString();
  }

}
