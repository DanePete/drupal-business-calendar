<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Unit;

use Drupal\business_calendar\Engine\HolidayResolver;
use Drupal\business_calendar\Model\Holiday;
use Drupal\business_calendar\Model\HolidayRule;
use Drupal\business_calendar\Model\Observance;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests weekend observance and collisions between substitute days.
 */
#[CoversClass(HolidayResolver::class)]
#[CoversClass(Observance::class)]
#[Group('business_calendar')]
final class HolidayResolverTest extends UnitTestCase {

  /**
   * Each policy moves each weekday as documented.
   *
   * 2026-07-04 is a Saturday, 2027-07-04 a Sunday, 2028-07-04 a Tuesday.
   */
  #[DataProvider('providerPolicies')]
  public function testPolicies(string $observance, int $year, string $expected): void {
    $holidays = $this->resolve([$this->fixed('independence_day', 7, 4, $observance)], $year);
    $this->assertCount(1, $holidays);
    $this->assertSame($expected, $holidays[0]->getObservedDate()->toString());
    $this->assertSame(sprintf('%d-07-04', $year), $holidays[0]->date->toString());
    $this->assertSame($expected !== sprintf('%d-07-04', $year), $holidays[0]->isMoved());
  }

  /**
   * Policies, years and the observed date.
   *
   * @return array<string, array{string, int, string}>
   *   Test cases.
   */
  public static function providerPolicies(): array {
    return [
      'none, Saturday' => ['none', 2026, '2026-07-04'],
      'none, Sunday' => ['none', 2027, '2027-07-04'],
      'nearest, Saturday to Friday' => ['nearest', 2026, '2026-07-03'],
      'nearest, Sunday to Monday' => ['nearest', 2027, '2027-07-05'],
      'nearest, weekday stays' => ['nearest', 2028, '2028-07-04'],
      'next, Saturday to Monday' => ['next', 2026, '2026-07-06'],
      'next, Sunday to Monday' => ['next', 2027, '2027-07-05'],
      'next, weekday stays' => ['next', 2028, '2028-07-04'],
      'last day forward, Saturday stays' => ['last_day_forward', 2026, '2026-07-04'],
      'last day forward, Sunday moves' => ['last_day_forward', 2027, '2027-07-05'],
    ];
  }

  /**
   * A Friday and Saturday weekend moves holidays off those days.
   *
   * 2026-05-01 is a Friday, 2026-05-02 a Saturday, 2026-05-03 a Sunday.
   */
  #[DataProvider('providerFridaySaturdayWeekend')]
  public function testFridaySaturdayWeekend(string $observance, string $date, string $expected): void {
    [, $month, $day] = array_map('intval', explode('-', $date));
    $rule = $this->fixed('holiday', $month, $day, $observance);
    $holidays = (new HolidayResolver([$rule], [5, 6]))->resolve(2026, 2026);
    $this->assertSame($expected, $holidays[0]->getObservedDate()->toString());
  }

  /**
   * Policies, dates and the observed date with a Friday-Saturday weekend.
   *
   * @return array<string, array{string, string, string}>
   *   Test cases.
   */
  public static function providerFridaySaturdayWeekend(): array {
    return [
      'next, Friday to Sunday' => ['next', '2026-05-01', '2026-05-03'],
      'next, Saturday to Sunday' => ['next', '2026-05-02', '2026-05-03'],
      'nearest, Friday to Thursday' => ['nearest', '2026-05-01', '2026-04-30'],
      'nearest, Saturday to Sunday' => ['nearest', '2026-05-02', '2026-05-03'],
      'last day forward, Friday stays' => ['last_day_forward', '2026-05-01', '2026-05-01'],
      'last day forward, Saturday to Sunday' => ['last_day_forward', '2026-05-02', '2026-05-03'],
      'Sunday is a working day' => ['next', '2026-05-03', '2026-05-03'],
    ];
  }

  /**
   * A one-day weekend moves forward on a tie; no weekend moves nothing.
   */
  public function testOtherWeekends(): void {
    $sunday = $this->fixed('holiday', 5, 3, 'nearest');
    $this->assertSame('2026-05-04', (new HolidayResolver([$sunday], [7]))->resolve(2026, 2026)[0]->getObservedDate()->toString());
    $this->assertSame('2026-05-03', (new HolidayResolver([$sunday], []))->resolve(2026, 2026)[0]->getObservedDate()->toString());
    $this->expectException(\InvalidArgumentException::class);
    new HolidayResolver([$sunday], [1, 2, 3, 4, 5, 6, 7]);
  }

