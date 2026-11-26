<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Kernel;

use Drupal\business_calendar\BusinessCalendarCalculator;
use Drupal\business_calendar\Exception\DateOutOfRangeException;
use Drupal\business_calendar\Exception\InvalidCalendarException;
use Drupal\business_calendar\Exception\NoBusinessDayException;
use Drupal\business_calendar\Exception\UnknownCalendarException;
use Drupal\business_calendar\Model\CalendarDate;
use Drupal\business_calendar\Model\Holiday;
use Drupal\business_calendar\Model\TimeRange;
use Drupal\Component\Datetime\TimeInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the calculator's answers on real calendars.
 */
#[CoversClass(BusinessCalendarCalculator::class)]
#[Group('business_calendar')]
#[RunTestsInSeparateProcesses]
final class BusinessCalendarCalculatorTest extends BusinessCalendarKernelTestBase {

  /**
   * A warehouse open weekdays, with US-style holidays and a short day.
   */
  protected function setUp(): void {
    parent::setUp();
    $this->createCalendar('warehouse', [
      [
        'id' => 'new_years_day',
        'label' => "New Year's Day",
        'type' => 'fixed',
        'month' => 1,
        'day' => 1,
        'observance' => 'nearest',
      ],
      [
        'id' => 'independence_day',
        'label' => 'Independence Day',
        'type' => 'fixed',
        'month' => 7,
        'day' => 4,
        'observance' => 'nearest',
      ],
      [
        'id' => 'thanksgiving',
        'label' => 'Thanksgiving Day',
        'type' => 'nth_weekday',
        'month' => 11,
        'weekday' => 4,
        'nth' => 4,
        'observance' => 'none',
      ],
      [
        'id' => 'day_after_thanksgiving',
        'label' => 'Day after Thanksgiving',
        'type' => 'nth_weekday',
        'month' => 11,
        'weekday' => 4,
        'nth' => 4,
        'offset' => 1,
        'observance' => 'none',
      ],
      [
        'id' => 'christmas_eve',
        'label' => 'Christmas Eve',
        'type' => 'fixed',
        'month' => 12,
        'day' => 24,
        'observance' => 'none',
        'hours' => [['start' => '09:00', 'end' => '12:00']],
      ],
      [
        'id' => 'christmas_day',
        'label' => 'Christmas Day',
        'type' => 'fixed',
        'month' => 12,
        'day' => 25,
        'observance' => 'nearest',
      ],
    ]);
  }

  /**
   * Business days skip weekends, closures and observed dates.
   */
  public function testIsBusinessDay(): void {
    $expected = [
      // Thursday.
      '2026-11-25' => TRUE,
      // Thanksgiving and the day after.
      '2026-11-26' => FALSE,
      '2026-11-27' => FALSE,
      // Saturday.
      '2026-11-28' => FALSE,
      // Christmas Eve is a short day, still a business day.
      '2026-12-24' => TRUE,
      '2026-12-25' => FALSE,
      // Independence Day 2026 is a Saturday, observed on Friday 3 July.
      '2026-07-03' => FALSE,
      '2026-07-06' => TRUE,
      // New Year's Day 2028 is a Saturday, observed on Friday 31 December.
      '2027-12-31' => FALSE,
      '2027-12-30' => TRUE,
    ];
    foreach ($expected as $date => $business_day) {
      $this->assertSame($business_day, $this->calculator->isBusinessDay('warehouse', CalendarDate::fromString($date)), $date);
    }
  }

  /**
   * An instant is read as a date in the calendar's time zone.
   */
  public function testInstantsUseTheCalendarTimeZone(): void {
    // 02:00 UTC on Friday 27 November is still Thursday evening (a business
    // day) in Chicago.
    $instant = new \DateTimeImmutable('2026-11-27T02:00:00+00:00');
    $this->assertFalse($this->calculator->isBusinessDay('warehouse', $instant), 'Thanksgiving evening in Chicago.');
    $this->assertSame('2026-11-30', $this->calculator->nextBusinessDay('warehouse', $instant)->toString());
    $this->assertSame('2026-11-25', $this->calculator->previousBusinessDay('warehouse', $instant)->toString());
  }

