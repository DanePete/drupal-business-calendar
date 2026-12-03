<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Unit;

use Drupal\business_calendar\Model\CalendarDate;
use Drupal\business_calendar\Model\Observance;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests how far each weekend policy moves a holiday, for several weekends.
 */
#[CoversClass(Observance::class)]
#[Group('business_calendar')]
final class ObservanceTest extends UnitTestCase {

  /**
   * Provides weekends and the expected shift of each weekday, Monday first.
   *
   * @return array<string, array{string, list<int>, list<int>}>
   *   Policy, weekend, and the shift for ISO weekdays 1 to 7.
   */
  public static function shifts(): array {
    return [
      'nearest, Saturday and Sunday' => ['nearest', [6, 7], [0, 0, 0, 0, 0, -1, 1]],
      'next, Saturday and Sunday' => ['next', [6, 7], [0, 0, 0, 0, 0, 2, 1]],
      'last day forward, Saturday and Sunday' => ['last_day_forward', [6, 7], [0, 0, 0, 0, 0, 0, 1]],
      'nearest, Friday and Saturday' => ['nearest', [5, 6], [0, 0, 0, 0, -1, 1, 0]],
      'next, Friday and Saturday' => ['next', [5, 6], [0, 0, 0, 0, 2, 1, 0]],
      'last day forward, Friday and Saturday' => ['last_day_forward', [5, 6], [0, 0, 0, 0, 0, 1, 0]],
      // A one-day weekend: a tie between the days before and after moves
      // forward.
      'nearest, Sunday only' => ['nearest', [7], [0, 0, 0, 0, 0, 0, 1]],
      'next, Sunday only' => ['next', [7], [0, 0, 0, 0, 0, 0, 1]],
      'last day forward, Sunday only' => ['last_day_forward', [7], [0, 0, 0, 0, 0, 0, 1]],
      'nearest, Friday to Sunday' => ['nearest', [5, 6, 7], [0, 0, 0, 0, -1, 2, 1]],
      'not moved' => ['none', [6, 7], [0, 0, 0, 0, 0, 0, 0]],
    ];
  }

  /**
   * Each weekday moves by the expected number of days.
   *
   * @param string $policy
   *   The policy.
   * @param list<int> $weekend
   *   The weekend.
   * @param list<int> $expected
   *   The expected shifts, Monday first.
   */
  #[DataProvider('shifts')]
  public function testShift(string $policy, array $weekend, array $expected): void {
    $observance = Observance::from($policy);
    $actual = [];
    // 4 January 2027 is a Monday.
    $monday = CalendarDate::fromString('2027-01-04');
    for ($weekday = 1; $weekday <= 7; $weekday++) {
      $actual[] = $observance->shift($weekday, $weekend);
      $this->assertSame($actual[$weekday - 1] <=> 0, $observance->direction($monday->addDays($weekday - 1), $weekend));
    }
    $this->assertSame($expected, $actual);
  }

}
