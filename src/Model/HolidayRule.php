<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Model;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A holiday rule: how one holiday or closure finds its date each year.
 *
 * Rules are stored in a calendar's configuration as plain arrays, keyed by
 * the rule's machine name. This class is their validated, typed form; its
 * array form (fromArray(), toArray()) carries the machine name as "id".
 * validate() is the single source of truth for what a valid rule is; the
 * configuration constraint, the forms and fromArray() all use it.
 */
final class HolidayRule {

  /**
   * The earliest year a rule can be computed for.
   */
  public const MIN_YEAR = Easter::FIRST_YEAR;

  /**
   * The latest year a rule can be computed for.
   */
  public const MAX_YEAR = 9999;

  /**
   * The largest offset in days. A year keeps every result near its own year.
   */
  public const MAX_OFFSET = 365;

  /**
   * The longest one-off closure, in days.
   */
  public const MAX_RANGE_DAYS = 366;

  /**
   * Configuration keys for weekdays, keyed by ISO weekday.
   */
  public const WEEKDAY_KEYS = [
    1 => 'monday',
    2 => 'tuesday',
    3 => 'wednesday',
    4 => 'thursday',
    5 => 'friday',
    6 => 'saturday',
    7 => 'sunday',
  ];

  /**
   * The configuration keys each rule type uses, besides the common ones.
   */
  private const TYPE_KEYS = [
    'fixed' => ['month', 'day'],
    'nth_weekday' => ['month', 'weekday', 'nth'],
    'last_weekday' => ['month', 'weekday'],
    'relative_weekday' => ['month', 'day', 'weekday', 'relation'],
    'easter' => ['easter_method'],
    'date' => ['date', 'end_date'],
  ];

  /**
   * Keys every rule may have.
   */
  private const COMMON_KEYS = ['id', 'label', 'type', 'observance', 'include_actual_date', 'hours'];

  /**
   * Keys only recurring rules may have.
   */
  private const RECURRING_KEYS = ['offset', 'weekday_shift', 'first_year', 'last_year', 'skip_years'];

  /**
   * Constructs a rule. Use fromArray(), which validates.
   *
   * @param string $id
   *   The rule's machine name, unique within its calendar.
   * @param string $label
   *   The holiday's name.
   * @param \Drupal\business_calendar\Model\RuleType $type
   *   How the date is found.
   * @param int|null $month
   *   The month, for month-based types.
   * @param int|null $day
   *   The day of the month, for fixed and relative-weekday rules.
   * @param int|null $weekday
   *   The ISO weekday (1 Monday to 7 Sunday), for weekday-based types.
   * @param int|null $nth
   *   Which occurrence of the weekday (1 to 5), for nth-weekday rules.
   * @param \Drupal\business_calendar\Model\WeekdayRelation|null $relation
   *   On or after, on or before, or nearest, for relative-weekday rules.
   * @param \Drupal\business_calendar\Model\EasterMethod $easterMethod
   *   Which Easter, for Easter rules.
   * @param int $offset
   *   Days added to the computed date, for recurring rules.
   * @param array<int, int> $weekdayShift
   *   Days added when the date (after the offset) falls on a weekday, keyed
   *   by ISO weekday, for recurring rules. Chile moves several holidays this
   *   way: Tuesday -1, Wednesday -2, Thursday -3, Friday 3.
   * @param \Drupal\business_calendar\Model\CalendarDate|null $date
   *   The first day, for one-off rules.
   * @param \Drupal\business_calendar\Model\CalendarDate|null $endDate
   *   The last day of a one-off range; NULL for a single day.
   * @param \Drupal\business_calendar\Model\Observance $observance
   *   What happens when the date falls at a weekend.
   * @param bool $includeActualDate
   *   Whether a moved holiday still affects its actual date.
   * @param int|null $firstYear
   *   The first year a recurring rule applies, if limited.
   * @param int|null $lastYear
   *   The last year a recurring rule applies, if limited.
   * @param list<int> $skipYears
   *   Years in which a recurring rule does not apply.
   * @param list<\Drupal\business_calendar\Model\TimeRange> $hours
   *   Special opening hours; empty means closed all day.
   */
  private function __construct(
    public readonly string $id,
    public readonly string $label,
    public readonly RuleType $type,
    public readonly ?int $month,
    public readonly ?int $day,
    public readonly ?int $weekday,
    public readonly ?int $nth,
    public readonly ?WeekdayRelation $relation,
    public readonly EasterMethod $easterMethod,
    public readonly int $offset,
    public readonly array $weekdayShift,
    public readonly ?CalendarDate $date,
    public readonly ?CalendarDate $endDate,
    public readonly Observance $observance,
    public readonly bool $includeActualDate,
    public readonly ?int $firstYear,
    public readonly ?int $lastYear,
    public readonly array $skipYears,
    public readonly array $hours,
  ) {}

