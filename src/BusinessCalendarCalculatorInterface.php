<?php

declare(strict_types=1);

namespace Drupal\business_calendar;

use Drupal\business_calendar\Model\CalendarDate;

/**
 * Answers business-day and opening-hours questions for business calendars.
 *
 * This is the module's public API. Get it from the container as
 * 'business_calendar.calculator' or by autowiring this interface.
 *
 * Conventions shared by every method:
 * - $calendar is a business calendar entity or its machine name.
 * - A "day" argument is a CalendarDate, or a \DateTimeInterface whose date is
 *   read in the calendar's time zone: 23:30 UTC on 1 July is still 1 July in
 *   Chicago but already 2 July in London and Tokyo. To ask about a date,
 *   pass a CalendarDate.
 * - Day results are CalendarDate objects, free of time zones and DST.
 *   Instant results are \DateTimeImmutable objects in the calendar's zone.
 * - A business day is a date with opening hours left after holidays are
 *   applied. A day with special (shortened) hours is a business day.
 * - Supported dates run from 1583, the first year of the Gregorian Easter
 *   tables, to 9999. Dates outside throw DateOutOfRangeException.
 * - Counts and spans are bounded (MAX_BUSINESS_DAYS, MAX_SPAN_YEARS) so that
 *   no single call can compute, or cache, centuries of schedules. Larger
 *   values throw SpanTooLargeException.
 * - Results are computed, never stored, and cached per calendar and year in
 *   the 'business_calendar' cache bin, tagged with the calendar's cache tags.
 *   Saving a calendar invalidates them. Add the calendar's cacheability to
 *   any render array built from these results
 *   (CacheableMetadata::createFromObject($calendar)); results that depend on
 *   the current time also need a max-age.
 *
 * Every method can throw these, all subclasses of
 * \Drupal\business_calendar\Exception\BusinessCalendarException, which is
 * the one type to catch to degrade gracefully:
 * - UnknownCalendarException when a machine name matches no calendar.
 * - InvalidCalendarException when the calendar's stored configuration cannot
 *   be used.
 * - DateOutOfRangeException for dates outside 1583 to 9999, including a
 *   result that would fall outside.
 * - SpanTooLargeException for counts or spans over the limits.
 * - NoBusinessDayException, where documented.
 */
interface BusinessCalendarCalculatorInterface {

  /**
   * The largest number of business days addBusinessDays() moves.
   *
   * About 190 years of weekdays: far beyond any lead time, small enough that
   * a mistyped value fails at once instead of computing for seconds.
   */
  public const MAX_BUSINESS_DAYS = 50000;

  /**
   * The longest span, in years, that a counting or listing call covers.
   */
  public const MAX_SPAN_YEARS = 200;

  /**
   * Returns whether a day is a business day.
   */
  public function isBusinessDay(BusinessCalendarInterface|string $calendar, CalendarDate|\DateTimeInterface $day): bool;

  /**
   * Returns whether the calendar is open at an instant.
   *
   * Opening hours are wall-clock times in the calendar's zone. On the day
   * clocks spring forward, 01:00-04:00 is open for two real hours, and hours
   * wholly inside the missing hour are no hours at all; a wall time that
   * occurs twice when clocks fall back is read as its first occurrence, in
   * every time zone.
   */
  public function isOpenAt(BusinessCalendarInterface|string $calendar, \DateTimeInterface $instant): bool;

  /**
   * Returns the next business day after a day.
   *
   * @param \Drupal\business_calendar\BusinessCalendarInterface|string $calendar
   *   The calendar.
   * @param \Drupal\business_calendar\Model\CalendarDate|\DateTimeInterface $day
   *   The day to start from.
   * @param bool $includeStart
   *   TRUE to return $day itself when it is a business day ("on or after").
   *
   * @throws \Drupal\business_calendar\Exception\NoBusinessDayException
   *   When the calendar has no business day in the next ten years.
   */
  public function nextBusinessDay(BusinessCalendarInterface|string $calendar, CalendarDate|\DateTimeInterface $day, bool $includeStart = FALSE): CalendarDate;

  /**
   * Returns the last business day before a day.
   *
   * @param \Drupal\business_calendar\BusinessCalendarInterface|string $calendar
   *   The calendar.
   * @param \Drupal\business_calendar\Model\CalendarDate|\DateTimeInterface $day
   *   The day to start from.
   * @param bool $includeStart
   *   TRUE to return $day itself when it is a business day ("on or before").
   *
   * @throws \Drupal\business_calendar\Exception\NoBusinessDayException
   *   When the calendar has no business day in the previous ten years.
   */
  public function previousBusinessDay(BusinessCalendarInterface|string $calendar, CalendarDate|\DateTimeInterface $day, bool $includeStart = FALSE): CalendarDate;