  /**
   * Next and previous business days, with and without the start day.
   */
  public function testNextAndPrevious(): void {
    $friday = CalendarDate::fromString('2026-12-18');
    $this->assertSame('2026-12-21', $this->calculator->nextBusinessDay('warehouse', $friday)->toString());
    $this->assertSame('2026-12-18', $this->calculator->nextBusinessDay('warehouse', $friday, TRUE)->toString());
    $saturday = CalendarDate::fromString('2026-12-19');
    $this->assertSame('2026-12-21', $this->calculator->nextBusinessDay('warehouse', $saturday, TRUE)->toString());
    $this->assertSame('2026-12-18', $this->calculator->previousBusinessDay('warehouse', $saturday, TRUE)->toString());
    $this->assertSame('2026-12-17', $this->calculator->previousBusinessDay('warehouse', $friday)->toString());
    // Across the year boundary: 31 December 2027 is New Year's Day observed.
    $this->assertSame('2028-01-03', $this->calculator->nextBusinessDay('warehouse', CalendarDate::fromString('2027-12-30'))->toString());
    $this->assertSame('2027-12-30', $this->calculator->previousBusinessDay('warehouse', CalendarDate::fromString('2028-01-03'))->toString());
  }

  /**
   * Adding business days follows the WORKDAY() convention.
   */
  public function testAddBusinessDays(): void {
    $cases = [
      // Friday + 1 is Monday; Saturday + 1 is Monday too.
      ['2026-12-18', 1, '2026-12-21'],
      ['2026-12-19', 1, '2026-12-21'],
      // Zero returns the start, even a Saturday.
      ['2026-12-19', 0, '2026-12-19'],
      // Over Thanksgiving: Wednesday + 1 is the Monday after.
      ['2026-11-25', 1, '2026-11-30'],
      // Over Christmas: the short Christmas Eve counts.
      ['2026-12-23', 1, '2026-12-24'],
      ['2026-12-23', 2, '2026-12-28'],
      // Backwards.
      ['2026-12-21', -1, '2026-12-18'],
      ['2026-12-19', -1, '2026-12-18'],
      ['2026-11-30', -1, '2026-11-25'],
      // Across the year boundary and the 2027-12-31 observance.
      ['2027-12-29', 2, '2028-01-03'],
      ['2028-01-03', -2, '2027-12-29'],
    ];
    foreach ($cases as [$start, $days, $expected]) {
      $this->assertSame($expected, $this->calculator->addBusinessDays('warehouse', CalendarDate::fromString($start), $days)->toString(), "$start + $days");
    }
  }

  /**
   * Counting is the exact inverse of adding, checked against brute force.
   *
   * Checks 400 start days spread over three years, each with counts from -40
   * to 40, and compares every count with a day-by-day walk.
   */
  public function testBetweenIsTheInverseOfAdd(): void {
    $start = CalendarDate::fromString('2026-01-01');
    for ($i = 0; $i < 400; $i++) {
      $day = $start->addDays($i * 3 % 1096);
      foreach ([-40, -7, -1, 0, 1, 5, 40] as $n) {
        $target = $this->calculator->addBusinessDays('warehouse', $day, $n);
        $this->assertSame($n, $this->calculator->businessDaysBetween('warehouse', $day, $target), "$day + $n = $target");
      }
      $other = $day->addDays(($i * 37) % 90 - 45);
      $this->assertSame($this->bruteForceBetween($day, $other), $this->calculator->businessDaysBetween('warehouse', $day, $other), "$day to $other");
    }
  }

