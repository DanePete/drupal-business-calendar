<?php

declare(strict_types=1);

namespace Drupal\business_calendar;

use Drupal\business_calendar\Model\HolidayRule;
use Drupal\Core\Config\Entity\ConfigEntityInterface;

/**
 * A business calendar: a time zone, weekly opening hours and holiday rules.
 *
 * The entity stores configuration only. Ask
 * \Drupal\business_calendar\BusinessCalendarCalculatorInterface for business
 * days, holidays and opening times; it computes and caches them.
 */
interface BusinessCalendarInterface extends ConfigEntityInterface {

  /**
   * Configuration keys for the weekly hours, keyed by ISO weekday.
   */
  public const WEEKDAYS = [
    1 => 'monday',
    2 => 'tuesday',
    3 => 'wednesday',
    4 => 'thursday',
    5 => 'friday',
    6 => 'saturday',
    7 => 'sunday',
  ];

  /**
   * Returns the administrative description.
   */
  public function getDescription(): string;

  /**
   * Sets the administrative description.
   *
   * @return $this
   */
  public function setDescription(string $description): static;

  /**
   * Returns the IANA time zone identifier, such as "America/Chicago".
   */
  public function getTimezoneId(): string;

  /**
   * Returns the calendar's time zone.
   *
   * @throws \Drupal\business_calendar\Exception\InvalidCalendarException
   *   When the stored identifier is not a time zone PHP knows.
   */
  public function getTimezone(): \DateTimeZone;

  /**
   * Sets the IANA time zone identifier.
   *
   * @return $this
   */
  public function setTimezoneId(string $timezone): static;

  /**
   * Returns the weekend that holiday observance moves holidays away from.
   *
   * Saturday and Sunday unless configured otherwise; Friday and Saturday in
   * much of the Middle East. Independent of the opening hours.
   *
   * @return list<int>
   *   ISO weekdays, 1 (Monday) to 7 (Sunday), in order; at most six.
   *
   * @throws \Drupal\business_calendar\Exception\InvalidCalendarException
   *   When the stored weekend is invalid.
   */
  public function getWeekend(): array;

  /**
   * Sets the weekend that holiday observance moves holidays away from.
   *
   * @param list<int> $weekdays
   *   ISO weekdays, 1 (Monday) to 7 (Sunday); at most six. Empty means
   *   holidays are never moved.
   *
   * @return $this
   *
   * @throws \InvalidArgumentException
   *   When a day is not an ISO weekday or all seven are given.
   */
  public function setWeekend(array $weekdays): static;

  /**
   * Returns the weekly opening hours.
   *
   * @return array<int, list<\Drupal\business_calendar\Model\TimeRange>>
   *   Opening hours keyed by ISO weekday, 1 (Monday) to 7 (Sunday), each a
   *   list of ranges in order. An empty list means closed all day.
   *
   * @throws \Drupal\business_calendar\Exception\InvalidCalendarException
   *   When the stored hours are malformed.
   */
  public function getWeeklyHours(): array;

  /**
   * Sets the opening hours for one day of the week.
   *
   * @param int $weekday
   *   The ISO weekday, 1 (Monday) to 7 (Sunday).
   * @param list<\Drupal\business_calendar\Model\TimeRange> $hours
   *   The ranges, in order with gaps between them. Empty means closed.
   *
   * @return $this
   *
   * @throws \InvalidArgumentException
   *   When the weekday or the ranges are invalid.
   */
  public function setHours(int $weekday, array $hours): static;

  /**
   * Returns the holiday rules, in order.
   *
   * The configuration stores them keyed by machine name, so translations of
   * their names stay attached to them.
   *
   * @return list<\Drupal\business_calendar\Model\HolidayRule>
   *   The rules.
   *
   * @throws \Drupal\business_calendar\Exception\InvalidCalendarException
   *   When a stored rule is invalid.
   */
  public function getRules(): array;

  /**
   * Returns one holiday rule by machine name, or NULL.
   *
   * @throws \Drupal\business_calendar\Exception\InvalidCalendarException
   *   When the stored rule is invalid.
   */
  public function getRule(string $id): ?HolidayRule;

  /**
   * Returns whether a holiday rule with this machine name exists.
   */
  public function hasRule(string $id): bool;

  /**
   * Adds a holiday rule, or replaces the one with the same machine name.
   *
   * A replaced rule keeps its position; a new rule goes last.
   *
   * @return $this
   */
  public function setRule(HolidayRule $rule): static;

  /**
   * Removes a holiday rule; removing a missing rule does nothing.
   *
   * @return $this
   */
  public function removeRule(string $id): static;

  /**
   * Returns a hash of everything that affects computed results.
   *
   * The calculator keys its caches on this, so an edited but unsaved
   * calendar (a form preview) never reads or overwrites the saved
   * calendar's cached results.
   */
  public function getComputationHash(): string;

}
