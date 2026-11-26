<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Functional;

use Drupal\business_calendar\Entity\BusinessCalendar;
use Drupal\business_calendar\Model\CalendarDate;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that uninstalling removes everything the module created.
 */
#[Group('business_calendar')]
#[RunTestsInSeparateProcesses]
final class UninstallTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['business_calendar'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Calendars, the date format and the cache table go; nothing is left.
   */
  public function testUninstall(): void {
    BusinessCalendar::create(['id' => 'acme', 'label' => 'Acme', 'timezone' => 'UTC'])->save();
    $this->container->get('business_calendar.calculator')->isBusinessDay('acme', CalendarDate::fromString('2026-06-01'));
    $schema = $this->container->get('database')->schema();
    $this->assertTrue($schema->tableExists('cache_business_calendar'));
    $this->assertNotEmpty($this->container->get('database')->select('cache_business_calendar')->countQuery()->execute()?->fetchField());

    $this->container->get('module_installer')->uninstall(['business_calendar']);

    $this->assertFalse($schema->tableExists('cache_business_calendar'));
    $this->assertSame([], $this->container->get('config.factory')->listAll('business_calendar.'));
    // The date format the module installed goes with it.
    $this->assertNull($this->container->get('entity_type.manager')->getStorage('date_format')->loadUnchanged('business_calendar_date'));
    $this->assertSame(0, (int) $this->container->get('database')->select('key_value', 'k')
      ->condition('collection', '%business_calendar%', 'LIKE')
      ->countQuery()->execute()?->fetchField());

    // And it installs again cleanly.
    $this->container->get('module_installer')->install(['business_calendar']);
    $this->assertSame([], $this->container->get('config.factory')->listAll('business_calendar.'));
    $this->assertNotNull($this->container->get('entity_type.manager')->getStorage('date_format')->loadUnchanged('business_calendar_date'));
  }

}
