<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Unit;

use Drupal\business_calendar\Model\CalendarDate;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the time-zone-free date value object.
 */
#[CoversClass(CalendarDate::class)]
#[Group('business_calendar')]
final class CalendarDateTest extends UnitTestCase {

  /**
   * Malformed or impossible dates are refused.
   */
  #[DataProvider('providerInvalidStrings')]
  public function testInvalidStrings(string $value): void {
    $this->expectException(\InvalidArgumentException::class);
    CalendarDate::fromString($value);
  }

  /**
   * Strings that are not dates in YYYY-MM-DD form.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function providerInvalidStrings(): array {
    return [
      'empty' => [''],
      'slashes' => ['2026/12/25'],
      'no padding' => ['2026-1-5'],
      'with time' => ['2026-12-25T00:00'],
      'month 13' => ['2026-13-01'],
      'day 0' => ['2026-01-00'],
      '30 February' => ['2028-02-30'],
      '29 February in a common year' => ['2027-02-29'],
      '29 February 1900' => ['1900-02-29'],
      'year 0' => ['0000-01-01'],
      'trailing space' => ['2026-12-25 '],
    ];
  }

  /**
   * Leap years follow the Gregorian rule, including centuries.
   */
  public function testLeapYears(): void {
    $this->assertTrue(CalendarDate::isLeapYear(2000));
    $this->assertTrue(CalendarDate::isLeapYear(2028));
    $this->assertFalse(CalendarDate::isLeapYear(1900));
    $this->assertFalse(CalendarDate::isLeapYear(2100));
    $this->assertFalse(CalendarDate::isLeapYear(2027));
    $this->assertSame('2000-02-29', CalendarDate::fromString('2000-02-29')->toString());
    $this->assertSame(29, CalendarDate::daysInMonth(2028, 2));
    $this->assertSame(28, CalendarDate::daysInMonth(2100, 2));
    $this->assertSame(30, CalendarDate::daysInMonth(2026, 11));
    $this->assertSame(31, CalendarDate::daysInMonth(2026, 12));
  }

  /**
   * Day numbers and weekdays agree with PHP's own calendar everywhere.
   *
   * Walks the whole supported range in steps of 997 days (a prime, so every
   * weekday and month position comes up), plus the edges.
   */
  public function testDayNumbersMatchPhp(): void {
    $utc = new \DateTimeZone('UTC');
    $first = CalendarDate::fromString('0001-01-01')->toDayNumber();
    $last = CalendarDate::fromString('9999-12-31')->toDayNumber();
    $checked = 0;
    for ($number = $first; $number <= $last; $number += 997) {
      $date = CalendarDate::fromDayNumber($number);
      $php = (new \DateTimeImmutable('@' . ($number * 86400)))->setTimezone($utc);
      $this->assertSame($php->format('Y-m-d'), $date->toString());
      $this->assertSame((int) $php->format('N'), $date->isoWeekday());
      $this->assertSame((int) $php->format('z') + 1, $date->dayOfYear());
      $this->assertSame($number, $date->toDayNumber());
      $checked++;
    }
    $this->assertGreaterThan(3600, $checked);
    $this->assertSame('1970-01-01', CalendarDate::fromDayNumber(0)->toString());
    $this->assertSame(4, CalendarDate::fromDayNumber(0)->isoWeekday());
    $this->assertSame('9999-12-31', CalendarDate::fromDayNumber($last)->toString());
  }

  /**
   * The supported range ends at 0001-01-01 and 9999-12-31.
   */
  public function testRangeLimits(): void {
    $end = CalendarDate::fromString('9999-12-31');
    try {
      $end->addDays(1);
      $this->fail('Moving past 9999-12-31 must fail.');
    }
    catch (\InvalidArgumentException) {
      // Expected.
    }
    $this->expectException(\InvalidArgumentException::class);
    CalendarDate::fromString('0001-01-01')->addDays(-1);
  }

  /**
   * Adding days crosses months, leap days and centuries exactly.
   */
  public function testAddDays(): void {
    $date = CalendarDate::fromString('2028-02-28');
    $this->assertSame('2028-02-29', $date->addDays(1)->toString());
    $this->assertSame('2028-03-01', $date->addDays(2)->toString());
    $this->assertSame('2027-12-31', CalendarDate::fromString('2028-01-01')->addDays(-1)->toString());
    $this->assertSame('2100-03-01', CalendarDate::fromString('2100-02-28')->addDays(1)->toString());
    $this->assertSame('2026-12-25', CalendarDate::fromString('2026-12-25')->addDays(0)->toString());
    $this->assertSame(366, CalendarDate::fromString('2028-01-01')->daysUntil(CalendarDate::fromString('2029-01-01')));
    $this->assertSame(-365, CalendarDate::fromString('2027-01-01')->daysUntil(CalendarDate::fromString('2026-01-01')));
  }