  /**
   * Creates a rule from its array form.
   *
   * @param array<string, mixed> $values
   *   The rule's settings, with its machine name as "id".
   *
   * @throws \InvalidArgumentException
   *   When the values are not a valid rule. The message lists the problems.
   */
  public static function fromArray(array $values): self {
    $problems = self::validate($values);
    if ($problems !== []) {
      $id = is_string($values['id'] ?? NULL) ? $values['id'] : '?';
      $messages = array_map(static fn (array $problem): string => $problem['path'] . ': ' . strtr($problem['message']->getUntranslatedString(), array_map('strval', $problem['message']->getArguments())), $problems);
      throw new \InvalidArgumentException(sprintf('Invalid holiday rule "%s": %s', $id, implode('; ', $messages)));
    }
    // validate() has checked every type below.
    $shift = [];
    foreach ($values['weekday_shift'] ?? [] as $key => $days) {
      $shift[(int) array_search($key, self::WEEKDAY_KEYS, TRUE)] = (int) $days;
    }
    ksort($shift);
    return new self(
      $values['id'],
      $values['label'],
      RuleType::from($values['type']),
      isset($values['month']) ? (int) $values['month'] : NULL,
      isset($values['day']) ? (int) $values['day'] : NULL,
      isset($values['weekday']) ? (int) $values['weekday'] : NULL,
      isset($values['nth']) ? (int) $values['nth'] : NULL,
      isset($values['relation']) ? WeekdayRelation::from($values['relation']) : NULL,
      isset($values['easter_method']) ? EasterMethod::from($values['easter_method']) : EasterMethod::Western,
      (int) ($values['offset'] ?? 0),
      array_filter($shift),
      isset($values['date']) ? CalendarDate::fromString($values['date']) : NULL,
      isset($values['end_date']) ? CalendarDate::fromString($values['end_date']) : NULL,
      isset($values['observance']) ? Observance::from($values['observance']) : Observance::None,
      (bool) ($values['include_actual_date'] ?? TRUE),
      isset($values['first_year']) ? (int) $values['first_year'] : NULL,
      isset($values['last_year']) ? (int) $values['last_year'] : NULL,
      array_values(array_map('intval', $values['skip_years'] ?? [])),
      array_values(array_map(static fn (array $range): TimeRange => TimeRange::fromArray($range), $values['hours'] ?? [])),
    );
  }

