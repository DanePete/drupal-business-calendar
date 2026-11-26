<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\business_calendar\Traits\LoadCalendarTrait;
use Drush\TestTraits\DrushTestTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Drush commands against a real site.
 */
#[Group('business_calendar')]
#[RunTestsInSeparateProcesses]
final class DrushCommandsTest extends BrowserTestBase {

  use LoadCalendarTrait;

  use DrushTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['business_calendar'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Presets are listed and imported; holidays and dates are explained.
   */
  public function testCommands(): void {
    $this->drush('business-calendar:presets', [], ['format' => 'json']);
    $presets = json_decode($this->getOutput(), TRUE);
    $this->assertSame(['ca_federal', 'uk_england_wales', 'us_federal'], array_keys($presets));
    $this->assertSame(11, $presets['us_federal']['rules']);

    $this->drush('business-calendar:import-preset', [
      'us_federal',
    ], ['id' => 'warehouse', 'timezone' => 'America/Chicago']);
    // drush() has already asserted exit code 0. Drush 14 has no "success" log
    // level, so the message goes through io()->success() on both majors.
    $this->assertStringContainsString('Created business calendar warehouse', $this->getOutput() . $this->getErrorOutput());
    $this->assertSame('America/Chicago', $this->loadCalendar('warehouse')->getTimezoneId());

    $this->drush('business-calendar:holidays', ['warehouse', '2028'], ['format' => 'json']);
    $rows = json_decode($this->getOutput(), TRUE);
    $this->assertCount(11, $rows);
    $this->assertSame([
      'observed' => '2027-12-31',
      'weekday' => 'Fri',
      'label' => "New Year's Day",
      'date' => '2028-01-01',
      'moved' => 'yes',
      'effect' => 'closed',
      'rule' => 'new_years_day',
    ], $rows[0]);

    // The table format shows the default columns.
    $this->drush('bc-holidays', ['warehouse', '2026']);
    $this->assertStringContainsString('Independence Day', $this->getOutput());
    $this->assertStringContainsString('2026-07-03', $this->getOutput());

    $this->drush('business-calendar:check', ['warehouse', '2027-12-31'], ['format' => 'json']);
    $check = json_decode($this->getOutput(), TRUE);
    $this->assertSame('no', $check['business_day']);
    $this->assertSame("New Year's Day", $check['holidays']);
    $this->assertSame('2028-01-03', $check['next_business_day']);
    $this->assertSame('2027-12-30', $check['previous_business_day']);
    $this->assertArrayNotHasKey('open', $check);

    $this->drush('business-calendar:check', ['warehouse', '2027-12-30 16:30'], ['format' => 'json']);
    $check = json_decode($this->getOutput(), TRUE);
    $this->assertSame('yes', $check['open']);
    $this->assertSame('2027-12-30 17:00 CST', $check['next_closing']);
    $this->assertSame('2028-01-03 09:00 CST', $check['next_opening']);
    $this->assertSame('09:00-17:00', $check['opening_hours']);
  }

  /**
   * Mistakes fail with a non-zero exit code and a helpful message.
   */
  public function testErrors(): void {
    $this->drush('business-calendar:holidays', ['no_such_calendar', '2026'], [], NULL, NULL, 1);
    $this->assertStringContainsString('There is no business calendar "no_such_calendar"', $this->getErrorOutput());

    $this->drush('business-calendar:import-preset', ['us_federal']);
    $this->drush('business-calendar:holidays', ['us_federal', '26'], [], NULL, NULL, 1);
    $this->assertStringContainsString('four-digit year', $this->getErrorOutput());
    $this->drush('business-calendar:check', ['us_federal', '2026-02-30'], [], NULL, NULL, 1);
    $this->assertStringContainsString('is not a real date', $this->getErrorOutput());
    // A date with a time is checked as strictly as a date alone.
    $this->drush('business-calendar:check', ['us_federal', '2026-02-30 10:00'], [], NULL, NULL, 1);
    $this->assertStringContainsString('is not a real date', $this->getErrorOutput());
    $this->drush('business-calendar:check', ['us_federal', '2026-06-01 24:00'], [], NULL, NULL, 1);
    $this->assertStringContainsString('is not a date (YYYY-MM-DD)', $this->getErrorOutput());
    $this->drush('business-calendar:import-preset', ['us_federal'], [], NULL, NULL, 1);
    $this->assertStringContainsString('already exists', $this->getErrorOutput());
    $this->drush('business-calendar:import-preset', ['no_such_preset'], ['id' => 'x'], NULL, NULL, 1);
    $this->assertStringContainsString('There is no business calendar preset "no_such_preset"', $this->getErrorOutput());
  }

}
