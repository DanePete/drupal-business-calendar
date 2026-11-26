<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Engine;

use Drupal\business_calendar\Model\CalendarDate;
use Drupal\business_calendar\Model\Holiday;

/**
 * One calendar year of opening hours and business days, precomputed.
 *
 * The calculator answers every question from these: a lookup is an array
 * access, and counting business days between two dates is a subtraction of
 * running totals, so even a span of centuries costs one step per year.
 *
 * Instances are immutable and serializable, which is what lets the
 * calculator cache them per calendar and year.
 *
 * @internal
 *   Use \Drupal\business_calendar\BusinessCalendarCalculatorInterface.
 */
final class YearSchedule {

  /**
   * The day number of 1 January.
   */
  private readonly int $firstDay;

  /**
   * The number of days in the year.
   */
  private readonly int $length;

  /**
   * The ISO weekday of 1 January.
   */
  private readonly int $firstWeekday;

  /**
   * One character per day: "1" for a business day, "0" otherwise.
   */
  private readonly string $flags;

  /**
   * Business days before each day of the year, one extra for the total.
   *
   * Packed as unsigned 16-bit integers, which keeps a cached year to a few
   * hundred bytes instead of several kilobytes.
   */
  private readonly string $runningTotal;

  /**
   * Opening hours for days whose hours differ from the weekly pattern.
   *
   * @var array<int, list<\Drupal\business_calendar\Model\TimeRange>>
   */
  private readonly array $exceptions;

  /**
   * Holidays affecting each day, as indexes into $holidays, keyed by day.
   *
   * @var array<int, list<int>>
   */
  private readonly array $holidaysByDay;

  /**
   * Builds a year.
   *
   * @param int $year
   *   The year.
   * @param array<int, list<\Drupal\business_calendar\Model\TimeRange>> $weeklyHours
   *   Opening hours keyed by ISO weekday, 1 (Monday) to 7 (Sunday).
   * @param list<\Drupal\business_calendar\Model\Holiday> $holidays
   *   Holidays affecting at least one date in the year, in the calendar's
   *   order. When a date has both a closure and special hours, the closure
   *   wins; when it has special hours from two holidays, the first wins.
   */
  public function __construct(
    public readonly int $year,
    private readonly array $weeklyHours,
    private readonly array $holidays,
  ) {
    $first = CalendarDate::create($year, 1, 1);
    $this->firstDay = $first->toDayNumber();
    $this->length = CalendarDate::isLeapYear($year) ? 366 : 365;
    $this->firstWeekday = $first->isoWeekday();

    $closed = [];
    $special = [];
    $byDay = [];
    foreach ($holidays as $index => $holiday) {
      foreach ($holiday->getAffectedDates() as $date) {
        if ($date->year !== $year) {
          continue;
        }
        $offset = $date->toDayNumber() - $this->firstDay;
        $byDay[$offset][] = $index;
        if ($holiday->isClosure()) {
          $closed[$offset] = TRUE;
        }
        elseif (!isset($special[$offset])) {
          $special[$offset] = $holiday->hours;
        }
      }
    }

    $exceptions = [];
    $flags = '';
    $total = 0;
    $running = '';
    $weekday = $this->firstWeekday;
    for ($offset = 0; $offset < $this->length; $offset++) {
      if (isset($closed[$offset])) {
        $hours = [];
        $exceptions[$offset] = [];
      }
      elseif (isset($special[$offset])) {
        $hours = $special[$offset];
        $exceptions[$offset] = $hours;
      }
      else {
        $hours = $weeklyHours[$weekday] ?? [];
      }
      $running .= pack('n', $total);
      $isBusinessDay = $hours !== [];
      $flags .= $isBusinessDay ? '1' : '0';
      $total += $isBusinessDay ? 1 : 0;
      $weekday = $weekday === 7 ? 1 : $weekday + 1;
    }
    $running .= pack('n', $total);

    $this->flags = $flags;
    $this->runningTotal = $running;
    $this->exceptions = $exceptions;
    $this->holidaysByDay = $byDay;
  }

  /**
   * Returns the number of days in the year.
   */
  public function getLength(): int {
    return $this->length;
  }