  /**
   * Checks a rule's array form.
   *
   * @param array<mixed> $values
   *   The rule's settings, with its machine name as "id".
   *
   * @return list<array{path: string, message: \Drupal\Core\StringTranslation\TranslatableMarkup}>
   *   The problems found, each with the configuration key it concerns. Empty
   *   when the rule is valid. The messages are literal TranslatableMarkup, so
   *   translators can find them; they are never rendered here.
   */
  public static function validate(array $values): array {
    $problems = [];
    $add = static function (string $path, TranslatableMarkup $message) use (&$problems): void {
      $problems[] = ['path' => $path, 'message' => $message];
    };

    if (!is_string($values['id'] ?? NULL) || !preg_match('/^[a-z0-9_]+$/', $values['id']) || strlen($values['id']) > 64) {
      $add('id', new TranslatableMarkup('The machine name must be 1 to 64 lowercase letters, digits and underscores.'));
    }
    if (!is_string($values['label'] ?? NULL) || trim($values['label']) === '') {
      $add('label', new TranslatableMarkup('The name is required.'));
    }
    elseif (preg_match('/[\p{Cc}]/u', $values['label'])) {
      $add('label', new TranslatableMarkup('The name must not contain line breaks or control characters.'));
    }

    $type = is_string($values['type'] ?? NULL) ? RuleType::tryFrom($values['type']) : NULL;
    if ($type === NULL) {
      $add('type', new TranslatableMarkup('The rule type must be one of: @types.', ['@types' => implode(', ', array_keys(self::TYPE_KEYS))]));
      return $problems;
    }

    $allowed = array_merge(self::COMMON_KEYS, self::TYPE_KEYS[$type->value], $type->isRecurring() ? self::RECURRING_KEYS : []);
    foreach (array_keys($values) as $key) {
      if (!in_array($key, $allowed, TRUE)) {
        $add((string) $key, new TranslatableMarkup('The setting %key does not apply to %type rules.', [
          '%key' => (string) $key,
          '%type' => $type->value,
        ]));
      }
    }

    $int = static function (string $key, int $min, int $max, bool $required, TranslatableMarkup $message) use ($values, $add): ?int {
      if (!array_key_exists($key, $values) || $values[$key] === NULL) {
        if ($required) {
          $add($key, $message);
        }
        return NULL;
      }
      if (!is_int($values[$key]) || $values[$key] < $min || $values[$key] > $max) {
        $add($key, $message);
        return NULL;
      }
      return $values[$key];
    };

    $keys = self::TYPE_KEYS[$type->value];
    $month = in_array('month', $keys, TRUE) ? $int('month', 1, 12, TRUE, new TranslatableMarkup('The month must be a number from 1 to 12.')) : NULL;
    $day = in_array('day', $keys, TRUE) ? $int('day', 1, 31, TRUE, new TranslatableMarkup('The day must be a number from 1 to 31.')) : NULL;
    if (in_array('weekday', $keys, TRUE)) {
      $int('weekday', 1, 7, TRUE, new TranslatableMarkup('The weekday must be a number from 1 (Monday) to 7 (Sunday).'));
    }
    if (in_array('nth', $keys, TRUE)) {
      $int('nth', 1, 5, TRUE, new TranslatableMarkup('The occurrence must be a number from 1 to 5.'));
    }
    if ($month !== NULL && $day !== NULL) {
      // A fixed 29 February applies in leap years only; a relative weekday
      // needs an anchor date that exists every year.
      $max_day = $type === RuleType::Fixed ? CalendarDate::daysInMonth(2000, $month) : CalendarDate::daysInMonth(2001, $month);
      if ($day > $max_day) {
        $add('day', new TranslatableMarkup('Month @month has no day @day.', ['@month' => $month, '@day' => $day]));
      }
    }
    if ($type === RuleType::RelativeWeekday && (!is_string($values['relation'] ?? NULL) || WeekdayRelation::tryFrom($values['relation']) === NULL)) {
      $add('relation', new TranslatableMarkup('The relation must be on_or_after, on_or_before or nearest.'));
    }
    if ($type === RuleType::Easter && array_key_exists('easter_method', $values) && (!is_string($values['easter_method']) || EasterMethod::tryFrom($values['easter_method']) === NULL)) {
      $add('easter_method', new TranslatableMarkup('The Easter method must be western or orthodox.'));
    }

    if ($type->isRecurring()) {
      $int('offset', -self::MAX_OFFSET, self::MAX_OFFSET, FALSE, new TranslatableMarkup('The offset must be a whole number of days from -365 to 365.'));
      $first = $int('first_year', self::MIN_YEAR, self::MAX_YEAR, FALSE, new TranslatableMarkup('The first year must be from 1583 to 9999.'));
      $last = $int('last_year', self::MIN_YEAR, self::MAX_YEAR, FALSE, new TranslatableMarkup('The last year must be from 1583 to 9999.'));
      if ($first !== NULL && $last !== NULL && $last < $first) {
        $add('last_year', new TranslatableMarkup('The last year must not be before the first year.'));
      }
      if (array_key_exists('skip_years', $values)) {
        $skip = $values['skip_years'];
        if (!is_array($skip) || !array_is_list($skip)) {
          $add('skip_years', new TranslatableMarkup('Skipped years must be a list of years.'));
        }
        else {
          foreach ($skip as $index => $year) {
            if (!is_int($year) || $year < self::MIN_YEAR || $year > self::MAX_YEAR) {
              $add('skip_years.' . $index, new TranslatableMarkup('Skipped years must be from 1583 to 9999.'));
            }
          }
        }
      }
      if (array_key_exists('weekday_shift', $values)) {
        $shift = $values['weekday_shift'];
        if (!is_array($shift)) {
          $add('weekday_shift', new TranslatableMarkup('The weekday shift must map weekday names to a number of days.'));
        }
        else {
          foreach ($shift as $key => $days) {
            if (!in_array($key, self::WEEKDAY_KEYS, TRUE)) {
              $add('weekday_shift', new TranslatableMarkup('%key is not a weekday name such as monday.', ['%key' => (string) $key]));
            }
            elseif (!is_int($days) || $days < -6 || $days > 6) {
              $add('weekday_shift.' . $key, new TranslatableMarkup('A weekday shift must be a whole number of days from -6 to 6.'));
            }
          }
        }
      }
    }
    else {
      $start = self::dateValue($values, 'date', TRUE, $add);
      $end = self::dateValue($values, 'end_date', FALSE, $add);
      if ($start !== NULL && $end !== NULL) {
        if ($end->isBefore($start)) {
          $add('end_date', new TranslatableMarkup('The end date must not be before the start date.'));
        }
        elseif ($start->daysUntil($end) >= self::MAX_RANGE_DAYS) {
          $add('end_date', new TranslatableMarkup('A closure can last at most 366 days.'));
        }
        elseif (!$end->equals($start) && ($values['observance'] ?? Observance::None->value) !== Observance::None->value) {
          // Moving each weekend day of a range would close days after it.
          $add('observance', new TranslatableMarkup('A closure of several days is not moved at weekends; set weekend observance to "Not moved".'));
        }
      }
    }

    if (array_key_exists('observance', $values) && (!is_string($values['observance']) || Observance::tryFrom($values['observance']) === NULL)) {
      $add('observance', new TranslatableMarkup('The observance must be one of: @values.', ['@values' => implode(', ', array_map(static fn (Observance $o): string => $o->value, Observance::cases()))]));
    }
    if (array_key_exists('include_actual_date', $values) && !is_bool($values['include_actual_date'])) {
      $add('include_actual_date', new TranslatableMarkup('This setting must be true or false.'));
    }
    if (array_key_exists('hours', $values)) {
      foreach (self::hoursProblems($values['hours']) as $message) {
        $add('hours', $message);
      }
    }
    return $problems;
  }

