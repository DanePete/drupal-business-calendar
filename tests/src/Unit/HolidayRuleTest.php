<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Unit;

use Drupal\business_calendar\Model\CalendarDate;
use Drupal\business_calendar\Model\HolidayRule;
use Drupal\business_calendar\Model\Observance;
use Drupal\business_calendar\Model\RuleType;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests how each rule type finds its dates, and rule validation.
 */
#[CoversClass(HolidayRule::class)]
#[Group('business_calendar')]
final class HolidayRuleTest extends UnitTestCase {

  /**
   * Chile's move of some holidays towards a Monday (Ley 19.668).
   *
   * Tuesday to Thursday go back to that week's Monday, Friday on to the next
   * Monday; weekends stay.
   */
  private const CHILE = ['weekday_shift' => ['tuesday' => -1, 'wednesday' => -2, 'thursday' => -3, 'friday' => 3]];

  /**
   * Each rule type produces the right date in a given year.
   *
   * @param array<string, mixed> $values
   *   The rule, without id and label.
   * @param int $year
   *   The year to compute.
   * @param list<string> $expected
   *   The dates expected.
   */
  #[DataProvider('providerDates')]
  public function testDatesForYear(array $values, int $year, array $expected): void {
    $rule = HolidayRule::fromArray(['id' => 'test', 'label' => 'Test'] + $values);
    $this->assertSame($expected, array_map('strval', $rule->datesForYear($year)));
  }

