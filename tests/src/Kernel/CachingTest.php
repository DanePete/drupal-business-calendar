<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Kernel;

use Drupal\business_calendar\BusinessCalendarCalculator;
use Drupal\business_calendar\BusinessCalendarInterface;
use Drupal\business_calendar\Entity\BusinessCalendar;
use Drupal\business_calendar\Event\HolidaysAlterEvent;
use Drupal\business_calendar\Model\CalendarDate;
use Drupal\business_calendar\Model\Holiday;
use Drupal\business_calendar\Model\HolidayRule;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\Cache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that computed years are cached, tagged and invalidated correctly.
 */
#[CoversClass(BusinessCalendarCalculator::class)]
#[CoversClass(HolidaysAlterEvent::class)]
#[Group('business_calendar')]
#[RunTestsInSeparateProcesses]
final class CachingTest extends BusinessCalendarKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'business_calendar', 'business_calendar_test'];

  /**
   * Returns how many times the alter event fired for a calendar and year.
   */
  private function dispatches(string $calendar, int $year): int {
    return \Drupal::state()->get('business_calendar_test.count', [])["$calendar:$year"] ?? 0;
  }

  /**
   * Returns a persistent cache item's properties, or NULL.
   *
   * The cache ID format is internal; this test pins it so that a change is
   * deliberate.
   *
   * @return array<string, mixed>|null
   *   The item's properties, such as "data", "tags" and "expire".
   */
  private function cached(BusinessCalendarInterface $calendar, string $kind, int $year, string $langcode = 'en'): ?array {
    $cid = implode(':', ['v2', $calendar->id(), $calendar->getComputationHash(), $langcode, $kind, $year]);
    $item = $this->container->get('cache.business_calendar')->get($cid);
    return $item === FALSE ? NULL : (array) $item;
  }

  /**
   * Years are computed once, then served from cache, tagged by calendar.
   */
  public function testCachedAndTagged(): void {
    $calendar = $this->createCalendar('acme', [
      [
        'id' => 'christmas_day',
        'label' => 'Christmas Day',
        'type' => 'fixed',
        'month' => 12,
        'day' => 25,
        'observance' => 'next',
      ],
    ]);
    $this->assertTrue($this->calculator->isBusinessDay('acme', CalendarDate::fromString('2026-12-24')));
    // The 2026 schedule needs the holidays of 2025, 2026 and 2027.
    $this->assertSame(1, $this->dispatches('acme', 2026));
    $this->assertSame(1, $this->dispatches('acme', 2025));
    $this->assertSame(1, $this->dispatches('acme', 2027));

    // The same request reuses the memory layer.
    $this->calculator->addBusinessDays('acme', CalendarDate::fromString('2026-03-01'), 30);
    $this->calculator->holidaysForYear('acme', 2026);
    $this->assertSame(1, $this->dispatches('acme', 2026));

    // A fresh calculator (a new request) reads the persistent bin.
    $this->container->get('cache.business_calendar_memory')->deleteAll();
    $this->calculator->isBusinessDay('acme', CalendarDate::fromString('2026-12-24'));
    $this->assertSame(1, $this->dispatches('acme', 2026));

    foreach ([['schedule', 2026], ['holidays', 2025], ['holidays', 2026], ['holidays', 2027]] as [$kind, $year]) {
      $item = $this->cached($calendar, $kind, $year);
      $this->assertIsArray($item, "$kind $year");
      $this->assertContains('config:business_calendar.business_calendar.acme', $item['tags']);
      // Unused entries expire so garbage collection removes them.
      $this->assertGreaterThan(\Drupal::time()->getRequestTime(), $item['expire']);
    }
    $this->assertNull($this->cached($calendar, 'schedule', 2030), 'Years never asked for are not computed.');

    // Saving the calendar invalidates every computed year.
    $calendar->setRule(HolidayRule::fromArray([
      'id' => 'boxing_day',
      'label' => 'Boxing Day',
      'type' => 'fixed',
      'month' => 12,
      'day' => 26,
      'observance' => 'next',
    ]));
    $calendar->save();
    $calendar = $this->loadCalendar('acme');
    $this->assertFalse($this->calculator->isBusinessDay($calendar, CalendarDate::fromString('2026-12-28')), 'Boxing Day 2026 (Saturday) is observed on Monday 28.');
    $this->assertSame(2, $this->dispatches('acme', 2026));
  }

  /**
   * A subscriber's changes are applied, and its cache tag clears them.
   */
  public function testAlterEvent(): void {
    $this->createCalendar('acme', [
      [
        'id' => 'labor_day',
        'label' => 'Labor Day',
        'type' => 'nth_weekday',
        'month' => 9,
        'weekday' => 1,
        'nth' => 1,
        'observance' => 'none',
      ],
    ]);
    $state = \Drupal::state();
    $state->set('business_calendar_test.add', [['acme', '2026-08-14', 'Stocktake']]);
    $this->assertFalse($this->calculator->isBusinessDay('acme', CalendarDate::fromString('2026-08-14')));
    $holidays = $this->calculator->holidaysForYear('acme', 2026);
    $this->assertSame(['test_added', 'labor_day'], array_map(static fn (Holiday $h): string => $h->ruleId, $holidays));

    // Removing through the subscriber only takes effect once the calendar's
    // tags are invalidated, as the event's documentation says.
    $state->set('business_calendar_test.remove', ['labor_day']);
    $this->assertFalse($this->calculator->isBusinessDay('acme', CalendarDate::fromString('2026-09-07')));
    Cache::invalidateTags($this->loadCalendar('acme')->getCacheTags());
    $this->assertTrue($this->calculator->isBusinessDay('acme', CalendarDate::fromString('2026-09-07')));
  }

  /**
   * Unsaved calendars and edited copies never touch the shared cache.
   */
  public function testPreviewsAreIsolated(): void {
    $calendar = $this->createCalendar('acme', [
      [
        'id' => 'founders_day',
        'label' => 'Founders Day',
        'type' => 'fixed',
        'month' => 6,
        'day' => 1,
        'observance' => 'none',
      ],
    ]);
    $this->assertFalse($this->calculator->isBusinessDay('acme', CalendarDate::fromString('2026-06-01')));

    // An edited copy, as a form preview builds it.
    $copy = clone $calendar;
    $copy->enforceIsNew();
    $copy->removeRule('founders_day');
    $this->assertTrue($this->calculator->isBusinessDay($copy, CalendarDate::fromString('2026-06-01')));
    $this->assertNull($this->cached($copy, 'schedule', 2026));
    // An edited copy that is not marked new gets entries of its own.
    $edited = clone $calendar;
    $edited->removeRule('founders_day');
    $this->assertNotSame($calendar->getComputationHash(), $edited->getComputationHash());
    $this->assertTrue($this->calculator->isBusinessDay($edited, CalendarDate::fromString('2026-06-01')));
    $this->assertIsArray($this->cached($edited, 'schedule', 2026));

    // The saved calendar's entries and answer are untouched.
    $this->assertIsArray($this->cached($calendar, 'schedule', 2026));
    $this->container->get('cache.business_calendar_memory')->deleteAll();
    $this->assertFalse($this->calculator->isBusinessDay('acme', CalendarDate::fromString('2026-06-01')));

    // A calendar never saved is computed without caching.
    $new = BusinessCalendar::create(['id' => 'draft', 'label' => 'Draft', 'timezone' => 'UTC']);
    $this->assertTrue($this->calculator->isBusinessDay($new, CalendarDate::fromString('2026-06-01')));
    $this->assertNull($this->cached($new, 'schedule', 2026));
  }

  /**
   * Translated labels are cached per language.
   */
  public function testCacheIdVariesByLanguage(): void {
    $calendar = $this->createCalendar('acme');
    $this->calculator->holidaysForYear('acme', 2026);
    $this->assertIsArray($this->cached($calendar, 'holidays', 2026, 'en'));
    $this->assertNull($this->cached($calendar, 'holidays', 2026, 'fr'));
  }

  /**
   * Only years near today are persisted; far years are computed in memory.
   */
  public function testPersistenceWindow(): void {
    $calendar = $this->createCalendar('acme');
    $current = (int) gmdate('Y', \Drupal::time()->getCurrentTime());
    $this->assertTrue($this->calculator->isBusinessDay('acme', CalendarDate::create($current + 200, 6, 1 + (8 - CalendarDate::create($current + 200, 6, 1)->isoWeekday()) % 7)));
    $this->assertNull($this->cached($calendar, 'schedule', $current + 200), 'A year far from today is not written to the bin.');
    $this->calculator->isBusinessDay('acme', CalendarDate::create($current, 6, 1));
    $this->assertIsArray($this->cached($calendar, 'schedule', $current));
    // The far year is still answered from memory within the process.
    \Drupal::state()->set('business_calendar_test.count', []);
    $this->calculator->isBusinessDay('acme', CalendarDate::create($current + 200, 6, 2));
    $this->assertSame([], \Drupal::state()->get('business_calendar_test.count'));
  }

  /**
   * A long-running process notices results invalidated by another process.
   *
   * Tag invalidation in another process does not reach this process's
   * memory, so remembered years are re-checked against the bin after a
   * minute.
   */
  public function testLongRunningProcess(): void {
    $this->createCalendar('acme');
    $time = new class (\Drupal::time()->getCurrentTime()) implements TimeInterface {

      public function __construct(public int $now) {}

      /**
       * {@inheritdoc}
       */
      public function getRequestTime(): int {
        return $this->now;
      }

      /**
       * {@inheritdoc}
       */
      public function getRequestMicroTime(): float {
        return $this->now;
      }

      /**
       * {@inheritdoc}
       */
      public function getCurrentTime(): int {
        return $this->now;
      }

      /**
       * {@inheritdoc}
       */
      public function getCurrentMicroTime(): float {
        return $this->now;
      }

    };
    $calculator = new BusinessCalendarCalculator(
      $this->container->get('entity_type.manager'),
      $this->container->get('cache.business_calendar'),
      $this->container->get('cache.business_calendar_memory'),
      $this->container->get('event_dispatcher'),
      $time,
      $this->container->get('language_manager'),
    );
    $calculator->isBusinessDay('acme', CalendarDate::fromString('2026-06-01'));
    $this->assertSame(1, $this->dispatches('acme', 2026));

    // Another process clears the persistent items; this one's memory does
    // not know.
    $this->container->get('cache.business_calendar')->deleteAll();
    $calculator->isBusinessDay('acme', CalendarDate::fromString('2026-06-01'));
    $this->assertSame(1, $this->dispatches('acme', 2026), 'Within a minute, memory answers.');

    $time->now += 61;
    $calculator->isBusinessDay('acme', CalendarDate::fromString('2026-06-01'));
    $this->assertSame(2, $this->dispatches('acme', 2026), 'After a minute, the invalidation is seen.');
  }

  /**
   * Rules added before observance take part in collisions.
   *
   * GOV.UK-style Christmas 2027 falls on a Saturday: Christmas on Monday 27,
   * Boxing Day on Tuesday 28. An external closure on Monday 27 pushes both
   * substitutes on, as a configured rule would.
   */
  public function testRulesAlterEvent(): void {
    $this->createCalendar('acme', [
      [
        'id' => 'christmas_day',
        'label' => 'Christmas Day',
        'type' => 'fixed',
        'month' => 12,
        'day' => 25,
        'observance' => 'next',
      ],
      [
        'id' => 'boxing_day',
        'label' => 'Boxing Day',
        'type' => 'fixed',
        'month' => 12,
        'day' => 26,
        'observance' => 'next',
      ],
    ]);
    \Drupal::state()->set('business_calendar_test.add_rules', [['acme', '2027-12-27', 'Stocktake']]);
    $observed = [];
    foreach ($this->calculator->holidaysForYear('acme', 2027) as $holiday) {
      $observed[$holiday->ruleId] = $holiday->getObservedDate()->toString();
    }
    $this->assertSame([
      'test_rule_0' => '2027-12-27',
      'christmas_day' => '2027-12-28',
      'boxing_day' => '2027-12-29',
    ], $observed);
  }

}
