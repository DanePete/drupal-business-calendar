<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Kernel;

use Drupal\business_calendar\Model\CalendarDate;
use Drupal\business_calendar\Model\Holiday;
use Drupal\business_calendar\Preset\PresetRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests every shipped preset against officially published dates.
 *
 * The expected dates are copied from the official sources named above each
 * list (fetched 2026-11-25); docs/holiday-sources.md has the addresses. They
 * are the days off, that is the observed dates.
 */
#[CoversClass(PresetRepository::class)]
#[Group('business_calendar')]
#[RunTestsInSeparateProcesses]
final class PresetDatesTest extends BusinessCalendarKernelTestBase {

  // OPM, Federal Holidays: the observed dates published for each year.
  private const US_FEDERAL = [
    2021 => [
      '2021-01-01', '2021-01-18', '2021-02-15', '2021-05-31',
      '2021-06-18', '2021-07-05', '2021-09-06', '2021-10-11',
      '2021-11-11', '2021-11-25', '2021-12-24',
    ],
    2022 => [
      '2021-12-31', '2022-01-17', '2022-02-21', '2022-05-30',
      '2022-06-20', '2022-07-04', '2022-09-05', '2022-10-10',
      '2022-11-11', '2022-11-24', '2022-12-26',
    ],
    2023 => [
      '2023-01-02', '2023-01-16', '2023-02-20', '2023-05-29',
      '2023-06-19', '2023-07-04', '2023-09-04', '2023-10-09',
      '2023-11-10', '2023-11-23', '2023-12-25',
    ],
    2024 => [
      '2024-01-01', '2024-01-15', '2024-02-19', '2024-05-27',
      '2024-06-19', '2024-07-04', '2024-09-02', '2024-10-14',
      '2024-11-11', '2024-11-28', '2024-12-25',
    ],
    2025 => [
      '2025-01-01', '2025-01-20', '2025-02-17', '2025-05-26',
      '2025-06-19', '2025-07-04', '2025-09-01', '2025-10-13',
      '2025-11-11', '2025-11-27', '2025-12-25',
    ],
    2026 => [
      '2026-01-01', '2026-01-19', '2026-02-16', '2026-05-25',
      '2026-06-19', '2026-07-03', '2026-09-07', '2026-10-12',
      '2026-11-11', '2026-11-26', '2026-12-25',
    ],
    2027 => [
      '2027-01-01', '2027-01-18', '2027-02-15', '2027-05-31',
      '2027-06-18', '2027-07-05', '2027-09-06', '2027-10-11',
      '2027-11-11', '2027-11-25', '2027-12-24',
    ],
    2028 => [
      '2027-12-31', '2028-01-17', '2028-02-21', '2028-05-29',
      '2028-06-19', '2028-07-04', '2028-09-04', '2028-10-09',
      '2028-11-10', '2028-11-23', '2028-12-25',
    ],
    2029 => [
      '2029-01-01', '2029-01-15', '2029-02-19', '2029-05-28',
      '2029-06-19', '2029-07-04', '2029-09-03', '2029-10-08',
      '2029-11-12', '2029-11-22', '2029-12-25',
    ],
    2030 => [
      '2030-01-01', '2030-01-21', '2030-02-18', '2030-05-27',
      '2030-06-19', '2030-07-04', '2030-09-02', '2030-10-14',
      '2030-11-11', '2030-11-28', '2030-12-25',
    ],
  ];

  // GOV.UK, bank-holidays.json (England and Wales), every year it lists.
  private const UK_ENGLAND_WALES = [
    2019 => [
      '2019-01-01', '2019-04-19', '2019-04-22', '2019-05-06',
      '2019-05-27', '2019-08-26', '2019-12-25', '2019-12-26',
    ],
    2020 => [
      '2020-01-01', '2020-04-10', '2020-04-13', '2020-05-08',
      '2020-05-25', '2020-08-31', '2020-12-25', '2020-12-28',
    ],
    2021 => [
      '2021-01-01', '2021-04-02', '2021-04-05', '2021-05-03',
      '2021-05-31', '2021-08-30', '2021-12-27', '2021-12-28',
    ],
    2022 => [
      '2022-01-03', '2022-04-15', '2022-04-18', '2022-05-02',
      '2022-06-02', '2022-06-03', '2022-08-29', '2022-09-19',
      '2022-12-26', '2022-12-27',
    ],
    2023 => [
      '2023-01-02', '2023-04-07', '2023-04-10', '2023-05-01',
      '2023-05-08', '2023-05-29', '2023-08-28', '2023-12-25',
      '2023-12-26',
    ],
    2024 => [
      '2024-01-01', '2024-03-29', '2024-04-01', '2024-05-06',
      '2024-05-27', '2024-08-26', '2024-12-25', '2024-12-26',
    ],
    2025 => [
      '2025-01-01', '2025-04-18', '2025-04-21', '2025-05-05',
      '2025-05-26', '2025-08-25', '2025-12-25', '2025-12-26',
    ],
    2026 => [
      '2026-01-01', '2026-04-03', '2026-04-06', '2026-05-04',
      '2026-05-25', '2026-08-31', '2026-12-25', '2026-12-28',
    ],
    2027 => [
      '2027-01-01', '2027-03-26', '2027-03-29', '2027-05-03',
      '2027-05-31', '2027-08-30', '2027-12-27', '2027-12-28',
    ],
    2028 => [
      '2028-01-03', '2028-04-14', '2028-04-17', '2028-05-01',
      '2028-05-29', '2028-08-28', '2028-12-25', '2028-12-26',
    ],
    2029 => [
      '2029-01-01', '2029-03-30', '2029-04-02', '2029-05-07',
      '2029-05-28', '2029-08-27', '2029-12-25', '2029-12-26',
    ],
  ];