  /**
   * Large spans are fast and exact.
   */
  public function testLargeSpans(): void {
    // Adding then subtracting returns to the start only from a business day;
    // 2 January 2026 is a Friday.
    $start = CalendarDate::fromString('2026-01-02');
    $far = $this->calculator->addBusinessDays('warehouse', $start, 25000);
    $this->assertSame(25000, $this->calculator->businessDaysBetween('warehouse', $start, $far));
    $this->assertSame($start->toString(), $this->calculator->addBusinessDays('warehouse', $far, -25000)->toString());
    $this->assertGreaterThan(2120, $far->year);
    // Weekdays across a century, less the holidays that fall on them.
    $count = $this->calculator->businessDaysBetween('warehouse', CalendarDate::fromString('2099-12-31'), CalendarDate::fromString('2199-12-31'));
    $this->assertSame($this->bruteForceBetween(CalendarDate::fromString('2099-12-31'), CalendarDate::fromString('2199-12-31')), $count);
  }

  /**
   * Holidays for a year carry names and actual and observed dates.
   */
  public function testHolidaysForYear(): void {
    $holidays = $this->calculator->holidaysForYear('warehouse', 2028);
    $summary = array_map(static fn (Holiday $h): string => $h->ruleId . ' ' . $h->date . ' ' . $h->getObservedDate(), $holidays);
    $this->assertSame([
      'new_years_day 2028-01-01 2027-12-31',
      'independence_day 2028-07-04 2028-07-04',
      'thanksgiving 2028-11-23 2028-11-23',
      'day_after_thanksgiving 2028-11-24 2028-11-24',
      'christmas_eve 2028-12-24 2028-12-24',
      'christmas_day 2028-12-25 2028-12-25',
    ], $summary);
    $this->assertSame("New Year's Day", $holidays[0]->label);
    $this->assertTrue($holidays[0]->isMoved());
    $this->assertFalse($holidays[4]->isClosure());
  }

  /**
   * Range and single-day holiday lookups select by affected date.
   */
  public function testHolidaysBetweenAndOn(): void {
    $between = $this->calculator->holidaysBetween('warehouse', CalendarDate::fromString('2027-12-20'), CalendarDate::fromString('2028-01-05'));
    $this->assertSame(['christmas_eve', 'christmas_day', 'new_years_day'], array_map(static fn (Holiday $h): string => $h->ruleId, $between));
    // Reversed arguments give the same result.
    $this->assertEquals($between, $this->calculator->holidaysBetween('warehouse', CalendarDate::fromString('2028-01-05'), CalendarDate::fromString('2027-12-20')));
    $on = $this->calculator->holidaysOn('warehouse', CalendarDate::fromString('2027-12-31'));
    $this->assertSame(['new_years_day'], array_map(static fn (Holiday $h): string => $h->ruleId, $on));
    $this->assertSame([], $this->calculator->holidaysOn('warehouse', CalendarDate::fromString('2027-12-30')));
    // Christmas Day 2027 (a Saturday) is observed on Friday 24, which is
    // also Christmas Eve; the closure wins over the short day. Both are
    // listed, ordered by observed and then actual date.
    $on = $this->calculator->holidaysOn('warehouse', CalendarDate::fromString('2027-12-24'));
    $this->assertSame(['christmas_eve', 'christmas_day'], array_map(static fn (Holiday $h): string => $h->ruleId, $on));
    $this->assertFalse($this->calculator->isBusinessDay('warehouse', CalendarDate::fromString('2027-12-24')));
  }

  /**
   * Opening hours and periods reflect holidays and special hours.
   */
  public function testOpeningHoursAndPeriods(): void {
    $this->assertSame('09:00-12:00', TimeRange::formatList($this->calculator->openingHours('warehouse', CalendarDate::fromString('2026-12-24'))));
    $this->assertSame([], $this->calculator->openingHours('warehouse', CalendarDate::fromString('2026-12-25')));
    $periods = $this->calculator->openingPeriods('warehouse', CalendarDate::fromString('2026-12-24'));
    $this->assertCount(1, $periods);
    $this->assertSame('2026-12-24T09:00:00-06:00', $periods[0]->start->format(DATE_ATOM));
    $this->assertSame('2026-12-24T12:00:00-06:00', $periods[0]->end->format(DATE_ATOM));
    $this->assertSame(3 * 3600, $periods[0]->getDuration());
  }

