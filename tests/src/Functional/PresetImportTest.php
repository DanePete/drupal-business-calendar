<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Functional;

use Drupal\business_calendar\Entity\BusinessCalendar;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\business_calendar\Traits\LoadCalendarTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests importing holiday presets from the admin UI.
 */
#[Group('business_calendar')]
#[RunTestsInSeparateProcesses]
final class PresetImportTest extends BrowserTestBase {

  use LoadCalendarTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['business_calendar', 'business_calendar_test'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Presets import with overrides; bad presets and duplicates are refused.
   */
  public function testImport(): void {
    $assert = $this->assertSession();
    $this->drupalLogin($this->drupalCreateUser(['administer business calendars']));
    $this->drupalGet('admin/config/regional/business-calendar/import');
    $assert->pageTextContains('United States: federal holidays');
    $assert->pageTextContains('Canada: federal statutory holidays');
    $assert->pageTextContains('United Kingdom: England and Wales bank holidays');
    // Sources are linked when they are web addresses, and only then.
    $assert->linkByHrefExists('https://www.opm.gov/policy-data-oversight/pay-leave/federal-holidays/');
    $assert->linkByHrefExists('https://example.test/holidays');
    $assert->linkByHrefNotExists('javascript:alert(1)');
    $assert->responseNotContains('javascript:alert(1)');

    $this->submitForm([
      'preset' => 'us_federal',
      'label' => 'Acme warehouse',
      'id' => 'acme_warehouse',
      'timezone' => 'America/Chicago',
    ], 'Import');
    $assert->pageTextContains('Imported Acme warehouse.');
    $assert->addressEquals('admin/config/regional/business-calendar/manage/acme_warehouse');
    $assert->pageTextContains('Thanksgiving Day');
    $calendar = $this->loadCalendar('acme_warehouse');
    $this->assertSame('America/Chicago', $calendar->getTimezoneId());
    $this->assertCount(11, $calendar->getRules());

    // The preset's own name, ID and time zone when nothing is entered.
    $this->drupalGet('admin/config/regional/business-calendar/import');
    $this->submitForm(['preset' => 'uk_england_wales'], 'Import');
    $calendar = $this->loadCalendar('uk_england_wales');
    $this->assertSame('England and Wales bank holidays', $calendar->label());
    $this->assertSame('Europe/London', $calendar->getTimezoneId());

    // A second import under the same machine name is refused.
    $this->drupalGet('admin/config/regional/business-calendar/import');
    $this->submitForm(['preset' => 'uk_england_wales'], 'Import');
    $assert->pageTextContains('A calendar with the machine name uk_england_wales already exists.');

    // A preset that does not validate is refused and logged.
    $this->drupalGet('admin/config/regional/business-calendar/import');
    $this->submitForm(['preset' => 'northwind_broken'], 'Import');
    $assert->pageTextContains('This preset cannot be imported; the details are in the site log.');
    $this->assertNull(BusinessCalendar::load('northwind_broken'));
  }

}