  /**
   * A closure range is never moved: it closes exactly its own days.
   */
  public function testRangeIsNotMoved(): void {
    $range = HolidayRule::fromArray([
      'id' => 'shutdown',
      'label' => 'Shutdown',
      'type' => 'date',
      'date' => '2027-12-24',
      'end_date' => '2028-01-02',
    ]);
    $dates = [];
    foreach ([2027, 2028] as $year) {
      foreach ((new HolidayResolver([$range]))->resolve($year, $year) as $holiday) {
        $dates[] = $holiday->getObservedDate()->toString();
      }
    }
    $this->assertSame([
      '2027-12-24', '2027-12-25', '2027-12-26', '2027-12-27', '2027-12-28',
      '2027-12-29', '2027-12-30', '2027-12-31', '2028-01-01', '2028-01-02',
    ], $dates);
  }

  /**
   * New Year's Day on a Saturday is observed on 31 December the year before.
   *
   * 1 January 2028 is a Saturday. OPM's 2028 schedule lists New Year's Day
   * on Friday 31 December 2027.
   */
  public function testNewYearObservedInPreviousYear(): void {
    $rules = [$this->fixed('new_years_day', 1, 1, 'nearest')];
    $holidays2028 = $this->resolve($rules, 2028);
    $this->assertSame('2028-01-01', $holidays2028[0]->date->toString());
    $this->assertSame('2027-12-31', $holidays2028[0]->getObservedDate()->toString());
    // It belongs to 2028, not 2027.
    $holidays2027 = $this->resolve($rules, 2027);
    $this->assertSame(['2027-01-01'], array_map(static fn (Holiday $h): string => $h->date->toString(), $holidays2027));
  }

  /**
   * Collisions across New Year are seen when one year is asked for alone.
   *
   * 1 January 2028 is a Saturday: with a closure on 31 December 2027, New
   * Year's Day moves back past it to Thursday 30. 31 December 2028 is a
   * Sunday: its substitute skips New Year's Day 2029 on the Monday.
   */
  public function testCollisionsAcrossNewYear(): void {
    $rules = [
      $this->fixed('new_years_eve', 12, 31, 'next'),
      $this->fixed('new_years_day', 1, 1, 'nearest'),
    ];
    $this->assertSame('2027-12-30', $this->observed($rules, 2028)['new_years_day']);
    $this->assertSame('2029-01-02', $this->observed($rules, 2028)['new_years_eve']);
  }

  /**
   * Christmas and Boxing Day at a weekend take Monday and Tuesday.
   *
   * GOV.UK: 2021 and 2027 (Christmas on Saturday) give substitute days on
   * the 27th and 28th; 2022 (Christmas on Sunday) keeps Boxing Day on Monday
   * the 26th and moves Christmas to Tuesday the 27th.
   */
  public function testChristmasAndBoxingDayCollide(): void {
    $rules = [
      $this->fixed('christmas_day', 12, 25, 'next'),
      $this->fixed('boxing_day', 12, 26, 'next'),
    ];
    $this->assertSame([
      'christmas_day' => '2021-12-27',
      'boxing_day' => '2021-12-28',
    ], $this->observed($rules, 2021));
    $this->assertSame([
      'boxing_day' => '2022-12-26',
      'christmas_day' => '2022-12-27',
    ], $this->observed($rules, 2022));
    $this->assertSame([
      'christmas_day' => '2026-12-25',
      'boxing_day' => '2026-12-28',
    ], $this->observed($rules, 2026));
    // The rule order does not change the outcome.
    $this->assertSame($this->observed($rules, 2022), $this->observed(array_reverse($rules), 2022));
  }

  /**
   * A substitute moving back skips a day that is already a holiday.
   */
  public function testBackwardCollision(): void {
    $rules = [
      $this->fixed('christmas_eve', 12, 24, 'nearest'),
      $this->fixed('christmas_day', 12, 25, 'nearest'),
    ];
    // 2027: Christmas Eve is a Friday; Christmas Day (Saturday) cannot take
    // the Friday, so it moves on to Thursday.
    $this->assertSame([
      'christmas_day' => '2027-12-23',
      'christmas_eve' => '2027-12-24',
    ], $this->observed($rules, 2027));
  }

