<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Exception;

/**
 * Base class for calendar problems a caller should be ready to handle.
 *
 * Catch this one type to degrade gracefully (for example, to hide a delivery
 * estimate) when a calendar is missing, misconfigured or has no business days.
 */
class BusinessCalendarException extends \RuntimeException {
}