  /**
   * Checks a list of time ranges as stored in configuration.
   *
   * @param mixed $hours
   *   The list of ranges, each an array with "start" and "end".
   *
   * @return list<\Drupal\Core\StringTranslation\TranslatableMarkup>
   *   The problems found. Empty when the list is valid.
   */
  public static function hoursProblems(mixed $hours): array {
    if (!is_array($hours) || !array_is_list($hours)) {
      return [new TranslatableMarkup('Opening hours must be a list of time ranges.')];
    }
    try {
      $ranges = [];
      foreach ($hours as $range) {
        $ranges[] = TimeRange::fromArray(is_array($range) ? $range : []);
      }
      TimeRange::assertOrdered($ranges);
    }
    catch (\InvalidArgumentException $e) {
      return [self::timeRangeProblem($e)];
    }
    return [];
  }

  /**
   * Turns a TimeRange exception into a translatable problem message.
   */
  public static function timeRangeProblem(\InvalidArgumentException $exception): TranslatableMarkup {
    return match ($exception->getCode()) {
      TimeRange::ERROR_REVERSED => new TranslatableMarkup('Each time range must end after it starts.'),
      TimeRange::ERROR_OVERLAP => new TranslatableMarkup('Time ranges must be listed in order, with a gap between them.'),
      default => new TranslatableMarkup('Times must use the 24-hour HH:MM format, such as 09:00-17:30; 24:00 may end a range.'),
    };
  }