  // Canada publishes no list of observed dates for federally regulated
  // workplaces: Canada Labour Code s. 193(2) lets the employer choose the
  // working day before or after a weekend holiday. These dates apply the
  // statutes (Holidays Act, Interpretation Act s. 35, Labour Code s. 166)
  // with the next working day, as the federal public service does; the
  // actual 2026 dates match the Canada Revenue Agency's 2026 list.
  private const CA_FEDERAL = [
    2025 => [
      '2025-01-01', '2025-04-18', '2025-05-19', '2025-07-01',
      '2025-09-01', '2025-09-30', '2025-10-13', '2025-11-11',
      '2025-12-25', '2025-12-26',
    ],
    2026 => [
      '2026-01-01', '2026-04-03', '2026-05-18', '2026-07-01',
      '2026-09-07', '2026-09-30', '2026-10-12', '2026-11-11',
      '2026-12-25', '2026-12-28',
    ],
    2027 => [
      '2027-01-01', '2027-03-26', '2027-05-24', '2027-07-01',
      '2027-09-06', '2027-09-30', '2027-10-11', '2027-11-11',
      '2027-12-27', '2027-12-28',
    ],
    2028 => [
      '2028-01-03', '2028-04-14', '2028-05-22', '2028-07-03',
      '2028-09-04', '2028-10-02', '2028-10-09', '2028-11-13',
      '2028-12-25', '2028-12-26',
    ],
  ];

  /**
   * US federal holidays match OPM's schedules, 2021 to 2030.
   */
  public function testUnitedStatesFederal(): void {
    $this->importAndCompare('us_federal', self::US_FEDERAL);
    // The documented cross-year case: New Year's Day 2028 belongs to 2028.
    $new_year = $this->calculator->holidaysForYear('us_federal', 2028)[0];
    $this->assertSame('2028-01-01', $new_year->date->toString());
    $this->assertSame('2027-12-31', $new_year->getObservedDate()->toString());
    $this->assertFalse($this->calculator->isBusinessDay('us_federal', CalendarDate::fromString('2027-12-31')));
    // Juneteenth starts in 2021; MLK Day in 1986.
    $this->assertCount(10, $this->calculator->holidaysForYear('us_federal', 2020));
    $this->assertCount(9, $this->calculator->holidaysForYear('us_federal', 1985));
  }

  /**
   * England and Wales bank holidays match GOV.UK, 2019 to 2029.
   */
  public function testEnglandAndWales(): void {
    $this->importAndCompare('uk_england_wales', self::UK_ENGLAND_WALES);
  }

  /**
   * Canada federal statutory holidays, 2025 to 2028.
   */
  public function testCanadaFederal(): void {
    $this->importAndCompare('ca_federal', self::CA_FEDERAL);
    // CRA's 2026 list gives the actual date of Boxing Day, a Saturday.
    $boxing_day = array_values(array_filter(
      $this->calculator->holidaysForYear('ca_federal', 2026),
      static fn (Holiday $holiday): bool => $holiday->ruleId === 'boxing_day',
    ))[0];
    $this->assertSame('2026-12-26', $boxing_day->date->toString());
    $this->assertSame('2026-12-28', $boxing_day->getObservedDate()->toString());
  }

  /**
   * Imports a preset and compares each year's observed dates.
   *
   * @param string $preset
   *   The preset ID.
   * @param array<int, list<string>> $expected
   *   Observed dates by year.
   */
  private function importAndCompare(string $preset, array $expected): void {
    $calendar = $this->container->get('business_calendar.preset_repository')->createCalendar($preset, $preset);
    $calendar->save();
    foreach ($expected as $year => $dates) {
      $observed = array_map(static fn (Holiday $holiday): string => $holiday->getObservedDate()->toString(), $this->calculator->holidaysForYear($preset, $year));
      sort($observed);
      $this->assertSame($dates, $observed, "$preset $year");
      // Each of those days is closed, and is a weekday.
      foreach ($dates as $date) {
        $day = CalendarDate::fromString($date);
        $this->assertFalse($this->calculator->isBusinessDay($preset, $day), "$preset $date is a day off");
        $this->assertFalse($day->isWeekend(), "$preset $date is a weekday");
      }
    }
  }

}
