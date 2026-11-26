<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Kernel;

use Drupal\business_calendar\BusinessCalendarCalculator;
use Drupal\business_calendar\BusinessCalendarListBuilder;
use Drupal\business_calendar\Form\BusinessCalendarForm;
use Drupal\Component\Datetime\TimeInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the cache metadata of the admin list and the calendar preview.
 *
 * Both show holidays from today on, so they must expire at the calendar's
 * midnight, and both must carry each calendar's cache tags, which event
 * subscribers invalidate when their data changes.
 */
#[CoversClass(BusinessCalendarListBuilder::class)]
#[CoversClass(BusinessCalendarForm::class)]
#[Group('business_calendar')]
#[RunTestsInSeparateProcesses]
final class CacheabilityTest extends BusinessCalendarKernelTestBase {

  /**
   * Freezes the clock at an instant, for every service built afterwards.
   */
  private function freezeTime(string $instant): void {
    $timestamp = (new \DateTimeImmutable($instant))->getTimestamp();
    $time = $this->createStub(TimeInterface::class);
    $time->method('getCurrentTime')->willReturn($timestamp);
    $time->method('getRequestTime')->willReturn($timestamp);
    $this->container->set('datetime.time', $time);
    $this->container->set('business_calendar.calculator', new BusinessCalendarCalculator(
      $this->container->get('entity_type.manager'),
      $this->container->get('cache.business_calendar'),
      $this->container->get('cache.business_calendar_memory'),
      $this->container->get('event_dispatcher'),
      $time,
      $this->container->get('language_manager'),
    ));
  }

  /**
   * The list expires at the first calendar midnight and carries all tags.
   */
  public function testList(): void {
    $this->createCalendar('chicago', [
      ['id' => 'new_year', 'label' => 'New Year', 'type' => 'fixed', 'month' => 1, 'day' => 1, 'observance' => 'none'],
    ], ['timezone' => 'America/Chicago']);
    $this->createCalendar('london', [], ['timezone' => 'Europe/London']);
    // 23:59:30 on New Year's Eve in Chicago; already 05:59:30 on 1 January
    // in London, whose next midnight is 18 hours away.
    $this->freezeTime('2026-12-31T23:59:30-06:00');
    $build = $this->container->get('entity_type.manager')->getListBuilder('business_calendar')->render();
    $table = $build['scroll']['table'];
    $this->assertSame(30, $table['#cache']['max-age']);
    $this->assertContains('config:business_calendar_list', $table['#cache']['tags']);
    $this->assertContains('config:business_calendar.business_calendar.chicago', $table['#cache']['tags']);
    $this->assertContains('config:business_calendar.business_calendar.london', $table['#cache']['tags']);
    $rows = array_column($table['#rows'], 'next', 'label');
    $this->assertStringContainsString('New Year', (string) $rows['Acme chicago']);
  }

  /**
   * The edit form's twelve-month preview expires at the calendar's midnight.
   */
  public function testPreview(): void {
    $this->createCalendar('chicago', [], ['timezone' => 'America/Chicago']);
    $this->freezeTime('2026-12-31T23:59:30-06:00');
    $form = $this->container->get('entity.form_builder')->getForm($this->loadCalendar('chicago'), 'edit');
    $this->assertSame(30, $form['preview']['#cache']['max-age']);
    $this->assertContains('config:business_calendar.business_calendar.chicago', $form['preview']['#cache']['tags']);
    // The period shown starts on the calendar's today.
    $this->assertStringContainsString('31 Dec 2026', (string) $form['preview']['table']['table']['#caption']);
  }

}