  /**
   * Opening and closing instants, including holidays in between.
   */
  public function testIsOpenAtNextOpeningNextClosing(): void {
    $chicago = new \DateTimeZone('America/Chicago');
    $at = static fn (string $time): \DateTimeImmutable => new \DateTimeImmutable($time, $chicago);
    $this->assertTrue($this->calculator->isOpenAt('warehouse', $at('2026-12-23 09:00')));
    $this->assertTrue($this->calculator->isOpenAt('warehouse', $at('2026-12-23 16:59:59')));
    $this->assertFalse($this->calculator->isOpenAt('warehouse', $at('2026-12-23 17:00')));
    $this->assertFalse($this->calculator->isOpenAt('warehouse', $at('2026-12-24 13:00')));
    // The same instant given in UTC.
    $this->assertTrue($this->calculator->isOpenAt('warehouse', new \DateTimeImmutable('2026-12-23T15:00:00Z')));

    // After the short day: closed over Christmas and the weekend.
    $this->assertSame('2026-12-28T09:00:00-06:00', $this->calculator->nextOpening('warehouse', $at('2026-12-24 12:00'))?->format(DATE_ATOM));
    $this->assertSame('2026-12-24T12:00:00-06:00', $this->calculator->nextClosing('warehouse', $at('2026-12-24 10:00'))?->format(DATE_ATOM));
    // While closed, the next closing is the end of the next period.
    $this->assertSame('2026-12-28T17:00:00-06:00', $this->calculator->nextClosing('warehouse', $at('2026-12-25 10:00'))?->format(DATE_ATOM));
    // Exactly at opening time, the calendar is open, so the next opening is
    // the following day's.
    $this->assertSame('2026-12-22T09:00:00-06:00', $this->calculator->nextOpening('warehouse', $at('2026-12-21 09:00'))?->format(DATE_ATOM));
    // Results are in the calendar's zone even when asked in another.
    $this->assertSame('America/Chicago', $this->calculator->nextOpening('warehouse', new \DateTimeImmutable('2026-12-21T00:00:00Z'))?->getTimezone()->getName());
  }

  /**
   * Overnight opening across midnight is one period.
   */
  public function testOvernightOpening(): void {
    $this->createCalendar('night_shift', [], [
      'timezone' => 'Europe/London',
      'hours' => [
        'monday' => [['start' => '22:00', 'end' => '24:00']],
        'tuesday' => [['start' => '00:00', 'end' => '06:00']],
        'wednesday' => [],
        'thursday' => [],
        'friday' => [],
        'saturday' => [],
        'sunday' => [],
      ],
    ]);
    $london = new \DateTimeZone('Europe/London');
    $monday_night = new \DateTimeImmutable('2026-06-01 23:00', $london);
    $this->assertTrue($this->calculator->isOpenAt('night_shift', $monday_night));
    $this->assertTrue($this->calculator->isOpenAt('night_shift', new \DateTimeImmutable('2026-06-02 00:00', $london)));
    $this->assertSame('2026-06-02T06:00:00+01:00', $this->calculator->nextClosing('night_shift', $monday_night)?->format(DATE_ATOM));
    // Midnight is not an opening; the next one is the following Monday.
    $this->assertSame('2026-06-08T22:00:00+01:00', $this->calculator->nextOpening('night_shift', $monday_night)?->format(DATE_ATOM));
    // Asked from inside the second half, the period still ends at 06:00.
    $this->assertSame('2026-06-02T06:00:00+01:00', $this->calculator->nextClosing('night_shift', new \DateTimeImmutable('2026-06-02 01:00', $london))?->format(DATE_ATOM));
  }