  /**
   * Returns the zero-based position of a date in the year.
   *
   * @throws \InvalidArgumentException
   *   When the date is in another year.
   */
  public function indexOf(CalendarDate $date): int {
    if ($date->year !== $this->year) {
      throw new \InvalidArgumentException(sprintf('%s is not in %d.', $date, $this->year));
    }
    return $date->toDayNumber() - $this->firstDay;
  }

  /**
   * Returns the date at a zero-based position in the year.
   */
  public function dateAt(int $index): CalendarDate {
    return CalendarDate::fromDayNumber($this->firstDay + $index);
  }

  /**
   * Returns whether the date at a position is a business day.
   */
  public function isBusinessDayAt(int $index): bool {
    return ($this->flags[$index] ?? '0') === '1';
  }

  /**
   * Returns the opening hours of the date at a position.
   *
   * @return list<\Drupal\business_calendar\Model\TimeRange>
   *   The hours, in order; empty when closed all day.
   */
  public function hoursAt(int $index): array {
    if (array_key_exists($index, $this->exceptions)) {
      return $this->exceptions[$index];
    }
    $weekday = (($this->firstWeekday - 1 + $index) % 7) + 1;
    return $this->weeklyHours[$weekday] ?? [];
  }

  /**
   * Returns the holidays affecting the date at a position.
   *
   * @return list<\Drupal\business_calendar\Model\Holiday>
   *   The holidays, closures and special hours alike.
   */
  public function holidaysAt(int $index): array {
    return array_map(fn (int $i): Holiday => $this->holidays[$i], $this->holidaysByDay[$index] ?? []);
  }

  /**
   * Returns the holidays affecting any date in the year.
   *
   * @return list<\Drupal\business_calendar\Model\Holiday>
   *   The holidays.
   */
  public function getHolidays(): array {
    return $this->holidays;
  }

  /**
   * Returns whether every day of the year is open from 00:00 to 24:00.
   *
   * A search for the next closing time skips such a year whole.
   */
  public function isOpenAroundTheClock(): bool {
    foreach ($this->exceptions as $hours) {
      if (!self::isWholeDay($hours)) {
        return FALSE;
      }
    }
    for ($weekday = 1; $weekday <= 7; $weekday++) {
      if (!self::isWholeDay($this->weeklyHours[$weekday] ?? [])) {
        return FALSE;
      }
    }
    return TRUE;
  }

  /**
   * Returns whether a day's hours are exactly 00:00-24:00.
   *
   * @param list<\Drupal\business_calendar\Model\TimeRange> $hours
   *   The day's hours.
   */
  private static function isWholeDay(array $hours): bool {
    return count($hours) === 1 && $hours[0]->start === 0 && $hours[0]->end === 1440;
  }

  /**
   * Returns the number of business days in the year.
   */
  public function count(): int {
    return $this->totalBefore($this->length);
  }

  /**
   * Counts business days between two positions, both included.
   *
   * Positions are clamped to the year; an empty range counts zero.
   */
  public function countBetween(int $from, int $to): int {
    $from = max(0, $from);
    $to = min($this->length - 1, $to);
    if ($to < $from) {
      return 0;
    }
    return $this->totalBefore($to + 1) - $this->totalBefore($from);
  }

  /**
   * Returns the number of business days before a position.
   */
  private function totalBefore(int $index): int {
    $value = unpack('n', $this->runningTotal, $index * 2);
    return is_array($value) ? (int) $value[1] : 0;
  }

  /**
   * Finds the nth business day from a position, moving one way.
   *
   * @param int $start
   *   The position to start from; it counts if it is a business day.
   * @param int $n
   *   Which business day to find, 1 or more.
   * @param int $direction
   *   One to move forward, minus one to move back.
   *
   * @return int|null
   *   The position, or NULL when the year runs out first.
   */
  public function findNth(int $start, int $n, int $direction): ?int {
    for ($index = $start; $index >= 0 && $index < $this->length; $index += $direction) {
      if ($this->flags[$index] === '1' && --$n === 0) {
        return $index;
      }
    }
    return NULL;
  }

  /**
   * Returns the weekly opening hours the year was built with.
   *
   * @return array<int, list<\Drupal\business_calendar\Model\TimeRange>>
   *   Hours keyed by ISO weekday.
   */
  public function getWeeklyHours(): array {
    return $this->weeklyHours;
  }

}
