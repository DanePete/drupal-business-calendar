<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Kernel;

use Drupal\business_calendar\BusinessCalendarCalculatorInterface;
use Drupal\business_calendar\BusinessCalendarInterface;
use Drupal\business_calendar\Entity\BusinessCalendar;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\business_calendar\Traits\LoadCalendarTrait;

/**
 * Shared setup for Business Calendar kernel tests.
 */
abstract class BusinessCalendarKernelTestBase extends KernelTestBase {

  use LoadCalendarTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'business_calendar'];

  /**
   * The calculator.
   */
  protected BusinessCalendarCalculatorInterface $calculator;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system', 'business_calendar']);
    $this->calculator = $this->container->get('business_calendar.calculator');
  }

  /**
   * Creates and saves a calendar.
   *
   * @param string $id
   *   The machine name.
   * @param list<array<string, mixed>> $holidays
   *   Holiday rules as configuration arrays.
   * @param array<string, mixed> $values
   *   Other entity values, such as timezone or hours.
   */
  protected function createCalendar(string $id, array $holidays = [], array $values = []): BusinessCalendarInterface {
    $calendar = BusinessCalendar::create($values + [
      'id' => $id,
      'label' => 'Acme ' . $id,
      'timezone' => 'America/Chicago',
      'holidays' => $holidays,
    ]);
    $calendar->save();
    return $calendar;
  }

  /**
   * Builds weekly hours with the same ranges on the given ISO weekdays.
   *
   * @param list<int> $weekdays
   *   ISO weekdays that are open.
   * @param list<array{start: string, end: string}> $ranges
   *   The ranges for each open day.
   *
   * @return array<string, list<array{start: string, end: string}>>
   *   The "hours" entity value.
   */
  protected static function hours(array $weekdays, array $ranges = [['start' => '09:00', 'end' => '17:00']]): array {
    $hours = [];
    foreach (BusinessCalendarInterface::WEEKDAYS as $weekday => $key) {
      $hours[$key] = in_array($weekday, $weekdays, TRUE) ? $ranges : [];
    }
    return $hours;
  }

}