  /**
   * Comparison helpers agree with each other.
   */
  public function testComparison(): void {
    $a = CalendarDate::fromString('2026-12-24');
    $b = CalendarDate::fromString('2026-12-25');
    $this->assertSame(-1, $a->compareTo($b));
    $this->assertSame(1, $b->compareTo($a));
    $this->assertSame(0, $a->compareTo(CalendarDate::create(2026, 12, 24)));
    $this->assertTrue($a->isBefore($b));
    $this->assertTrue($b->isAfter($a));
    $this->assertTrue($a->equals(CalendarDate::create(2026, 12, 24)));
    $this->assertFalse($a->isWeekend());
    $this->assertTrue(CalendarDate::fromString('2026-12-26')->isWeekend());
    $this->assertTrue(CalendarDate::fromString('2026-12-27')->isWeekend());
  }

  /**
   * The date of an instant depends on the time zone asked about.
   */
  public function testFromDateTimeUsesTheTimeZone(): void {
    $instant = new \DateTimeImmutable('2026-07-01T23:30:00+00:00');
    $this->assertSame('2026-07-01', CalendarDate::fromDateTime($instant)->toString());
    $this->assertSame('2026-07-02', CalendarDate::fromDateTime($instant, new \DateTimeZone('Asia/Tokyo'))->toString());
    // London is on summer time (UTC+1), so it is already 2 July there.
    $this->assertSame('2026-07-02', CalendarDate::fromDateTime($instant, new \DateTimeZone('Europe/London'))->toString());
    $this->assertSame('2026-07-01', CalendarDate::fromDateTime($instant, new \DateTimeZone('America/Chicago'))->toString());
    // UTC midnight is still the previous evening in Chicago: the classic
    // off-by-one that taking dates in the calendar's zone avoids.
    $midnight = new \DateTimeImmutable('2026-12-25T00:00:00+00:00');
    $this->assertSame('2026-12-24', CalendarDate::fromDateTime($midnight, new \DateTimeZone('America/Chicago'))->toString());
    // A mutable DateTime is accepted and not modified.
    $mutable = new \DateTime('2026-03-08T12:00:00', new \DateTimeZone('UTC'));
    CalendarDate::fromDateTime($mutable, new \DateTimeZone('Asia/Tokyo'));
    $this->assertSame('UTC', $mutable->getTimezone()->getName());
  }