  /**
   * Adds (or with a negative count, subtracts) business days.
   *
   * Follows the WORKDAY() convention of spreadsheets: the start day is not
   * counted, so adding 1 to a Friday gives Monday, and adding 1 to a Saturday
   * also gives Monday. Adding 0 returns the start day unchanged, even when it
   * is not a business day; use nextBusinessDay($calendar, $day, TRUE) to roll
   * a day forward onto a business day.
   *
   * @param \Drupal\business_calendar\BusinessCalendarInterface|string $calendar
   *   The calendar.
   * @param \Drupal\business_calendar\Model\CalendarDate|\DateTimeInterface $day
   *   The start day.
   * @param int $days
   *   The number of business days to move; negative moves back.
   *
   * @throws \Drupal\business_calendar\Exception\NoBusinessDayException
   *   When the calendar runs out of business days (ten closed years in a
   *   row) before the count is reached.
   * @throws \Drupal\business_calendar\Exception\SpanTooLargeException
   *   When abs($days) is over MAX_BUSINESS_DAYS.
   */
  public function addBusinessDays(BusinessCalendarInterface|string $calendar, CalendarDate|\DateTimeInterface $day, int $days): CalendarDate;

  /**
   * Counts the business days from one day to another.
   *
   * The inverse of addBusinessDays(): for any day and count,
   * businessDaysBetween($c, $day, addBusinessDays($c, $day, $n)) === $n.
   * When $to is later, it counts business days after $from up to and
   * including $to. When $to is earlier, the result is negative and counts
   * business days from $to up to but not including $from. Equal days give 0.
   *
   * @throws \Drupal\business_calendar\Exception\SpanTooLargeException
   *   When the two days are more than MAX_SPAN_YEARS apart.
   */
  public function businessDaysBetween(BusinessCalendarInterface|string $calendar, CalendarDate|\DateTimeInterface $from, CalendarDate|\DateTimeInterface $to): int;

  /**
   * Returns the holidays of a year.
   *
   * A holiday belongs to the year of its actual date, even when it is
   * observed in the year before or after: New Year's Day 2028, a Saturday,
   * is returned for 2028 with an observed date of 31 December 2027 under the
   * nearest-weekday policy.
   *
   * @return list<\Drupal\business_calendar\Model\Holiday>
   *   The holidays, ordered by observed date, including special-hours days.
   */
  public function holidaysForYear(BusinessCalendarInterface|string $calendar, int $year): array;

  /**
   * Returns the holidays that close or shorten any day in a range.
   *
   * Unlike holidaysForYear(), this selects by affected date (observed, and
   * actual when included), so it suits "closed on these days" listings.
   *
   * @throws \Drupal\business_calendar\Exception\SpanTooLargeException
   *   When the two days are more than MAX_SPAN_YEARS apart.
   *
   * @return list<\Drupal\business_calendar\Model\Holiday>
   *   The holidays, ordered by observed date.
   */
  public function holidaysBetween(BusinessCalendarInterface|string $calendar, CalendarDate|\DateTimeInterface $from, CalendarDate|\DateTimeInterface $to): array;

  /**
   * Returns the holidays that close or shorten a day.
   *
   * @return list<\Drupal\business_calendar\Model\Holiday>
   *   The holidays; empty on an ordinary day.
   */
  public function holidaysOn(BusinessCalendarInterface|string $calendar, CalendarDate|\DateTimeInterface $day): array;

  /**
   * Returns a day's opening hours as wall-clock ranges.
   *
   * @return list<\Drupal\business_calendar\Model\TimeRange>
   *   The ranges after holidays and special hours; empty when closed.
   */
  public function openingHours(BusinessCalendarInterface|string $calendar, CalendarDate|\DateTimeInterface $day): array;

  /**
   * Returns a day's opening periods as real instants.
   *
   * @return list<\Drupal\business_calendar\Model\OpeningPeriod>
   *   The periods, in order; empty when closed.
   */
  public function openingPeriods(BusinessCalendarInterface|string $calendar, CalendarDate|\DateTimeInterface $day): array;

  /**
   * Returns when the calendar next opens after an instant.
   *
   * A period that continues across midnight (22:00-24:00 then 00:00-02:00)
   * counts as one, so its midnight is not an opening.
   *
   * @return \DateTimeImmutable|null
   *   The first opening strictly after $after, in the calendar's zone, or
   *   NULL when there is none in the next ten years (a calendar that never
   *   closes, or never opens).
   */
  public function nextOpening(BusinessCalendarInterface|string $calendar, \DateTimeInterface $after): ?\DateTimeImmutable;

  /**
   * Returns when the calendar next closes after an instant.
   *
   * When open at $after, this is the end of the current period; otherwise
   * the end of the next one.
   *
   * @return \DateTimeImmutable|null
   *   The first closing strictly after $after, in the calendar's zone, or
   *   NULL when there is none in the next ten years.
   */
  public function nextClosing(BusinessCalendarInterface|string $calendar, \DateTimeInterface $after): ?\DateTimeImmutable;

  /**
   * Returns today's date in the calendar's time zone.
   */
  public function today(BusinessCalendarInterface|string $calendar): CalendarDate;

}
