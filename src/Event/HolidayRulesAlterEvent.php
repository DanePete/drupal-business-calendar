<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Event;

use Drupal\business_calendar\BusinessCalendarInterface;
use Drupal\business_calendar\Model\HolidayRule;
use Drupal\Component\EventDispatcher\Event;

/**
 * Lets modules add or remove holiday rules before holidays are computed.
 *
 * Use this event, rather than HolidaysAlterEvent, for closures that should
 * take part in weekend observance and collisions: a closure added here on
 * Monday 27 December pushes a Christmas substitute day on to Tuesday, exactly
 * as a rule in the calendar's configuration would. Build rules with
 * HolidayRule::fromArray(), for example a one-off closure:
 * @code
 * $event->addRule(HolidayRule::fromArray([
 *   'id' => 'erp_closure_20271227',
 *   'label' => 'Stocktake',
 *   'type' => 'date',
 *   'date' => '2027-12-27',
 * ]));
 * @endcode
 *
 * Dispatched once per calendar, year and computation; results are cached.
 * Return the same rules whatever the year (the year is given so you can skip
 * fetching data far outside it: holidays near New Year depend on the year
 * before and after), do not vary them by user or request, and invalidate the
 * calendar's cache tags when your data changes.
 */
final class HolidayRulesAlterEvent extends Event {

  /**
   * Constructs the event.
   *
   * @param \Drupal\business_calendar\BusinessCalendarInterface $calendar
   *   The calendar.
   * @param int $year
   *   The year being computed.
   * @param array<string, \Drupal\business_calendar\Model\HolidayRule> $rules
   *   The calendar's rules, keyed by machine name, in order.
   */
  public function __construct(
    private readonly BusinessCalendarInterface $calendar,
    private readonly int $year,
    private array $rules,
  ) {}

  /**
   * Returns the calendar.
   */
  public function getCalendar(): BusinessCalendarInterface {
    return $this->calendar;
  }

  /**
   * Returns the year being computed.
   */
  public function getYear(): int {
    return $this->year;
  }

  /**
   * Returns the rules, keyed by machine name, in order.
   *
   * @return array<string, \Drupal\business_calendar\Model\HolidayRule>
   *   The rules.
   */
  public function getRules(): array {
    return $this->rules;
  }

  /**
   * Adds a rule, or replaces the one with the same machine name.
   */
  public function addRule(HolidayRule $rule): void {
    $this->rules[$rule->id] = $rule;
  }

  /**
   * Removes a rule; removing a missing rule does nothing.
   */
  public function removeRule(string $id): void {
    unset($this->rules[$id]);
  }

}
