<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Kernel;

use Drupal\business_calendar\Entity\BusinessCalendar;
use Drupal\business_calendar\Exception\InvalidCalendarException;
use Drupal\business_calendar\Model\HolidayRule;
use Drupal\business_calendar\Model\TimeRange;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the calendar entity's API and stored form.
 */
#[CoversClass(BusinessCalendar::class)]
#[Group('business_calendar')]
#[RunTestsInSeparateProcesses]
final class BusinessCalendarEntityTest extends BusinessCalendarKernelTestBase {

  /**
   * New calendars default to the site time zone and weekday hours.
   */
  public function testDefaults(): void {
    $this->config('system.date')->set('timezone.default', 'Europe/London')->save();
    $calendar = BusinessCalendar::create(['id' => 'acme', 'label' => 'Acme']);
    $this->assertSame('Europe/London', $calendar->getTimezoneId());
    $this->assertSame('Europe/London', $calendar->getTimezone()->getName());
    $weekly = $calendar->getWeeklyHours();
    $this->assertSame('09:00-17:00', TimeRange::formatList($weekly[1]));
    $this->assertSame('09:00-17:00', TimeRange::formatList($weekly[5]));
    $this->assertSame([], $weekly[6]);
    $this->assertSame([], $weekly[7]);
    $this->assertSame('', $calendar->getDescription());
    $this->assertSame([], $calendar->getRules());
  }

  /**
   * Rules are added, replaced in place and removed.
   */
  public function testRules(): void {
    $calendar = $this->createCalendar('acme');
    $rule = static fn (string $id, int $day): HolidayRule => HolidayRule::fromArray([
      'id' => $id,
      'label' => ucfirst($id),
      'type' => 'fixed',
      'month' => 1,
      'day' => $day,
      'observance' => 'none',
    ]);
    $calendar->setRule($rule('first', 1))->setRule($rule('second', 2))->setRule($rule('third', 3));
    $calendar->setRule($rule('second', 20));
    $this->assertSame(['first', 'second', 'third'], array_map(static fn (HolidayRule $r): string => $r->id, $calendar->getRules()));
    $this->assertSame(20, $calendar->getRule('second')?->day);
    $this->assertTrue($calendar->hasRule('third'));
    $calendar->removeRule('first')->removeRule('missing');
    $this->assertFalse($calendar->hasRule('first'));
    $this->assertNull($calendar->getRule('first'));
    $calendar->save();

    // The stored form is keyed by machine name and holds only the keys each
    // rule uses.
    $stored = $this->config('business_calendar.business_calendar.acme')->get('holidays');
    $this->assertSame([
      'second' => ['label' => 'Second', 'type' => 'fixed', 'month' => 1, 'day' => 20, 'observance' => 'none'],
      'third' => ['label' => 'Third', 'type' => 'fixed', 'month' => 1, 'day' => 3, 'observance' => 'none'],
    ], $stored);

    // A list of rules with "id" keys is accepted and stored keyed.
    $calendar->set('holidays', [
      ['id' => 'fourth', 'label' => 'Fourth', 'type' => 'fixed', 'month' => 1, 'day' => 4],
    ]);
    $this->assertSame(['fourth'], array_keys($calendar->get('holidays')));
  }

  /**
   * The weekend defaults to Saturday and Sunday and can be changed.
   */
  public function testWeekend(): void {
    $calendar = $this->createCalendar('acme');
    $this->assertSame([6, 7], $calendar->getWeekend());
    $hash = $calendar->getComputationHash();
    $calendar->setWeekend([6, 5, 5]);
    $this->assertSame([5, 6], $calendar->getWeekend());
    $this->assertNotSame($hash, $calendar->getComputationHash());
    $calendar->save();
    $this->assertSame([5, 6], $this->config('business_calendar.business_calendar.acme')->get('weekend'));
    try {
      $calendar->setWeekend([1, 2, 3, 4, 5, 6, 7]);
      $this->fail('Seven weekend days must be refused.');
    }
    catch (\InvalidArgumentException) {
      // Expected.
    }
    $this->expectException(\InvalidArgumentException::class);
    $calendar->setWeekend([0]);
  }

  /**
   * Hours are set per weekday and checked.
   */
  public function testHours(): void {
    $calendar = $this->createCalendar('acme');
    $calendar->setHours(6, TimeRange::parseList('10:00-14:00'));
    $calendar->setHours(1, []);
    $calendar->save();
    $this->assertSame([['start' => '10:00', 'end' => '14:00']], $this->config('business_calendar.business_calendar.acme')->get('hours.saturday'));
    $this->assertSame([], $this->config('business_calendar.business_calendar.acme')->get('hours.monday'));
    $this->expectException(\InvalidArgumentException::class);
    $calendar->setHours(8, []);
  }

  /**
   * Overlapping hours are refused by the setter.
   */
  public function testHoursMustBeOrdered(): void {
    $calendar = $this->createCalendar('acme');
    $this->expectException(\InvalidArgumentException::class);
    $calendar->setHours(1, [TimeRange::fromStrings('09:00', '13:00'), TimeRange::fromStrings('12:00', '17:00')]);
  }

  /**
   * Hand-edited configuration with empty values still loads.
   */
  public function testTolerantLoading(): void {
    $this->createCalendar('acme');
    // Write behind the schema checker's back, as a hand-edited file would.
    $name = 'business_calendar.business_calendar.acme';
    $storage = $this->container->get('config.storage');
    $data = $storage->read($name);
    $this->assertIsArray($data);
    $storage->write($name, ['description' => NULL, 'holidays' => NULL] + $data);
    $this->container->get('config.factory')->reset($name);
    $calendar = $this->loadCalendar('acme');
    $this->assertSame('', $calendar->getDescription());
    $this->assertSame([], $calendar->getRules());

    $data = $storage->read($name);
    $this->assertIsArray($data);
    $data['hours']['monday'] = [['start' => '17:00', 'end' => '09:00']];
    $storage->write($name, $data);
    $this->container->get('config.factory')->reset($name);
    $this->expectException(InvalidCalendarException::class);
    $this->loadCalendar('acme')->getWeeklyHours();
  }

  /**
   * The computation hash follows everything that changes results.
   */
  public function testComputationHash(): void {
    $calendar = $this->createCalendar('acme');
    $hash = $calendar->getComputationHash();
    $this->assertSame($hash, $this->loadCalendar('acme')->getComputationHash());
    $calendar->setDescription('Changed');
    $this->assertSame($hash, $calendar->getComputationHash(), 'The description does not affect results.');
    $calendar->setTimezoneId('Europe/London');
    $this->assertNotSame($hash, $calendar->getComputationHash());
  }

}
