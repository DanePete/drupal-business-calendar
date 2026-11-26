<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Exception;

/**
 * Thrown when a count or span is larger than the calculator accepts.
 *
 * The limits are BusinessCalendarCalculatorInterface::MAX_BUSINESS_DAYS and
 * MAX_SPAN_YEARS. They keep one call from computing, and caching, centuries
 * of schedules: a mistyped lead time of 999999 business days fails at once
 * instead of slowing every page that shows it.
 */
class SpanTooLargeException extends BusinessCalendarException {
}
