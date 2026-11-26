<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Event;

use Drupal\business_calendar\BusinessCalendarInterface;
use Drupal\business_calendar\Model\Holiday;
use Drupal\Component\EventDispatcher\Event;

/**
 * Lets modules change the holidays computed for a calendar and year.
 *
 * Dispatched once per calendar, year and computation (results are cached), with
 * the holidays whose actual date falls in that year, after weekend observance.
 * A subscriber can add closures from another system (an ERP's shutdown days, a
 * carrier's holiday feed), remove holidays or replace them.
 *
 * Rules for subscribers:
 * - Results are cached and shared by every visitor, so do not vary them by
 *   user, session or request.
 * - When the data you add changes, invalidate the calendar's cache tags
 *   (Cache::invalidateTags($calendar->getCacheTags())). That clears the
 *   computed results and everything rendered from them.
 * - Holidays you add or remove here come after weekend observance: they are
 *   taken as they are, and other holidays' substitute days do not move
 *   around them. A closure added here on a day a substitute already took
 *   merges with it, and removing a holiday does not pull later substitutes
 *   back. For closures that should take part in observance, add rules with
 *   HolidayRulesAlterEvent instead.
 *
 * Subscribe with the class name as the event name:
 * @code
 * public static function getSubscribedEvents(): array {
 *   return [HolidaysAlterEvent::class => 'onHolidaysAlter'];
 * }
 * @endcode
 */
final class HolidaysAlterEvent extends Event {

  /**
   * Constructs the event.
   *
   * @param \Drupal\business_calendar\BusinessCalendarInterface $calendar
   *   The calendar.
   * @param int $year
   *   The year being computed.
   * @param list<\Drupal\business_calendar\Model\Holiday> $holidays
   *   The holidays whose actual date falls in the year.
   */
  public function __construct(
    private readonly BusinessCalendarInterface $calendar,
    private readonly int $year,
    private array $holidays,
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
   * Returns the holidays.
   *
   * @return list<\Drupal\business_calendar\Model\Holiday>
   *   The holidays, ordered by observed date.
   */
  public function getHolidays(): array {
    return $this->holidays;
  }

  /**
   * Replaces the holidays.
   *
   * @param list<\Drupal\business_calendar\Model\Holiday> $holidays
   *   The holidays, each with an actual date in the event's year.
   *
   * @throws \InvalidArgumentException
   *   When an item is not a Holiday or falls in another year.
   */
  public function setHolidays(array $holidays): void {
    foreach ($holidays as $holiday) {
      $this->assertInYear($holiday);
    }
    $this->holidays = array_values($holidays);
    $this->sort();
  }

  /**
   * Adds a holiday.
   *
   * @throws \InvalidArgumentException
   *   When the holiday's actual date is in another year.
   */
  public function addHoliday(Holiday $holiday): void {
    $this->assertInYear($holiday);
    $this->holidays[] = $holiday;
    $this->sort();
  }

  /**
   * Removes every holiday produced by a rule or added under an ID.
   */
  public function removeHolidays(string $ruleId): void {
    $this->holidays = array_values(array_filter($this->holidays, static fn (Holiday $holiday): bool => $holiday->ruleId !== $ruleId));
  }

  /**
   * Checks that a value is a holiday whose actual date is in the year.
   */
  private function assertInYear(mixed $holiday): void {
    if (!$holiday instanceof Holiday) {
      throw new \InvalidArgumentException('Only Holiday objects can be added.');
    }
    if ($holiday->date->year !== $this->year) {
      throw new \InvalidArgumentException(sprintf('Holiday "%s" is dated %s, outside %d. Add it for its own year; it may be observed in another.', $holiday->label, $holiday->date, $this->year));
    }
  }

  /**
   * Keeps the list ordered by observed date, then actual date.
   */
  private function sort(): void {
    usort($this->holidays, [Holiday::class, 'compare']);
  }

}