  /**
   * Wall-clock times on DST change days resolve as documented.
   */
  public function testAtMinutesAcrossDaylightSaving(): void {
    $chicago = new \DateTimeZone('America/Chicago');
    // 8 March 2026: 02:00 CST jumps to 03:00 CDT.
    $spring = CalendarDate::fromString('2026-03-08');
    $this->assertSame('2026-03-08T01:30:00-06:00', $spring->atMinutes($chicago, 90)->format(DATE_ATOM));
    $this->assertSame('2026-03-08T03:00:00-05:00', $spring->atMinutes($chicago, 150)->format(DATE_ATOM), '02:30 does not exist: it is the instant the clocks change.');
    $this->assertSame('2026-03-08T03:00:00-05:00', $spring->atMinutes($chicago, 120)->format(DATE_ATOM));
    $this->assertSame('2026-03-08T03:00:00-05:00', $spring->atMinutes($chicago, 180)->format(DATE_ATOM));
    $this->assertSame('2026-03-09T00:00:00-05:00', $spring->atMinutes($chicago, 1440)->format(DATE_ATOM));
    // The day is 23 hours long.
    $this->assertSame(23 * 3600, $spring->atMinutes($chicago, 1440)->getTimestamp() - $spring->atMinutes($chicago)->getTimestamp());
    // 1 November 2026: 02:00 CDT falls back to 01:00 CST; 01:30 happens twice.
    $autumn = CalendarDate::fromString('2026-11-01');
    $this->assertSame('2026-11-01T01:30:00-05:00', $autumn->atMinutes($chicago, 90)->format(DATE_ATOM), 'An ambiguous time resolves to its first occurrence.');
    $this->assertSame(25 * 3600, $autumn->atMinutes($chicago, 1440)->getTimestamp() - $autumn->atMinutes($chicago)->getTimestamp());

    // East of Greenwich PHP alone would pick the second occurrence of an
    // ambiguous time; the first is used everywhere.
    $london = new \DateTimeZone('Europe/London');
    $this->assertSame('2026-03-29T02:00:00+01:00', CalendarDate::fromString('2026-03-29')->atMinutes($london, 90)->format(DATE_ATOM));
    $this->assertSame('2026-03-29T02:30:00+01:00', CalendarDate::fromString('2026-03-29')->atMinutes($london, 150)->format(DATE_ATOM));
    $this->assertSame('2026-10-25T01:30:00+01:00', CalendarDate::fromString('2026-10-25')->atMinutes($london, 90)->format(DATE_ATOM));
    $this->assertSame('2026-10-25T01:00:00+01:00', CalendarDate::fromString('2026-10-25')->atMinutes($london, 60)->format(DATE_ATOM));
    $this->assertSame('2026-10-25T02:00:00+00:00', CalendarDate::fromString('2026-10-25')->atMinutes($london, 120)->format(DATE_ATOM));
    $berlin = new \DateTimeZone('Europe/Berlin');
    $this->assertSame('2026-10-25T02:30:00+02:00', CalendarDate::fromString('2026-10-25')->atMinutes($berlin, 150)->format(DATE_ATOM));
    $sydney = new \DateTimeZone('Australia/Sydney');
    $this->assertSame('2026-04-05T02:30:00+11:00', CalendarDate::fromString('2026-04-05')->atMinutes($sydney, 150)->format(DATE_ATOM));
    $this->assertSame('2026-10-04T03:00:00+11:00', CalendarDate::fromString('2026-10-04')->atMinutes($sydney, 150)->format(DATE_ATOM), 'Southern-hemisphere spring gap.');
    // Santiago springs forward at midnight; Lord Howe by thirty minutes.
    $this->assertSame('2026-09-06T01:00:00-03:00', CalendarDate::fromString('2026-09-06')->atMinutes(new \DateTimeZone('America/Santiago'), 30)->format(DATE_ATOM));
    $this->assertSame('2026-10-04T02:30:00+11:00', CalendarDate::fromString('2026-10-04')->atMinutes(new \DateTimeZone('Australia/Lord_Howe'), 135)->format(DATE_ATOM));
    $utc = new \DateTimeZone('UTC');
    $this->assertSame('2026-06-01T12:00:00+00:00', CalendarDate::fromString('2026-06-01')->atMinutes($utc, 720)->format(DATE_ATOM));
  }

  /**
   * Time zones given as a fixed offset or an abbreviation have no changes.
   *
   * PHP lists no transitions for "+05:30" or "EST", the zones of a date
   * parsed from an ISO 8601 string with an offset.
   */
  public function testAtMinutesInFixedOffsets(): void {
    $date = CalendarDate::fromString('2026-06-01');
    $this->assertSame('2026-06-01T12:00:00+05:30', $date->atMinutes(new \DateTimeZone('+05:30'), 720)->format(DATE_ATOM));
    $this->assertSame('2026-06-01T12:00:00-05:00', $date->atMinutes(new \DateTimeZone('EST'), 720)->format(DATE_ATOM));
    $parsed = new \DateTimeImmutable('2026-06-01T09:00:00-03:00');
    $this->assertSame('2026-06-02T00:00:00-03:00', $date->atMinutes($parsed->getTimezone(), 1440)->format(DATE_ATOM));
  }

  /**
   * Midnight at the end of the last supported day is still an instant.
   */
  public function testEndOfLastDay(): void {
    $utc = new \DateTimeZone('UTC');
    $this->assertSame('10000-01-01T00:00:00+00:00', CalendarDate::fromString('9999-12-31')->atMinutes($utc, 1440)->format(DATE_ATOM));
    $this->assertSame('2027-01-01T00:00:00+00:00', CalendarDate::fromString('2026-12-31')->atMinutes($utc, 1440)->format(DATE_ATOM));
  }

  /**
   * Minutes outside a day are refused.
   */
  public function testAtMinutesBounds(): void {
    $this->expectException(\InvalidArgumentException::class);
    CalendarDate::fromString('2026-01-01')->atMinutes(new \DateTimeZone('UTC'), 1441);
  }

  /**
   * String, format and JSON forms.
   */
  public function testRepresentations(): void {
    $date = CalendarDate::fromString('2027-12-31');
    $this->assertSame('2027-12-31', (string) $date);
    $this->assertSame('"2027-12-31"', json_encode($date));
    $this->assertSame('Friday 31 December', $date->format('l j F'));
    $this->assertSame(365, $date->dayOfYear());
    $this->assertSame(366, CalendarDate::fromString('2028-12-31')->dayOfYear());
  }

}