  /**
   * DST transitions in America/Chicago and Europe/London.
   *
   * Calendar days stay days: adding business days never drifts by an hour.
   * Opening periods are real time: a night shift spanning the change lasts
   * one hour less in spring and one more in autumn.
   */
  public function testDaylightSavingTransitions(): void {
    $every_day = self::hours([1, 2, 3, 4, 5, 6, 7], [['start' => '00:00', 'end' => '04:00']]);
    $this->createCalendar('chicago_nights', [], ['timezone' => 'America/Chicago', 'hours' => $every_day]);
    $this->createCalendar('london_nights', [], ['timezone' => 'Europe/London', 'hours' => $every_day]);

    $cases = [
      // Spring forward: four wall-clock hours are three real ones.
      ['chicago_nights', '2026-03-08', 3],
      ['chicago_nights', '2026-03-09', 4],
      ['london_nights', '2026-03-29', 3],
      // Fall back: five real hours.
      ['chicago_nights', '2026-11-01', 5],
      ['london_nights', '2026-10-25', 5],
    ];
    foreach ($cases as [$calendar, $date, $hours]) {
      $periods = $this->calculator->openingPeriods($calendar, CalendarDate::fromString($date));
      $this->assertSame($hours * 3600, $periods[0]->getDuration(), "$calendar $date");
    }

    // A closing time that happens twice is read as its first occurrence: a
    // shift ending at 01:30 on the fall-back night ends at 01:30 BST
    // (00:30 UTC), not an hour later at 01:30 GMT.
    $this->createCalendar('london_short', [], [
      'timezone' => 'Europe/London',
      'hours' => self::hours([1, 2, 3, 4, 5, 6, 7], [['start' => '00:00', 'end' => '01:30']]),
    ]);
    $this->assertTrue($this->calculator->isOpenAt('london_short', new \DateTimeImmutable('2026-10-25T00:29:59Z')));
    $this->assertFalse($this->calculator->isOpenAt('london_short', new \DateTimeImmutable('2026-10-25T00:30:00Z')));
    $this->assertFalse($this->calculator->isOpenAt('london_short', new \DateTimeImmutable('2026-10-25T01:00:00Z')));
    $this->assertSame('2026-10-25T01:30:00+01:00', $this->calculator->nextClosing('london_short', new \DateTimeImmutable('2026-10-24T23:30:00Z'))?->format(DATE_ATOM));
    // 04:00 GMT is closing time on the long night.
    $this->assertFalse($this->calculator->isOpenAt('london_nights', new \DateTimeImmutable('2026-10-25T04:00:00Z')));
    $this->assertTrue($this->calculator->isOpenAt('london_nights', new \DateTimeImmutable('2026-10-25T03:59:59Z')));
    // In Chicago, 02:30 on 8 March does not exist; 03:30 CDT (08:30 UTC) is
    // inside the period, 04:00 CDT (09:00 UTC) is closing time.
    $this->assertTrue($this->calculator->isOpenAt('chicago_nights', new \DateTimeImmutable('2026-03-08T08:30:00Z')));
    $this->assertFalse($this->calculator->isOpenAt('chicago_nights', new \DateTimeImmutable('2026-03-08T09:00:00Z')));
    $this->assertSame('2026-03-08T04:00:00-05:00', $this->calculator->nextClosing('chicago_nights', new \DateTimeImmutable('2026-03-08T07:00:00Z'))?->format(DATE_ATOM));

    // Day arithmetic over the transitions is unaffected.
    $this->assertSame('2026-03-09', $this->calculator->addBusinessDays('chicago_nights', CalendarDate::fromString('2026-03-08'), 1)->toString());
    $this->assertSame('2026-11-02', $this->calculator->addBusinessDays('chicago_nights', CalendarDate::fromString('2026-11-01'), 1)->toString());
    $this->assertSame('2026-10-26', $this->calculator->nextBusinessDay('london_nights', new \DateTimeImmutable('2026-10-25T23:30:00Z'))->toString());
    // 23:30 UTC on 25 October is 23:30 GMT, still the 25th in London.
    $this->assertSame('2026-10-25', CalendarDate::fromDateTime(new \DateTimeImmutable('2026-10-25T23:30:00Z'), new \DateTimeZone('Europe/London'))->toString());
  }