  /**
   * A one-off closure on the substitute day pushes it further.
   */
  public function testOneOffClosureBlocksSubstitute(): void {
    $rules = [
      $this->fixed('new_years_day', 1, 1, 'next'),
      HolidayRule::fromArray([
        'id' => 'stocktake',
        'label' => 'Stocktake',
        'type' => 'date',
        'date' => '2028-01-03',
        'end_date' => '2028-01-04',
      ]),
    ];
    $this->assertSame('2028-01-05', $this->observed($rules, 2028)['new_years_day']);
  }

  /**
   * Days with special hours neither block a substitute nor get blocked.
   */
  public function testSpecialHoursDoNotBlock(): void {
    $rules = [
      HolidayRule::fromArray([
        'id' => 'christmas_eve',
        'label' => 'Christmas Eve',
        'type' => 'fixed',
        'month' => 12,
        'day' => 24,
        'hours' => [['start' => '09:00', 'end' => '12:00']],
      ]),
      $this->fixed('christmas_day', 12, 25, 'nearest'),
    ];
    // 2027: Christmas Day moves onto Friday 24, the short day; the closure
    // wins at schedule level.
    $observed = $this->observed($rules, 2027);
    $this->assertSame('2027-12-24', $observed['christmas_day']);
    $this->assertSame('2027-12-24', $observed['christmas_eve']);
  }

  /**
   * Holidays come out ordered by observed date.
   */
  public function testOrdering(): void {
    $rules = [
      $this->fixed('b', 3, 2, 'none'),
      $this->fixed('a', 3, 1, 'none'),
      $this->fixed('c', 3, 1, 'none'),
    ];
    $holidays = $this->resolve($rules, 2026);
    $this->assertSame(['a', 'c', 'b'], array_map(static fn (Holiday $h): string => $h->ruleId, $holidays));
  }

  /**
   * A calendar with no rules has no holidays, in any year.
   */
  public function testNoRules(): void {
    $this->assertSame([], (new HolidayResolver([]))->resolve(1583, 1600));
    $this->assertSame([], (new HolidayResolver([]))->resolve(9990, 9999));
  }

  /**
   * Observance at the end of the supported calendar stays in range.
   */
  public function testEndOfCalendar(): void {
    // 31 December 9999 is a Friday; 1 January 9999 a Friday too.
    $holidays = $this->resolve([$this->fixed('new_years_eve', 12, 31, 'next')], 9999);
    $this->assertSame('9999-12-31', $holidays[0]->getObservedDate()->toString());
    $holidays = $this->resolve([$this->fixed('first', 1, 2, 'nearest')], 9999);
    $this->assertSame('9999-01-01', $holidays[0]->getObservedDate()->toString());
  }

  /**
   * Builds a fixed-date rule.
   */
  private function fixed(string $id, int $month, int $day, string $observance): HolidayRule {
    return HolidayRule::fromArray([
      'id' => $id,
      'label' => $id,
      'type' => 'fixed',
      'month' => $month,
      'day' => $day,
      'observance' => $observance,
    ]);
  }

  /**
   * Resolves rules for one year.
   *
   * @param list<\Drupal\business_calendar\Model\HolidayRule> $rules
   *   The rules.
   * @param int $year
   *   The year.
   *
   * @return list<\Drupal\business_calendar\Model\Holiday>
   *   The holidays.
   */
  private function resolve(array $rules, int $year): array {
    return (new HolidayResolver($rules))->resolve($year, $year);
  }

  /**
   * Returns observed dates keyed by rule, in observed order.
   *
   * @param list<\Drupal\business_calendar\Model\HolidayRule> $rules
   *   The rules.
   * @param int $year
   *   The year.
   *
   * @return array<string, string>
   *   Observed dates.
   */
  private function observed(array $rules, int $year): array {
    $observed = [];
    foreach ($this->resolve($rules, $year) as $holiday) {
      $observed[$holiday->ruleId] = $holiday->getObservedDate()->toString();
    }
    return $observed;
  }

}
