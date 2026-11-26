<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Kernel;

use Drupal\business_calendar\Preset\Preset;
use Drupal\business_calendar\Preset\PresetRepository;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Symfony\Component\ErrorHandler\BufferingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests preset discovery and import.
 */
#[CoversClass(PresetRepository::class)]
#[Group('business_calendar')]
#[RunTestsInSeparateProcesses]
final class PresetRepositoryTest extends BusinessCalendarKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'business_calendar', 'business_calendar_test'];

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $container->register('business_calendar_test.logger', BufferingLogger::class)->addTag('logger');
  }

  /**
   * Presets from every module are found, sorted by label.
   */
  public function testDiscovery(): void {
    $presets = $this->container->get('business_calendar.preset_repository')->getPresets();
    $this->assertSame(['acme_closures', 'ca_federal', 'northwind_broken', 'uk_england_wales', 'us_federal'], array_keys($presets));
    $acme = $presets['acme_closures'];
    $this->assertInstanceOf(Preset::class, $acme);
    $this->assertSame('business_calendar_test', $acme->provider);
    $this->assertSame('business_calendar', $presets['us_federal']->provider);
    $this->assertCount(2, $acme->sources);
    $this->assertCount(11, $presets['us_federal']->values['holidays']);
    $this->assertSame('en', $presets['us_federal']->langcode);

    // A second module's preset with the same ID is ignored, with a warning.
    $this->assertSame('business_calendar', $presets['ca_federal']->provider);
    $logs = $this->bufferedLogs();
    $messages = array_map(static fn (array $log): string => strtr((string) $log[1], $log[2]), $logs);
    $this->assertContains('Holiday preset ca_federal from business_calendar_test is ignored: business_calendar already defines it.', $messages);
  }

  /**
   * Returns and clears what the test logger has buffered.
   *
   * @return array<int, array{mixed, string|\Stringable, array<string, mixed>}>
   *   The log records: level, message and context.
   */
  protected function bufferedLogs(): array {
    $logger = $this->container->get('business_calendar_test.logger');
    $this->assertInstanceOf(BufferingLogger::class, $logger);
    return $logger->cleanLogs();
  }

  /**
   * Importing applies overrides and validates the result.
   */
  public function testCreateCalendar(): void {
    $repository = $this->container->get('business_calendar.preset_repository');
    $calendar = $repository->createCalendar('us_federal', 'warehouse', [
      'label' => 'Acme warehouse',
      'timezone' => 'America/Chicago',
    ]);
    $this->assertTrue($calendar->isNew());
    $this->assertSame('warehouse', $calendar->id());
    $this->assertSame('Acme warehouse', $calendar->label());
    $this->assertSame('America/Chicago', $calendar->getTimezoneId());
    $this->assertCount(11, $calendar->getRules());
    $calendar->save();
    $this->assertCount(11, $this->calculator->holidaysForYear('warehouse', 2027));

    // An invalid preset is refused with its errors.
    try {
      $repository->createCalendar('northwind_broken', 'northwind');
      $this->fail('The broken preset must be refused.');
    }
    catch (\InvalidArgumentException $e) {
      $this->assertStringContainsString('holidays.impossible.month', $e->getMessage());
    }
    // An invalid override is refused too.
    try {
      $repository->createCalendar('us_federal', 'bad_zone', ['timezone' => 'Nowhere/Special']);
      $this->fail('An unknown time zone must be refused.');
    }
    catch (\InvalidArgumentException $e) {
      $this->assertStringContainsString('timezone', $e->getMessage());
    }
    // Discovery warned about the duplicate preset ID, as testDiscovery()
    // checks; drop the buffered warning so it is not printed at teardown.
    $this->bufferedLogs();
    $this->expectException(\InvalidArgumentException::class);
    $repository->createCalendar('no_such_preset', 'x');
  }

}