  /**
   * Hours touching the spring-forward gap keep exactly their real part.
   */
  public function testHoursInTheSpringGap(): void {
    // Chicago, 8 March 2026: 02:00-03:00 does not exist.
    $this->createCalendar('chicago_gap', [], [
      'timezone' => 'America/Chicago',
      'hours' => self::hours([7], [['start' => '02:00', 'end' => '02:30']]),
    ]);
    $this->assertSame([], $this->calculator->openingPeriods('chicago_gap', CalendarDate::fromString('2026-03-08')));
    // London, 29 March 2026: 01:00-02:00 does not exist; 02:00-02:30 BST does.
    $this->createCalendar('london_gap', [], [
      'timezone' => 'Europe/London',
      'hours' => self::hours([7], [['start' => '01:30', 'end' => '02:30']]),
    ]);
    $periods = $this->calculator->openingPeriods('london_gap', CalendarDate::fromString('2026-03-29'));
    $this->assertCount(1, $periods);
    $this->assertSame('2026-03-29T02:00:00+01:00', $periods[0]->start->format(DATE_ATOM));
    $this->assertSame('2026-03-29T02:30:00+01:00', $periods[0]->end->format(DATE_ATOM));
    // On an ordinary Sunday the same hours are an hour long.
    $this->assertSame(3600, $this->calculator->openingPeriods('london_gap', CalendarDate::fromString('2026-04-05'))[0]->getDuration());
  }

  /**
   * A calendar with no holidays, and one that is never open.
   */
  public function testEmptyCalendars(): void {
    $this->createCalendar('plain');
    $this->assertSame([], $this->calculator->holidaysForYear('plain', 2026));
    $this->assertSame(261, $this->calculator->businessDaysBetween('plain', CalendarDate::fromString('2025-12-31'), CalendarDate::fromString('2026-12-31')));

    $this->createCalendar('never_open', [], ['hours' => self::hours([])]);
    $this->assertFalse($this->calculator->isBusinessDay('never_open', CalendarDate::fromString('2026-06-01')));
    $this->assertNull($this->calculator->nextOpening('never_open', new \DateTimeImmutable('2026-06-01')));
    $this->assertNull($this->calculator->nextClosing('never_open', new \DateTimeImmutable('2026-06-01')));
    try {
      $this->calculator->nextBusinessDay('never_open', CalendarDate::fromString('2026-06-01'));
      $this->fail('A calendar that never opens has no next business day.');
    }
    catch (NoBusinessDayException) {
      // Expected.
    }
    $this->expectException(NoBusinessDayException::class);
    $this->calculator->addBusinessDays('never_open', CalendarDate::fromString('2026-06-01'), 1);
  }

  /**
   * A calendar that never closes has no next opening or closing.
   */
  public function testAlwaysOpen(): void {
    $all_day = [['start' => '00:00', 'end' => '24:00']];
    $this->createCalendar('always', [], ['hours' => self::hours([1, 2, 3, 4, 5, 6, 7], $all_day)]);
    $now = new \DateTimeImmutable('2026-06-01T12:00:00Z');
    $this->assertTrue($this->calculator->isOpenAt('always', $now));
    $this->assertNull($this->calculator->nextOpening('always', $now));
    $this->assertNull($this->calculator->nextClosing('always', $now));

    // Open around the clock except on Christmas Day, years ahead: the search
    // skips whole years, but not the one with the closure. The opening after
    // it is found although that period outlasts the ten-year search.
    $this->createCalendar('always_but_christmas', [
      [
        'id' => 'christmas_day',
        'label' => 'Christmas Day',
        'type' => 'fixed',
        'month' => 12,
        'day' => 25,
        'first_year' => 2030,
      ],
    ], ['hours' => self::hours([1, 2, 3, 4, 5, 6, 7], $all_day), 'timezone' => 'UTC']);
    $this->assertSame('2030-12-25T00:00:00+00:00', $this->calculator->nextClosing('always_but_christmas', $now)?->format(DATE_ATOM));
    $this->assertSame('2030-12-26T00:00:00+00:00', $this->calculator->nextOpening('always_but_christmas', $now)?->format(DATE_ATOM));
  }

