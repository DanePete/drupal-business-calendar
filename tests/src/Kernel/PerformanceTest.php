<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Kernel;

use Drupal\business_calendar\BusinessCalendarCalculator;
use Drupal\business_calendar\Model\CalendarDate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Guards the work the calculator does, and its speed, at realistic scale.
 *
 * The work guards are exact: how many years are computed for an operation.
 * The time budgets are generous (several times the measured figures in the
 * build report) so that a slow CI runner does not fail them, while a
 * regression to per-day recomputation, which is orders of magnitude slower,
 * still does. When BROWSERTEST_OUTPUT_DIRECTORY is set, the measured figures
 * are written to business_calendar-performance.json there.
 */
#[CoversClass(BusinessCalendarCalculator::class)]
#[Group('business_calendar')]
#[RunTestsInSeparateProcesses]
final class PerformanceTest extends BusinessCalendarKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'business_calendar', 'business_calendar_test'];

  /**
   * Measured figures, keyed by scenario.
   *
   * @var array<string, float|int>
   */
  private array $figures = [];

  /**
   * Runs the scenarios and checks their budgets.
   */
  public function testBudgets(): void {
    $repository = $this->container->get('business_calendar.preset_repository');
    $repository->createCalendar('uk_england_wales', 'uk')->save();

    // A warehouse calendar with a year of one-off closures on top of the
    // preset: 13 recurring rules and 200 one-off days.
    $calendar = $repository->createCalendar('us_federal', 'busy');
    $start = CalendarDate::fromString('2026-01-05');
    $holidays = $calendar->get('holidays');
    for ($i = 0; $i < 200; $i++) {
      $holidays['closure_' . $i] = [
        'label' => 'Closure ' . $i,
        'type' => 'date',
        'date' => $start->addDays($i * 3)->toString(),
        'observance' => 'none',
      ];
    }
    $calendar->set('holidays', $holidays);
    $calendar->save();

    // Cold: the first question about a year computes three years of
    // holidays and one schedule, and fires the alter event three times.
    $time = $this->measure(fn () => $this->calculator->isBusinessDay('uk', CalendarDate::fromString('2027-06-01')));
    $this->figures['cold_first_question_uk_ms'] = round($time * 1000, 3);
    $this->assertSame(['uk:2026' => 1, 'uk:2027' => 1, 'uk:2028' => 1], \Drupal::state()->get('business_calendar_test.count'));
    $this->assertLessThan(0.25, $time);

    $time = $this->measure(fn () => $this->calculator->isBusinessDay('busy', CalendarDate::fromString('2026-06-01')));
    $this->figures['cold_first_question_213_rules_ms'] = round($time * 1000, 3);
    $this->assertLessThan(0.5, $time);

    // Warm: answers come from the in-memory schedule.
    $busy = $this->loadCalendar('busy');
    $day = CalendarDate::fromString('2026-01-01');
    $time = $this->measure(function () use ($busy, $day): void {
      for ($i = 0; $i < 10000; $i++) {
        $this->calculator->isBusinessDay($busy, $day->addDays($i % 365));
      }
    });
    $this->figures['warm_is_business_day_us'] = round($time / 10000 * 1e6, 2);
    $this->assertLessThan(0.0005, $time / 10000);

    // A delivery estimate: five business days ahead, ten thousand times.
    $time = $this->measure(function () use ($busy, $day): void {
      for ($i = 0; $i < 10000; $i++) {
        $this->calculator->addBusinessDays($busy, $day->addDays($i % 300), 5);
      }
    });
    $this->figures['warm_add_5_business_days_us'] = round($time / 10000 * 1e6, 2);
    $this->assertLessThan(0.001, $time / 10000);

    // Counting across a century touches each year once.
    \Drupal::state()->set('business_calendar_test.count', []);
    $time = $this->measure(fn () => $this->calculator->businessDaysBetween('uk', CalendarDate::fromString('2000-01-01'), CalendarDate::fromString('2099-12-31')));
    $this->figures['cold_count_100_years_ms'] = round($time * 1000, 3);
    $this->assertLessThanOrEqual(102, count(\Drupal::state()->get('business_calendar_test.count')), 'Each year is computed at most once.');
    $this->assertLessThan(5.0, $time);
    $time = $this->measure(fn () => $this->calculator->businessDaysBetween('uk', CalendarDate::fromString('2000-01-01'), CalendarDate::fromString('2099-12-31')));
    $this->figures['warm_count_100_years_ms'] = round($time * 1000, 3);
    $this->assertLessThan(0.05, $time);

    // Next opening from a Friday evening before a bank holiday weekend.
    $friday = new \DateTimeImmutable('2027-05-28 18:00', new \DateTimeZone('Europe/London'));
    $this->calculator->nextOpening('uk', $friday);
    $time = $this->measure(function () use ($friday): void {
      for ($i = 0; $i < 1000; $i++) {
        $this->calculator->nextOpening('uk', $friday);
      }
    });
    $this->figures['warm_next_opening_us'] = round($time / 1000 * 1e6, 2);
    $this->assertLessThan(0.005, $time / 1000);

    // Calendars that never close, or never open, used to walk ten years of
    // days converting each to instants.
    $all_day = [['start' => '00:00', 'end' => '24:00']];
    $this->createCalendar('always', [], ['hours' => self::hours([1, 2, 3, 4, 5, 6, 7], $all_day)]);
    $this->createCalendar('never', [], ['hours' => self::hours([])]);
    $noon = new \DateTimeImmutable('2026-06-01T12:00:00Z');
    $this->calculator->nextClosing('always', $noon);
    $this->calculator->nextOpening('never', $noon);
    $time = $this->measure(fn () => $this->assertNull($this->calculator->nextClosing('always', $noon)));
    $this->figures['warm_next_closing_always_open_ms'] = round($time * 1000, 3);
    // The review measured 50 ms before years were skipped.
    $this->assertLessThan(0.01, $time);
    $time = $this->measure(fn () => $this->assertNull($this->calculator->nextOpening('never', $noon)));
    $this->figures['warm_next_opening_never_open_ms'] = round($time * 1000, 3);
    // The review measured 14 ms before closed years were skipped.
    $this->assertLessThan(0.005, $time);

    // The admin list with fifty calendars.
    for ($i = 0; $i < 46; $i++) {
      $repository->createCalendar('ca_federal', 'list_' . $i)->save();
    }
    $list = $this->container->get('entity_type.manager')->getListBuilder('business_calendar');
    $time = $this->measure(function () use ($list): void {
      $build = $list->render();
      $this->container->get('renderer')->renderInIsolation($build);
    });
    $this->figures['list_50_calendars_render_ms'] = round($time * 1000, 3);
    $this->assertLessThan(5.0, $time);

    $directory = getenv('BROWSERTEST_OUTPUT_DIRECTORY');
    if (is_string($directory) && $directory !== '' && is_dir($directory)) {
      file_put_contents($directory . '/business_calendar-performance.json', json_encode($this->figures + ['php' => PHP_VERSION], JSON_PRETTY_PRINT));
    }
  }

  /**
   * Returns how long a callable takes, in seconds.
   */
  private function measure(callable $callable): float {
    $start = hrtime(TRUE);
    $callable();
    return (hrtime(TRUE) - $start) / 1e9;
  }

}
