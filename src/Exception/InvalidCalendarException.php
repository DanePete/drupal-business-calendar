<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Exception;

/**
 * Thrown when a calendar's stored configuration cannot be used.
 *
 * The admin forms and preset import validate everything they save, so this
 * points at configuration written some other way, such as a hand-edited file
 * imported with config sync. The status report lists the problem.
 */
class InvalidCalendarException extends BusinessCalendarException {
}
