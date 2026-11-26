<?php

declare(strict_types=1);

namespace Drupal\business_calendar;

use Drupal\business_calendar\Model\CalendarDate;

/**
 * Formats calendar dates for display, in the site's chosen format.
 *
 * Dates use the "Business calendar date" format, which the module installs
 * and a site can change or translate at Regional settings > Date and time
 * formats, for example to put the year first. Day and month names are
 * translated.
 *
 * Classes using this trait need a $dateFormatter property holding the
 * 'date.formatter' service.
 */
trait CalendarDateFormatTrait {

  /**
   * Formats a date with a date format type.
   *
   * The date is formatted as noon UTC, so no time zone or DST change can
   * shift it to a neighboring day.
   *
   * @param \Drupal\business_calendar\Model\CalendarDate $date
   *   The date.
   * @param non-empty-string $type
   *   A date format type; by default the module's own, which site builders
   *   can change.
   */
  protected function formatCalendarDate(CalendarDate $date, string $type = 'business_calendar_date'): string {
    return $this->dateFormatter->format($date->atMinutes(new \DateTimeZone('UTC'), 720)->getTimestamp(), $type, '', 'UTC');
  }

}