  /**
   * Returns the array form of the rule, with defaults omitted.
   *
   * @return array<string, mixed>
   *   The rule's settings, with its machine name as "id". A calendar stores
   *   them keyed by the machine name, without "id".
   */
  public function toArray(): array {
    $values = [
      'id' => $this->id,
      'label' => $this->label,
      'type' => $this->type->value,
    ];
    $values += array_filter([
      'month' => $this->month,
      'day' => $this->day,
      'weekday' => $this->weekday,
      'nth' => $this->nth,
      'relation' => $this->relation?->value,
      'easter_method' => $this->type === RuleType::Easter ? $this->easterMethod->value : NULL,
      'offset' => $this->offset !== 0 ? $this->offset : NULL,
      'date' => $this->date?->toString(),
      'end_date' => $this->endDate !== NULL && $this->date !== NULL && !$this->endDate->equals($this->date) ? $this->endDate->toString() : NULL,
    ], static fn (mixed $value): bool => $value !== NULL);
    if ($this->weekdayShift !== []) {
      $values['weekday_shift'] = [];
      foreach ($this->weekdayShift as $weekday => $days) {
        $values['weekday_shift'][self::WEEKDAY_KEYS[$weekday]] = $days;
      }
    }
    $values['observance'] = $this->observance->value;
    if (!$this->includeActualDate) {
      $values['include_actual_date'] = FALSE;
    }
    if ($this->firstYear !== NULL) {
      $values['first_year'] = $this->firstYear;
    }
    if ($this->lastYear !== NULL) {
      $values['last_year'] = $this->lastYear;
    }
    if ($this->skipYears !== []) {
      $values['skip_years'] = $this->skipYears;
    }
    if ($this->hours !== []) {
      $values['hours'] = array_map(static fn (TimeRange $range): array => $range->toArray(), $this->hours);
    }
    return $values;
  }

  /**
   * Returns whether the rule closes the calendar, rather than shortening it.
   */
  public function isClosure(): bool {
    return $this->hours === [];
  }

  /**
   * Returns whether a recurring rule applies in a year.
   *
   * Years refer to the year the rule is computed for, before any offset.
   */
  public function appliesInYear(int $year): bool {
    if ($year < self::MIN_YEAR || $year > self::MAX_YEAR) {
      return FALSE;
    }
    if ($this->firstYear !== NULL && $year < $this->firstYear) {
      return FALSE;
    }
    if ($this->lastYear !== NULL && $year > $this->lastYear) {
      return FALSE;
    }
    return !in_array($year, $this->skipYears, TRUE);
  }

  /**
   * Returns the actual dates the rule produces when computed for a year.
   *
   * For a recurring rule that is at most one date, and an offset or weekday
   * shift can push it into the next or previous year. For a one-off rule it
   * is every day of the range that falls in the year.
   *
   * @return list<\Drupal\business_calendar\Model\CalendarDate>
   *   The dates, in order.
   */
  public function datesForYear(int $year): array {
    if ($this->type === RuleType::Date) {
      return $this->rangeDatesInYear($year);
    }
    if (!$this->appliesInYear($year)) {
      return [];
    }
    $date = $this->baseDate($year);
    if ($date === NULL) {
      return [];
    }
    try {
      $date = $date->addDays($this->offset);
      $date = $date->addDays($this->weekdayShift[$date->isoWeekday()] ?? 0);
    }
    catch (\InvalidArgumentException) {
      // Off the end of the supported calendar.
      return [];
    }
    return $date->year >= self::MIN_YEAR ? [$date] : [];
  }