  /**
   * Rules, years and the dates they produce.
   *
   * @return array<string, array{array<string, mixed>, int, list<string>}>
   *   Test cases.
   */
  public static function providerDates(): array {
    return [
      'fixed' => [['type' => 'fixed', 'month' => 12, 'day' => 25], 2026, ['2026-12-25']],
      'fixed 29 February in a leap year' => [['type' => 'fixed', 'month' => 2, 'day' => 29], 2028, ['2028-02-29']],
      'fixed 29 February skipped in a common year' => [['type' => 'fixed', 'month' => 2, 'day' => 29], 2027, []],
      'fourth Thursday of November 2026' => [
        ['type' => 'nth_weekday', 'month' => 11, 'weekday' => 4, 'nth' => 4],
        2026,
        ['2026-11-26'],
      ],
      'fourth Thursday of November 2027' => [
        ['type' => 'nth_weekday', 'month' => 11, 'weekday' => 4, 'nth' => 4],
        2027,
        ['2027-11-25'],
      ],
      'first Monday when the 1st is a Monday' => [
        ['type' => 'nth_weekday', 'month' => 6, 'weekday' => 1, 'nth' => 1],
        2026,
        ['2026-06-01'],
      ],
      'third Monday of January' => [
        ['type' => 'nth_weekday', 'month' => 1, 'weekday' => 1, 'nth' => 3],
        2028,
        ['2028-01-17'],
      ],
      'fifth Friday that exists' => [
        ['type' => 'nth_weekday', 'month' => 1, 'weekday' => 5, 'nth' => 5],
        2027,
        ['2027-01-29'],
      ],
      'fifth Friday that does not' => [['type' => 'nth_weekday', 'month' => 2, 'weekday' => 5, 'nth' => 5], 2027, []],
      'last Monday of May 2026' => [['type' => 'last_weekday', 'month' => 5, 'weekday' => 1], 2026, ['2026-05-25']],
      'last Monday of May when the 31st is a Monday' => [
        ['type' => 'last_weekday', 'month' => 5, 'weekday' => 1],
        2027,
        ['2027-05-31'],
      ],
      'last Tuesday of February in a leap year' => [
        ['type' => 'last_weekday', 'month' => 2, 'weekday' => 2],
        2028,
        ['2028-02-29'],
      ],
      'Victoria Day: Monday on or before 24 May' => [
        ['type' => 'relative_weekday', 'month' => 5, 'day' => 24, 'weekday' => 1, 'relation' => 'on_or_before'],
        2026,
        ['2026-05-18'],
      ],
      'on or before, when the date is that weekday' => [
        ['type' => 'relative_weekday', 'month' => 5, 'day' => 24, 'weekday' => 1, 'relation' => 'on_or_before'],
        2027,
        ['2027-05-24'],
      ],
      'Midsummer: Saturday on or after 20 June' => [
        ['type' => 'relative_weekday', 'month' => 6, 'day' => 20, 'weekday' => 6, 'relation' => 'on_or_after'],
        2026,
        ['2026-06-20'],
      ],
      'on or after, crossing into the next month' => [
        ['type' => 'relative_weekday', 'month' => 1, 'day' => 31, 'weekday' => 1, 'relation' => 'on_or_after'],
        2026,
        ['2026-02-02'],
      ],
      'Good Friday' => [['type' => 'easter', 'offset' => -2], 2026, ['2026-04-03']],
      'Easter Monday' => [['type' => 'easter', 'offset' => 1], 2027, ['2027-03-29']],
      'Ascension Day' => [['type' => 'easter', 'offset' => 39], 2026, ['2026-05-14']],
      'Whit Monday' => [['type' => 'easter', 'offset' => 50], 2026, ['2026-05-25']],
      'Orthodox Good Friday' => [
        ['type' => 'easter', 'easter_method' => 'orthodox', 'offset' => -2],
        2027,
        ['2027-04-30'],
      ],
      'day after Thanksgiving' => [
        ['type' => 'nth_weekday', 'month' => 11, 'weekday' => 4, 'nth' => 4, 'offset' => 1],
        2026,
        ['2026-11-27'],
      ],
      'offset into the next year' => [
        ['type' => 'fixed', 'month' => 12, 'day' => 31, 'offset' => 2],
        2026,
        ['2027-01-02'],
      ],
      'NZ: Monday nearest 22 January (Thursday)' => [
        ['type' => 'relative_weekday', 'month' => 1, 'day' => 22, 'weekday' => 1, 'relation' => 'nearest'],
        2026,
        ['2026-01-19'],
      ],
      'NZ: Monday nearest 22 January (Friday)' => [
        ['type' => 'relative_weekday', 'month' => 1, 'day' => 22, 'weekday' => 1, 'relation' => 'nearest'],
        2027,
        ['2027-01-25'],
      ],
      'nearest, when the date is that weekday' => [
        ['type' => 'relative_weekday', 'month' => 1, 'day' => 22, 'weekday' => 1, 'relation' => 'nearest'],
        2029,
        ['2029-01-22'],
      ],
      'Chile: 29 June on a Monday stays' => [
        self::CHILE + ['type' => 'fixed', 'month' => 6, 'day' => 29],
        2026,
        ['2026-06-29'],
      ],
      'Chile: 29 June on a Tuesday to Monday 28' => [
        self::CHILE + ['type' => 'fixed', 'month' => 6, 'day' => 29],
        2027,
        ['2027-06-28'],
      ],
      'Chile: 29 June on a Thursday to Monday 26' => [
        self::CHILE + ['type' => 'fixed', 'month' => 6, 'day' => 29],
        2028,
        ['2028-06-26'],
      ],
      'Chile: 29 June on a Friday to Monday 2 July' => [
        self::CHILE + ['type' => 'fixed', 'month' => 6, 'day' => 29],
        2029,
        ['2029-07-02'],
      ],
      'Chile: 29 June on a Sunday stays' => [
        self::CHILE + ['type' => 'fixed', 'month' => 6, 'day' => 29],
        2031,
        ['2031-06-29'],
      ],
      // The offset comes first: 28 June 2027 is a Monday, plus one day is a
      // Tuesday, which Chile moves back to the Monday.
      'Chile: offset, then the move by weekday' => [
        self::CHILE + ['type' => 'fixed', 'month' => 6, 'day' => 28, 'offset' => 1],
        2027,
        ['2027-06-28'],
      ],
      'one-off day' => [['type' => 'date', 'date' => '2026-08-14'], 2026, ['2026-08-14']],
      'one-off day in another year' => [['type' => 'date', 'date' => '2026-08-14'], 2027, []],
      'range across New Year, first year' => [
        ['type' => 'date', 'date' => '2026-12-30', 'end_date' => '2027-01-02'],
        2026,
        ['2026-12-30', '2026-12-31'],
      ],
      'range across New Year, second year' => [
        ['type' => 'date', 'date' => '2026-12-30', 'end_date' => '2027-01-02'],
        2027,
        ['2027-01-01', '2027-01-02'],
      ],
      'before the first year' => [['type' => 'fixed', 'month' => 6, 'day' => 19, 'first_year' => 2021], 2020, []],
      'on the first year' => [
        ['type' => 'fixed', 'month' => 6, 'day' => 19, 'first_year' => 2021],
        2021,
        ['2021-06-19'],
      ],
      'after the last year' => [['type' => 'fixed', 'month' => 6, 'day' => 1, 'last_year' => 2025], 2026, []],
      'on the last year' => [
        ['type' => 'fixed', 'month' => 6, 'day' => 1, 'last_year' => 2025],
        2025,
        ['2025-06-01'],
      ],
      'a skipped year' => [
        ['type' => 'nth_weekday', 'month' => 5, 'weekday' => 1, 'nth' => 1, 'skip_years' => [2020]],
        2020,
        [],
      ],
      'the year after a skipped year' => [
        ['type' => 'nth_weekday', 'month' => 5, 'weekday' => 1, 'nth' => 1, 'skip_years' => [2020]],
        2021,
        ['2021-05-03'],
      ],
    ];
  }

