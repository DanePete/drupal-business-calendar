<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Exception;

/**
 * Thrown when a date or year is outside the supported range, 1583 to 9999.
 *
 * 1583 is the first year of the Gregorian Easter tables. A calculation that
 * starts in range but would end outside it (adding business days near the
 * end of 9999) throws this too.
 */
class DateOutOfRangeException extends BusinessCalendarException {
}
