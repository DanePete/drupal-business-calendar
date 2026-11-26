<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Unit;

use Drupal\business_calendar\Model\Easter;
use Drupal\business_calendar\Model\EasterMethod;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests Easter Sunday against published tables.
 */
#[CoversClass(Easter::class)]
#[Group('business_calendar')]
final class EasterTest extends UnitTestCase {

  /**
   * Every Western Easter from 1583 to 3000 matches the published table.
   *
   * The table is the Royal Observatory of Belgium's list; see the fixture
   * header for its address.
   */
  public function testWesternAgainstPublishedTable(): void {
    $lines = file(__DIR__ . '/../../fixtures/easter-western-1583-3000.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $this->assertIsArray($lines);
    $checked = 0;
    foreach ($lines as $line) {
      if (str_starts_with($line, '#')) {
        continue;
      }
      $year = (int) substr($line, 0, 4);
      $this->assertSame($line, Easter::sunday($year)->toString(), "Easter $year");
      $checked++;
    }
    $this->assertSame(1418, $checked, 'The table covers every year from 1583 to 3000.');
  }

  /**
   * Western Easter on its extreme and notable dates.
   */
  #[DataProvider('providerWestern')]
  public function testWesternKnownDates(int $year, string $expected): void {
    $this->assertSame($expected, Easter::sunday($year, EasterMethod::Western)->toString());
  }

  /**
   * Years and their Western Easter, across centuries.
   *
   * @return array<string, array{int, string}>
   *   Test cases.
   */
  public static function providerWestern(): array {
    return [
      'first Gregorian Easter' => [1583, '1583-04-10'],
      'earliest possible, 1818' => [1818, '1818-03-22'],
      'latest possible, 1943' => [1943, '1943-04-25'],
      'centennial 2000' => [2000, '2000-04-23'],
      'earliest of the century, 2008' => [2008, '2008-03-23'],
      '2025, shared with Orthodox' => [2025, '2025-04-20'],
      'year 2026' => [2026, '2026-04-05'],
      'year 2027' => [2027, '2027-03-28'],
      'year 2028' => [2028, '2028-04-16'],
      'latest possible, 2038' => [2038, '2038-04-25'],
      'century not a leap year, 2100' => [2100, '2100-03-28'],
      'earliest possible, 2285' => [2285, '2285-03-22'],
      'far future, 4099' => [4099, '4099-04-19'],
    ];
  }

  /**
   * Orthodox Easter, as a Gregorian date, for published years.
   *
   * 2026 to 2029 are from the Listing of Movable Feasts of the American
   * Carpatho-Russian Orthodox Diocese (acrod.org); the others are widely
   * published.
   */
  #[DataProvider('providerOrthodox')]
  public function testOrthodoxKnownDates(int $year, string $expected): void {
    $this->assertSame($expected, Easter::sunday($year, EasterMethod::Orthodox)->toString());
  }

  /**
   * Years and their Orthodox Easter.
   *
   * @return array<string, array{int, string}>
   *   Test cases.
   */
  public static function providerOrthodox(): array {
    return [
      'year 2021' => [2021, '2021-05-02'],
      'year 2024' => [2024, '2024-05-05'],
      'year 2025, shared with Western' => [2025, '2025-04-20'],
      'year 2026' => [2026, '2026-04-12'],
      'year 2027' => [2027, '2027-05-02'],
      'year 2028, shared with Western' => [2028, '2028-04-16'],
      'year 2029' => [2029, '2029-04-08'],
    ];
  }

  /**
   * Both methods agree with PHP's calendar extension for 1583 to 4099.
   *
   * The extension is optional, which is why the module does not use it.
   */
  public function testAgainstCalendarExtension(): void {
    if (!function_exists('easter_days') || !function_exists('juliantojd')) {
      $this->markTestSkipped('The calendar extension is not installed; the published-table tests still ran.');
    }
    for ($year = 1583; $year <= 4099; $year++) {
      $western = gmdate('Y-m-d', (int) gmmktime(0, 0, 0, 3, 21 + easter_days($year, CAL_EASTER_ALWAYS_GREGORIAN), $year));
      $this->assertSame($western, Easter::sunday($year)->toString(), "Western $year");
      [$month, $day, $y] = explode('/', jdtogregorian(juliantojd(3, 21, $year) + easter_days($year, CAL_EASTER_ALWAYS_JULIAN)));
      $this->assertSame(sprintf('%04d-%02d-%02d', $y, $month, $day), Easter::sunday($year, EasterMethod::Orthodox)->toString(), "Orthodox $year");
    }
  }

  /**
   * Years before the Gregorian reform or after 9999 are refused.
   */
  public function testOutOfRange(): void {
    $this->expectException(\OutOfRangeException::class);
    Easter::sunday(1582);
  }

}
