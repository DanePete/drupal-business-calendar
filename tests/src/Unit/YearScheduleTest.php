<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Unit;

use Drupal\business_calendar\Engine\YearSchedule;
use Drupal\business_calendar\Model\CalendarDate;
use Drupal\business_calendar\Model\Holiday;
use Drupal\business_calendar\Model\TimeRange;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the precomputed year of business days.
 */
#[CoversClass(YearSchedule::class)]
#[Group('business_calendar')]
final class YearScheduleTest extends UnitTestCase {

  /**
   * Weekdays open 09:00-17:00, weekends closed.
   *
   * @return array<int, list<\Drupal\business_calendar\Model\TimeRange>>
   *   Weekly hours.
   */
  private function weekdays(): array {
    $hours = [];
    for ($weekday = 1; $weekday <= 7; $weekday++) {
      $hours[$weekday] = $weekday <= 5 ? [TimeRange::fromStrings('09:00', '17:00')] : [];
    }
    return $hours;
  }

  /**
   * Counts and flags match a plain count of weekdays.
   */
  public function testCountsWeekdays(): void {
    foreach ([2026 => 261, 2027 => 261, 2028 => 260, 2100 => 261] as $year => $weekdays) {
      $schedule = new YearSchedule($year, $this->weekdays(), []);
      $this->assertSame($weekdays, $schedule->count(), "$year");
      $this->assertSame(CalendarDate::isLeapYear($year) ? 366 : 365, $schedule->getLength());
    }
  }

  /**
   * Only a year open 00:00-24:00 every day is open around the clock.
   */
  public function testOpenAroundTheClock(): void {
    $all_day = array_fill(1, 7, [TimeRange::fromStrings('00:00', '24:00')]);
    $this->assertTrue((new YearSchedule(2026, $all_day, []))->isOpenAroundTheClock());
    $this->assertFalse((new YearSchedule(2026, $this->weekdays(), []))->isOpenAroundTheClock());

    $christmas = new Holiday('christmas_day', 'Christmas Day', CalendarDate::fromString('2026-12-25'));
    $this->assertFalse((new YearSchedule(2026, $all_day, [$christmas]))->isOpenAroundTheClock());
    $short = new Holiday('christmas_eve', 'Christmas Eve', CalendarDate::fromString('2026-12-24'), NULL, TRUE, [TimeRange::fromStrings('00:00', '12:00')]);
    $this->assertFalse((new YearSchedule(2026, $all_day, [$short]))->isOpenAroundTheClock());
  }

  /**
   * Closures remove a day; special hours replace its hours; closures win.
   */
  public function testHolidaysApply(): void {
    $christmas = new Holiday('christmas_day', 'Christmas Day', CalendarDate::fromString('2026-12-25'));
    $eve = new Holiday('christmas_eve', 'Christmas Eve', CalendarDate::fromString('2026-12-24'), NULL, TRUE, [TimeRange::fromStrings('09:00', '12:00')]);
    $clash = new Holiday('clash', 'Clash', CalendarDate::fromString('2026-12-25'), NULL, TRUE, [TimeRange::fromStrings('10:00', '11:00')]);
    $schedule = new YearSchedule(2026, $this->weekdays(), [$eve, $clash, $christmas]);

    $index = $schedule->indexOf(CalendarDate::fromString('2026-12-24'));
    $this->assertTrue($schedule->isBusinessDayAt($index));
    $this->assertSame('09:00-12:00', TimeRange::formatList($schedule->hoursAt($index)));
    $this->assertSame(['christmas_eve'], array_map(static fn (Holiday $h): string => $h->ruleId, $schedule->holidaysAt($index)));

    $index = $schedule->indexOf(CalendarDate::fromString('2026-12-25'));
    $this->assertFalse($schedule->isBusinessDayAt($index));
    $this->assertSame([], $schedule->hoursAt($index));
    $this->assertSame(['clash', 'christmas_day'], array_map(static fn (Holiday $h): string => $h->ruleId, $schedule->holidaysAt($index)));
    $this->assertSame(260, $schedule->count());

    // Of two holidays with special hours on one day, the first wins.
    $late = new Holiday('late', 'Late opening', CalendarDate::fromString('2026-12-24'), NULL, TRUE, [TimeRange::fromStrings('13:00', '15:00')]);
    $schedule = new YearSchedule(2026, $this->weekdays(), [$eve, $late]);
    $this->assertSame('09:00-12:00', TimeRange::formatList($schedule->hoursAt($schedule->indexOf(CalendarDate::fromString('2026-12-24')))));

    // A special-hours day can open a day that is normally closed.
    $saturday = new Holiday('open_day', 'Open day', CalendarDate::fromString('2026-12-19'), NULL, TRUE, [TimeRange::fromStrings('10:00', '14:00')]);
    $schedule = new YearSchedule(2026, $this->weekdays(), [$saturday]);
    $this->assertTrue($schedule->isBusinessDayAt($schedule->indexOf(CalendarDate::fromString('2026-12-19'))));
    $this->assertSame(262, $schedule->count());
  }

  /**
   * A moved holiday affects only the dates inside the schedule's year.
   */
  public function testMovedAcrossYears(): void {
    $new_year = new Holiday('new_years_day', "New Year's Day", CalendarDate::fromString('2028-01-01'), CalendarDate::fromString('2027-12-31'));
    $schedule2027 = new YearSchedule(2027, $this->weekdays(), [$new_year]);
    $this->assertFalse($schedule2027->isBusinessDayAt($schedule2027->indexOf(CalendarDate::fromString('2027-12-31'))));
    $schedule2028 = new YearSchedule(2028, $this->weekdays(), [$new_year]);
    $this->assertSame(['new_years_day'], array_map(static fn (Holiday $h): string => $h->ruleId, $schedule2028->holidaysAt(0)));
    $this->assertSame(260, $schedule2028->count(), 'Saturday 1 January was closed anyway.');
  }

  /**
   * Counting clamps to the year and finding stops at its edges.
   */
  public function testCountAndFind(): void {
    $schedule = new YearSchedule(2026, $this->weekdays(), []);
    $this->assertSame(0, $schedule->countBetween(10, 9));
    $this->assertSame(261, $schedule->countBetween(-5, 400));
    // 1 January 2026 is a Thursday: Thursday and Friday, then a weekend.
    $this->assertSame(2, $schedule->countBetween(0, 3));
    $this->assertSame(0, $schedule->findNth(0, 1, 1));
    $this->assertSame(4, $schedule->findNth(0, 3, 1));
    $this->assertNull($schedule->findNth(360, 10, 1));
    $this->assertNull($schedule->findNth(1, 3, -1));
    $this->assertSame('2026-12-31', $schedule->dateAt(364)->toString());
    $this->expectException(\InvalidArgumentException::class);
    $schedule->indexOf(CalendarDate::fromString('2027-01-01'));
  }

  /**
   * Schedules survive serialization, which is how they are cached.
   */
  public function testSerializable(): void {
    $schedule = new YearSchedule(2026, $this->weekdays(), [new Holiday('x', 'X', CalendarDate::fromString('2026-05-01'))]);
    $copy = unserialize(serialize($schedule), [
      'allowed_classes' => [YearSchedule::class, Holiday::class, CalendarDate::class, TimeRange::class],
    ]);
    $this->assertInstanceOf(YearSchedule::class, $copy);
    $this->assertSame($schedule->count(), $copy->count());
    $this->assertSame('X', $copy->holidaysAt($copy->indexOf(CalendarDate::fromString('2026-05-01')))[0]->label);
  }

}
