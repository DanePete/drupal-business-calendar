<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Exception;

/**
 * Thrown when no business day can be found.
 *
 * This happens for a calendar with no opening hours at all, or one closed
 * for so long (ten years in a row) that the search gives up.
 */
class NoBusinessDayException extends BusinessCalendarException {
}