  /**
   * Invalid rules are reported against the setting at fault.
   *
   * @param array<string, mixed> $values
   *   The rule, without id and label unless the case is about them.
   * @param string $path
   *   The configuration key expected to be reported.
   */
  #[DataProvider('providerInvalid')]
  public function testValidation(array $values, string $path): void {
    $problems = HolidayRule::validate($values + ['id' => 'test', 'label' => 'Test']);
    $this->assertContains($path, array_column($problems, 'path'), print_r($problems, TRUE));
    $this->expectException(\InvalidArgumentException::class);
    HolidayRule::fromArray($values + ['id' => 'test', 'label' => 'Test']);
  }

  /**
   * Invalid rules and the key each one must be reported on.
   *
   * @return array<string, array{array<string, mixed>, string}>
   *   Test cases.
   */
  public static function providerInvalid(): array {
    return [
      'unknown type' => [['type' => 'lunar'], 'type'],
      'missing type' => [[], 'type'],
      'bad machine name' => [['id' => 'Has Spaces', 'type' => 'fixed', 'month' => 1, 'day' => 1], 'id'],
      'empty label' => [['label' => '  ', 'type' => 'fixed', 'month' => 1, 'day' => 1], 'label'],
      'label with a line break' => [['label' => "Two\nlines", 'type' => 'fixed', 'month' => 1, 'day' => 1], 'label'],
      'month 13' => [['type' => 'fixed', 'month' => 13, 'day' => 1], 'month'],
      'month as text' => [['type' => 'fixed', 'month' => '12', 'day' => 1], 'month'],
      'missing day' => [['type' => 'fixed', 'month' => 1], 'day'],
      '30 February' => [['type' => 'fixed', 'month' => 2, 'day' => 30], 'day'],
      '31 April' => [['type' => 'fixed', 'month' => 4, 'day' => 31], 'day'],
      '29 February anchor for a relative weekday' => [
        ['type' => 'relative_weekday', 'month' => 2, 'day' => 29, 'weekday' => 1, 'relation' => 'on_or_after'],
        'day',
      ],
      'weekday 0' => [['type' => 'last_weekday', 'month' => 5, 'weekday' => 0], 'weekday'],
      'sixth occurrence' => [['type' => 'nth_weekday', 'month' => 5, 'weekday' => 1, 'nth' => 6], 'nth'],
      'missing relation' => [['type' => 'relative_weekday', 'month' => 5, 'day' => 24, 'weekday' => 1], 'relation'],
      'bad Easter method' => [['type' => 'easter', 'easter_method' => 'coptic'], 'easter_method'],
      'offset too large' => [['type' => 'easter', 'offset' => 366], 'offset'],
      'missing date' => [['type' => 'date'], 'date'],
      'malformed date' => [['type' => 'date', 'date' => '14/08/2026'], 'date'],
      'date before 1583' => [['type' => 'date', 'date' => '1500-01-01'], 'date'],
      'end before start' => [['type' => 'date', 'date' => '2026-08-14', 'end_date' => '2026-08-13'], 'end_date'],
      'range over 366 days' => [['type' => 'date', 'date' => '2026-01-01', 'end_date' => '2027-01-02'], 'end_date'],
      'last year before first' => [
        ['type' => 'fixed', 'month' => 1, 'day' => 1, 'first_year' => 2030, 'last_year' => 2029],
        'last_year',
      ],
      'first year too early' => [['type' => 'fixed', 'month' => 1, 'day' => 1, 'first_year' => 1500], 'first_year'],
      'skipped year not a number' => [
        ['type' => 'fixed', 'month' => 1, 'day' => 1, 'skip_years' => ['2020']],
        'skip_years.0',
      ],
      'skip years not a list' => [['type' => 'fixed', 'month' => 1, 'day' => 1, 'skip_years' => '2020'], 'skip_years'],
      'unknown observance' => [['type' => 'fixed', 'month' => 1, 'day' => 1, 'observance' => 'previous'], 'observance'],
      'include actual date not a boolean' => [
        ['type' => 'fixed', 'month' => 1, 'day' => 1, 'include_actual_date' => 'yes'],
        'include_actual_date',
      ],
      'a range moved at weekends' => [
        ['type' => 'date', 'date' => '2027-12-24', 'end_date' => '2028-01-02', 'observance' => 'next'],
        'observance',
      ],
      'weekday shift on a one-off' => [
        ['type' => 'date', 'date' => '2026-01-01', 'weekday_shift' => ['monday' => 1]],
        'weekday_shift',
      ],
      'weekday shift beyond a week' => [
        ['type' => 'fixed', 'month' => 1, 'day' => 1, 'weekday_shift' => ['friday' => 7]],
        'weekday_shift.friday',
      ],
      'weekday shift on a non-day' => [
        ['type' => 'fixed', 'month' => 1, 'day' => 1, 'weekday_shift' => ['someday' => 1]],
        'weekday_shift',
      ],
      'unknown relation' => [
        ['type' => 'relative_weekday', 'month' => 5, 'day' => 24, 'weekday' => 1, 'relation' => 'closest'],
        'relation',
      ],
      'reversed special hours' => [
        ['type' => 'fixed', 'month' => 12, 'day' => 24, 'hours' => [['start' => '12:00', 'end' => '09:00']]],
        'hours',
      ],
      'overlapping special hours' => [
        [
          'type' => 'fixed',
          'month' => 12,
          'day' => 24,
          'hours' => [['start' => '09:00', 'end' => '12:00'], ['start' => '11:00', 'end' => '13:00']],
        ],
        'hours',
      ],
      'a key the type does not use' => [
        ['type' => 'nth_weekday', 'month' => 5, 'weekday' => 1, 'nth' => 1, 'day' => 3],
        'day',
      ],
      'a recurring key on a one-off' => [['type' => 'date', 'date' => '2026-01-01', 'first_year' => 2026], 'first_year'],
      'an unknown key' => [['type' => 'fixed', 'month' => 1, 'day' => 1, 'color' => 'red'], 'color'],
    ];
  }

