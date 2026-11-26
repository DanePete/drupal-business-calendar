<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Kernel;

use Drupal\business_calendar\Hook\BusinessCalendarRequirements;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the status report entry.
 */
#[CoversClass(BusinessCalendarRequirements::class)]
#[Group('business_calendar')]
#[RunTestsInSeparateProcesses]
final class RequirementsTest extends BusinessCalendarKernelTestBase {

  /**
   * Returns the module's requirement and its rendered description.
   *
   * @return array{0: array<string, mixed>, 1: string}
   *   The requirement and its description as plain text.
   */
  private function requirement(): array {
    $requirements = \Drupal::moduleHandler()->invoke('business_calendar', 'runtime_requirements');
    $this->assertArrayHasKey('business_calendar', $requirements);
    $requirement = $requirements['business_calendar'];
    $description = '';
    if (isset($requirement['description'])) {
      $build = $requirement['description'];
      $description = strip_tags((string) \Drupal::service('renderer')->renderInIsolation($build));
    }
    return [$requirement, $description];
  }

  /**
   * Valid calendars pass; problems are named with their calendar.
   */
  public function testSeverities(): void {
    [$requirement] = $this->requirement();
    $this->assertSame(RequirementSeverity::OK, $requirement['severity']);
    $this->assertSame('0 calendars', (string) $requirement['value']);

    $this->createCalendar('acme', [
      ['id' => 'new_year', 'label' => 'New Year', 'type' => 'fixed', 'month' => 1, 'day' => 1, 'observance' => 'none'],
    ]);
    [$requirement] = $this->requirement();
    $this->assertSame(RequirementSeverity::OK, $requirement['severity']);
    $this->assertSame('1 calendar', (string) $requirement['value']);

    // Only past one-off closures: nothing ahead.
    $this->createCalendar('northwind', [
      [
        'id' => 'old_closure',
        'label' => 'Old closure',
        'type' => 'date',
        'date' => '2001-01-02',
        'observance' => 'none',
      ],
    ]);
    [$requirement, $description] = $this->requirement();
    $this->assertSame(RequirementSeverity::Warning, $requirement['severity']);
    $this->assertStringContainsString('Acme northwind has no holidays or closures in the next twelve months', $description);

    $this->createCalendar('closed', [], ['hours' => self::hours([])]);
    [, $description] = $this->requirement();
    $this->assertStringContainsString('Acme closed has no opening hours', $description);

    $this->createCalendar('kyiv', [], ['timezone' => 'Europe/Kiev']);
    [, $description] = $this->requirement();
    $this->assertStringContainsString('Acme kyiv uses Europe/Kiev, an older name for its time zone', $description);

    $this->createCalendar('broken');
    $this->config('business_calendar.business_calendar.broken')->set('timezone', 'Nowhere/Special')->save();
    [$requirement, $description] = $this->requirement();
    $this->assertSame(RequirementSeverity::Error, $requirement['severity']);
    $this->assertStringContainsString('Acme broken cannot be used', $description);
    $this->assertStringContainsString('Nowhere/Special', $description);
  }

}