  /**
   * Bad calendars and dates fail with the documented exceptions.
   */
  public function testErrors(): void {
    try {
      $this->calculator->isBusinessDay('no_such_calendar', CalendarDate::fromString('2026-01-01'));
      $this->fail('Unknown calendars must throw.');
    }
    catch (UnknownCalendarException $e) {
      $this->assertStringContainsString('no_such_calendar', $e->getMessage());
    }

    try {
      $this->calculator->isBusinessDay('warehouse', CalendarDate::fromString('1500-01-01'));
      $this->fail('Dates before 1583 must throw.');
    }
    catch (DateOutOfRangeException) {
      // Expected.
    }
    try {
      $this->calculator->holidaysForYear('warehouse', 10000);
      $this->fail('Years after 9999 must throw.');
    }
    catch (DateOutOfRangeException) {
      // Expected.
    }

    // Invalid configuration written behind the forms' back.
    $calendar = $this->createCalendar('broken');
    \Drupal::configFactory()->getEditable('business_calendar.business_calendar.broken')
      ->set('holidays', [
        'x' => ['label' => 'X', 'type' => 'fixed', 'month' => 2, 'day' => 31, 'observance' => 'none'],
      ])
      ->save();
    try {
      $this->calculator->isBusinessDay('broken', CalendarDate::fromString('2026-01-01'));
      $this->fail('Invalid stored rules must throw.');
    }
    catch (InvalidCalendarException $e) {
      $this->assertStringContainsString('broken', $e->getMessage());
    }
    \Drupal::configFactory()->getEditable('business_calendar.business_calendar.broken')
      ->set('holidays', [])
      ->set('timezone', 'Mars/Olympus_Mons')
      ->save();
    $this->expectException(InvalidCalendarException::class);
    $this->calculator->today('broken');
    unset($calendar);
  }

  /**
   * Today is the calendar's local date, from the time service.
   */
  public function testToday(): void {
    $time = $this->createStub(TimeInterface::class);
    // 03:00 UTC on 1 July 2026: still 30 June in Chicago, 1 July in London.
    $time->method('getCurrentTime')->willReturn((new \DateTimeImmutable('2026-07-01T03:00:00Z'))->getTimestamp());
    $time->method('getRequestTime')->willReturn((new \DateTimeImmutable('2026-07-01T03:00:00Z'))->getTimestamp());
    $this->container->set('datetime.time', $time);
    $calculator = new BusinessCalendarCalculator(
      $this->container->get('entity_type.manager'),
      $this->container->get('cache.business_calendar'),
      $this->container->get('cache.business_calendar_memory'),
      $this->container->get('event_dispatcher'),
      $time,
      $this->container->get('language_manager'),
    );
    $this->assertSame('2026-06-30', $calculator->today('warehouse')->toString());
    $this->createCalendar('london', [], ['timezone' => 'Europe/London']);
    $this->assertSame('2026-07-01', $calculator->today('london')->toString());
  }

  /**
   * Counts business days by walking day by day.
   */
  private function bruteForceBetween(CalendarDate $from, CalendarDate $to): int {
    $calendar = $this->loadCalendar('warehouse');
    $count = 0;
    if ($to->isAfter($from)) {
      for ($day = $from->addDays(1); !$day->isAfter($to); $day = $day->addDays(1)) {
        $count += $this->calculator->isBusinessDay($calendar, $day) ? 1 : 0;
      }
      return $count;
    }
    for ($day = $to; $day->isBefore($from); $day = $day->addDays(1)) {
      $count -= $this->calculator->isBusinessDay($calendar, $day) ? 1 : 0;
    }
    return $count;
  }

}
