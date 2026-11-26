<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Kernel;

use Drupal\business_calendar\BusinessCalendarCalculator;
use Drupal\business_calendar\BusinessCalendarCalculatorInterface;
use Drupal\business_calendar\Exception\BusinessCalendarException;
use Drupal\business_calendar\Exception\DateOutOfRangeException;
use Drupal\business_calendar\Exception\SpanTooLargeException;
use Drupal\business_calendar\Model\CalendarDate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the documented limits on counts, spans and dates.
 */
#[CoversClass(BusinessCalendarCalculator::class)]
#[Group('business_calendar')]
#[RunTestsInSeparateProcesses]
final class LimitsTest extends BusinessCalendarKernelTestBase {

  /**
   * Counts and spans over the limits fail at once.
   */
  public function testSpanLimits(): void {
    $this->createCalendar('acme');
    $start = CalendarDate::fromString('2026-01-02');

    $max = BusinessCalendarCalculatorInterface::MAX_BUSINESS_DAYS;
    $this->assertGreaterThan(2200, $this->calculator->addBusinessDays('acme', $start, $max)->year);
    foreach ([$max + 1, -$max - 1, PHP_INT_MAX, PHP_INT_MIN] as $days) {
      try {
        $this->calculator->addBusinessDays('acme', $start, $days);
        $this->fail("Adding $days business days must be refused.");
      }
      catch (BusinessCalendarException $e) {
        // Callers catch the base class to degrade gracefully.
        $this->assertInstanceOf(SpanTooLargeException::class, $e);
      }
    }

    $years = BusinessCalendarCalculatorInterface::MAX_SPAN_YEARS;
    $this->assertGreaterThan(0, $this->calculator->businessDaysBetween('acme', $start, $start->addDays($years * 365)));
    foreach (['businessDaysBetween', 'holidaysBetween'] as $method) {
      try {
        $this->calculator->{$method}('acme', CalendarDate::fromString('1583-01-01'), CalendarDate::fromString('9999-12-31'));
        $this->fail("$method over the whole range must be refused.");
      }
      catch (SpanTooLargeException) {
        // Expected.
      }
    }
  }

  /**
   * Dates outside 1583 to 9999 fail with a business calendar exception.
   */
  public function testDateRange(): void {
    $this->createCalendar('acme');
    $cases = [
      fn () => $this->calculator->isBusinessDay('acme', CalendarDate::fromString('1500-06-01')),
      fn () => $this->calculator->holidaysForYear('acme', 10000),
      fn () => $this->calculator->addBusinessDays('acme', CalendarDate::fromString('9999-12-30'), 5),
      fn () => $this->calculator->nextBusinessDay('acme', CalendarDate::fromString('9999-12-31')),
      fn () => $this->calculator->isBusinessDay('acme', new \DateTimeImmutable('1200-01-01T00:00:00Z')),
    ];
    foreach ($cases as $index => $case) {
      try {
        $case();
        $this->fail("Case $index must throw.");
      }
      catch (BusinessCalendarException $e) {
        $this->assertInstanceOf(DateOutOfRangeException::class, $e);
      }
    }
    // The last day itself works, and counting up to it does too.
    $this->assertTrue($this->calculator->isBusinessDay('acme', CalendarDate::fromString('9999-12-31')));
    $this->assertSame(1, $this->calculator->businessDaysBetween('acme', CalendarDate::fromString('9999-12-30'), CalendarDate::fromString('9999-12-31')));
    $this->assertSame(-1, $this->calculator->businessDaysBetween('acme', CalendarDate::fromString('1583-01-04'), CalendarDate::fromString('1583-01-03')));
  }

}
