<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Engine;

use Drupal\business_calendar\Model\CalendarDate;
use Drupal\business_calendar\Model\Holiday;
use Drupal\business_calendar\Model\HolidayRule;

/**
 * Turns a calendar's holiday rules into dated holidays, with observance.
 *
 * Observance runs over every occurrence in a window of years at once, in
 * order of actual date, because a substitute day must not land on another
 * holiday. The window reaches one year beyond the years asked for, so a
 * holiday in late December sees the New Year's Day it might collide with.
 *
 * @internal
 *   Use \Drupal\business_calendar\BusinessCalendarCalculatorInterface.
 */
final class HolidayResolver {

  /**
   * Constructs a resolver.
   *
   * @param list<\Drupal\business_calendar\Model\HolidayRule> $rules
   *   The rules, in the calendar's order. Order breaks ties between holidays
   *   on the same date.
   * @param list<int> $weekend
   *   The ISO weekdays observance moves holidays away from, at most six.
   */
  public function __construct(
    private readonly array $rules,
    private readonly array $weekend = [6, 7],
  ) {
    if (count(array_unique($weekend)) > 6) {
      throw new \InvalidArgumentException('A weekend can have at most six days.');
    }
  }

  /**
   * Returns the holidays whose actual date falls within a range of years.
   *
   * @param int $fromYear
   *   The first year.
   * @param int $toYear
   *   The last year.
   *
   * @return list<\Drupal\business_calendar\Model\Holiday>
   *   The holidays, ordered by observed date, then actual date, then rule.
   */
  public function resolve(int $fromYear, int $toYear): array {
    // Occurrences whose actual year is in this wider window take part in
    // collisions. Offsets reach at most a year, so their rules are computed
    // for one more year on each side.
    $windowStart = $fromYear - 1;
    $windowEnd = $toYear + 1;
    $occurrences = [];
    foreach ($this->rules as $order => $rule) {
      for ($year = max(HolidayRule::MIN_YEAR, $windowStart - 1); $year <= min(HolidayRule::MAX_YEAR, $windowEnd + 1); $year++) {
        foreach ($rule->datesForYear($year) as $date) {
          if ($date->year >= $windowStart && $date->year <= $windowEnd) {
            $occurrences[] = [$date, $order, $rule];
          }
        }
      }
    }
    usort($occurrences, static fn (array $a, array $b): int => $a[0]->compareTo($b[0]) ?: $a[1] <=> $b[1]);

    // Every closure's actual date is taken from the start, so a substitute
    // never lands on a holiday that comes later in the list (Christmas Day on
    // a Sunday must skip Boxing Day on the Monday).
    $taken = [];
    foreach ($occurrences as [$date, , $rule]) {
      if ($rule->isClosure()) {
        $taken[$date->toDayNumber()] = TRUE;
      }
    }

    $holidays = [];
    foreach ($occurrences as [$date, , $rule]) {
      $observed = $this->observedDate($date, $rule, $taken);
      if ($rule->isClosure()) {
        $taken[$observed->toDayNumber()] = TRUE;
      }
      if ($date->year >= $fromYear && $date->year <= $toYear) {
        $holidays[] = new Holiday($rule->id, $rule->label, $date, $observed->equals($date) ? NULL : $observed, $rule->includeActualDate, $rule->hours);
      }
    }
    // Occurrences were built in actual-date and rule order, and usort() is
    // stable, so holidays on the same dates stay in rule order.
    usort($holidays, [Holiday::class, 'compare']);
    return $holidays;
  }

  /**
   * Finds the observed date of one occurrence.
   *
   * @param \Drupal\business_calendar\Model\CalendarDate $date
   *   The actual date.
   * @param \Drupal\business_calendar\Model\HolidayRule $rule
   *   The rule it came from.
   * @param array<int, true> $taken
   *   Day numbers already held by a closure.
   */
  private function observedDate(CalendarDate $date, HolidayRule $rule, array $taken): CalendarDate {
    $direction = $rule->observance->direction($date, $this->weekend);
    if ($direction === 0) {
      return $date;
    }
    try {
      $candidate = $date->addDays($direction);
      while (in_array($candidate->isoWeekday(), $this->weekend, TRUE) || isset($taken[$candidate->toDayNumber()])) {
        $candidate = $candidate->addDays($direction);
      }
    }
    catch (\InvalidArgumentException) {
      // Moving would leave the supported calendar; stay on the actual date.
      return $date;
    }
    return $candidate;
  }

}