  /**
   * Computes the rule's date in a year before the offset is added.
   */
  private function baseDate(int $year): ?CalendarDate {
    // validate() guarantees the settings each type uses are present.
    $month = (int) $this->month;
    $day = (int) $this->day;
    $weekday = (int) $this->weekday;
    $nth = (int) $this->nth;
    switch ($this->type) {
      case RuleType::Fixed:
        // 29 February exists in leap years only.
        return $day <= CalendarDate::daysInMonth($year, $month) ? CalendarDate::create($year, $month, $day) : NULL;

      case RuleType::NthWeekday:
        $first = CalendarDate::create($year, $month, 1);
        $day = 1 + (($weekday - $first->isoWeekday() + 7) % 7) + 7 * ($nth - 1);
        // There is no fifth occurrence in some months.
        return $day <= CalendarDate::daysInMonth($year, $month) ? CalendarDate::create($year, $month, $day) : NULL;

      case RuleType::LastWeekday:
        $last = CalendarDate::create($year, $month, CalendarDate::daysInMonth($year, $month));
        return $last->addDays(-(($last->isoWeekday() - $weekday + 7) % 7));

      case RuleType::RelativeWeekday:
        $anchor = CalendarDate::create($year, $month, $day);
        $after = ($weekday - $anchor->isoWeekday() + 7) % 7;
        $before = ($anchor->isoWeekday() - $weekday + 7) % 7;
        return match ($this->relation) {
        WeekdayRelation::OnOrAfter => $anchor->addDays($after),
          WeekdayRelation::OnOrBefore => $anchor->addDays(-$before),
          // A week has seven days, so the two distances are never equal.
          default => $after < $before ? $anchor->addDays($after) : $anchor->addDays(-$before),
        };

      case RuleType::Easter:
        return Easter::sunday($year, $this->easterMethod);

      default:
        return NULL;
    }
  }

  /**
   * Returns the days of a one-off range that fall in a year.
   *
   * @return list<\Drupal\business_calendar\Model\CalendarDate>
   *   The dates, in order.
   */
  private function rangeDatesInYear(int $year): array {
    $start = $this->date;
    if ($start === NULL) {
      return [];
    }
    $end = $this->endDate ?? $start;
    if ($end->year < $year || $start->year > $year) {
      return [];
    }
    $dates = [];
    for ($date = $start; !$date->isAfter($end); $date = $date->addDays(1)) {
      if ($date->year === $year) {
        $dates[] = $date;
      }
    }
    return $dates;
  }

  /**
   * Validates an optional or required "YYYY-MM-DD" value.
   *
   * @param array<mixed> $values
   *   The rule values.
   * @param string $key
   *   The key to check.
   * @param bool $required
   *   Whether the key must be present.
   * @param callable(string, \Drupal\Core\StringTranslation\TranslatableMarkup): void $add
   *   Records a problem.
   */
  private static function dateValue(array $values, string $key, bool $required, callable $add): ?CalendarDate {
    if (!array_key_exists($key, $values) || $values[$key] === NULL) {
      if ($required) {
        $add($key, new TranslatableMarkup('The date is required.'));
      }
      return NULL;
    }
    try {
      $date = CalendarDate::fromString(is_string($values[$key]) ? $values[$key] : '');
    }
    catch (\InvalidArgumentException) {
      $add($key, new TranslatableMarkup('The date must be a real date in YYYY-MM-DD format.'));
      return NULL;
    }
    if ($date->year < self::MIN_YEAR) {
      $add($key, new TranslatableMarkup('The date must be in 1583 or later.'));
      return NULL;
    }
    return $date;
  }

}