  /**
   * The stored form keeps only what the rule uses, and round-trips.
   */
  public function testToArrayNormalizes(): void {
    $rule = HolidayRule::fromArray([
      'id' => 'christmas_eve',
      'label' => 'Christmas Eve',
      'type' => 'fixed',
      'month' => 12,
      'day' => 24,
      'offset' => 0,
      'observance' => 'none',
      'include_actual_date' => TRUE,
      'skip_years' => [],
      'hours' => [['start' => '09:00', 'end' => '12:00']],
    ]);
    $expected = [
      'id' => 'christmas_eve',
      'label' => 'Christmas Eve',
      'type' => 'fixed',
      'month' => 12,
      'day' => 24,
      'observance' => 'none',
      'hours' => [['start' => '09:00', 'end' => '12:00']],
    ];
    $this->assertSame($expected, $rule->toArray());
    $this->assertSame($expected, HolidayRule::fromArray($rule->toArray())->toArray());
    $this->assertFalse($rule->isClosure());
    $this->assertSame(RuleType::Fixed, $rule->type);
    $this->assertSame(Observance::None, $rule->observance);

    $easter = HolidayRule::fromArray([
      'id' => 'good_friday',
      'label' => 'Good Friday',
      'type' => 'easter',
      'offset' => -2,
      'include_actual_date' => FALSE,
      'observance' => 'next',
    ]);
    $this->assertSame([
      'id' => 'good_friday',
      'label' => 'Good Friday',
      'type' => 'easter',
      'easter_method' => 'western',
      'offset' => -2,
      'observance' => 'next',
      'include_actual_date' => FALSE,
    ], $easter->toArray());
  }

  /**
   * Years outside the supported range never apply.
   */
  public function testAppliesInYear(): void {
    $rule = HolidayRule::fromArray(['id' => 'x', 'label' => 'X', 'type' => 'fixed', 'month' => 1, 'day' => 1]);
    $this->assertFalse($rule->appliesInYear(1582));
    $this->assertTrue($rule->appliesInYear(1583));
    $this->assertTrue($rule->appliesInYear(9999));
    $this->assertFalse($rule->appliesInYear(10000));
    // 31 December 9999 plus one day would leave the supported calendar.
    $late = HolidayRule::fromArray([
      'id' => 'x',
      'label' => 'X',
      'type' => 'fixed',
      'month' => 12,
      'day' => 31,
      'offset' => 1,
    ]);
    $this->assertSame([], $late->datesForYear(9999));
    $this->assertEquals([CalendarDate::fromString('2027-01-01')], $late->datesForYear(2026));
  }

}
