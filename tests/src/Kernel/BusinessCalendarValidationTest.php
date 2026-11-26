<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Kernel;

use Drupal\business_calendar\Entity\BusinessCalendar;
use Drupal\business_calendar\Model\Observance;
use Drupal\business_calendar\Plugin\Validation\Constraint\HolidayRuleConstraintValidator;
use Drupal\business_calendar\Plugin\Validation\Constraint\TimeRangesConstraintValidator;
use Drupal\business_calendar\Plugin\Validation\Constraint\WeekendConstraintValidator;
use Drupal\KernelTests\Core\Config\ConfigEntityValidationTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that business calendars are fully validatable configuration.
 *
 * Extends core's base test, which checks machine names, labels, langcodes,
 * required keys and required values; the tests below add the calendar's own
 * constraints.
 */
#[CoversClass(BusinessCalendar::class)]
#[CoversClass(HolidayRuleConstraintValidator::class)]
#[CoversClass(TimeRangesConstraintValidator::class)]
#[CoversClass(WeekendConstraintValidator::class)]
#[Group('business_calendar')]
#[RunTestsInSeparateProcesses]
final class BusinessCalendarValidationTest extends ConfigEntityValidationTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['business_calendar'];

  /**
   * {@inheritdoc}
   *
   * Core's base class documents this as string[], but its own tests and
   * assertValidationErrors() take a list of messages per property.
   *
   * @phpstan-ignore property.defaultValue
   */
  protected static array $propertiesWithRequiredKeys = [
    'hours' => [
      "'monday' is a required key.",
      "'tuesday' is a required key.",
      "'wednesday' is a required key.",
      "'thursday' is a required key.",
      "'friday' is a required key.",
      "'saturday' is a required key.",
      "'sunday' is a required key.",
    ],
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->entity = BusinessCalendar::create([
      'id' => 'acme_warehouse',
      'label' => 'Acme warehouse',
      'description' => 'Made-up calendar for tests.',
      'timezone' => 'America/Chicago',
      'holidays' => [
        [
          'id' => 'christmas_day',
          'label' => 'Christmas Day',
          'type' => 'fixed',
          'month' => 12,
          'day' => 25,
          'observance' => 'nearest',
        ],
        [
          'id' => 'good_friday',
          'label' => 'Good Friday',
          'type' => 'easter',
          'easter_method' => 'western',
          'offset' => -2,
          'observance' => 'none',
        ],
        [
          'id' => 'stocktake',
          'label' => 'Stocktake',
          'type' => 'date',
          'date' => '2026-12-30',
          'end_date' => '2026-12-31',
          'observance' => 'none',
        ],
        [
          'id' => 'christmas_eve',
          'label' => 'Christmas Eve',
          'type' => 'fixed',
          'month' => 12,
          'day' => 24,
          'observance' => 'none',
          'include_actual_date' => FALSE,
          'first_year' => 2020,
          'skip_years' => [2022],
          'hours' => [['start' => '09:00', 'end' => '12:00']],
        ],
      ],
    ]);
    $this->entity->save();
  }

  /**
   * The time zone must be a named IANA zone PHP knows.
   */
  public function testTimezone(): void {
    $this->entity->set('timezone', 'Europe/London');
    $this->assertValidationErrors([]);
    // An older name that tzdata keeps as a link is still accepted.
    $this->entity->set('timezone', 'Europe/Kiev');
    $this->assertValidationErrors([]);
    $this->entity->set('timezone', 'Mars/Olympus_Mons');
    $this->assertValidationErrors(['timezone' => 'The value you selected is not a valid choice.']);
    $this->entity->set('timezone', '+02:00');
    $this->assertValidationErrors(['timezone' => 'The value you selected is not a valid choice.']);
  }

  /**
   * Weekly opening hours must be valid, ordered ranges.
   *
   * @param list<array<string, string>> $ranges
   *   Monday's hours.
   * @param string|null $error
   *   The expected error, or NULL when valid.
   */
  #[DataProvider('providerHours')]
  public function testHours(array $ranges, ?string $error): void {
    $hours = $this->entity->get('hours');
    $hours['monday'] = $ranges;
    $this->entity->set('hours', $hours);
    $expected = $error === NULL ? [] : ['hours.monday' => $error];
    if (isset($ranges[0]) && !isset($ranges[0]['end'])) {
      // The schema reports the missing key as well.
      $expected['hours.monday.0'] = "'end' is a required key.";
    }
    $this->assertValidationErrors($expected);
  }

  /**
   * Monday's hours and the error they must produce.
   *
   * @return array<string, array{list<array<string, string>>, string|null}>
   *   Test cases.
   */
  public static function providerHours(): array {
    return [
      'closed' => [[], NULL],
      'split shift' => [[['start' => '08:00', 'end' => '12:00'], ['start' => '13:00', 'end' => '17:00']], NULL],
      'until midnight' => [[['start' => '22:00', 'end' => '24:00']], NULL],
      'reversed' => [[['start' => '17:00', 'end' => '09:00']], 'Each time range must end after it starts.'],
      'overlapping' => [
        [['start' => '08:00', 'end' => '12:00'], ['start' => '11:00', 'end' => '17:00']],
        'Time ranges must be listed in order, with a gap between them.',
      ],
      'not a time' => [
        [['start' => '9am', 'end' => '5pm']],
        'Times must use the 24-hour HH:MM format, such as 09:00-17:30; 24:00 may end a range.',
      ],
      'missing end' => [
        [['start' => '09:00']],
        'Times must use the 24-hour HH:MM format, such as 09:00-17:30; 24:00 may end a range.',
      ],
    ];
  }

  /**
   * Holiday rules are checked as a whole, against the setting at fault.
   *
   * @param array<string, mixed> $rule
   *   A rule replacing the first one.
   * @param array<string, string> $errors
   *   Expected errors keyed by property path.
   */
  #[DataProvider('providerRules')]
  public function testRules(array $rule, array $errors): void {
    $holidays = $this->entity->get('holidays');
    $holidays['christmas_day'] = $rule + ['label' => 'Christmas Day', 'observance' => 'none'];
    $this->entity->set('holidays', $holidays);
    $this->assertValidationErrors($errors);
  }

  /**
   * Rules and the errors they must produce.
   *
   * @return array<string, array{array<string, mixed>, array<string, string>}>
   *   Test cases.
   */
  public static function providerRules(): array {
    return [
      'nth weekday' => [['type' => 'nth_weekday', 'month' => 11, 'weekday' => 4, 'nth' => 4], []],
      'relative weekday' => [
        ['type' => 'relative_weekday', 'month' => 5, 'day' => 24, 'weekday' => 1, 'relation' => 'on_or_before'],
        [],
      ],
      '30 February' => [
        ['type' => 'fixed', 'month' => 2, 'day' => 30],
        ['holidays.christmas_day.day' => 'Month 2 has no day 30.'],
      ],
      'unknown type' => [
        ['type' => 'lunar'],
        [
          'holidays.christmas_day.type' => 'The rule type must be one of: fixed, nth_weekday, last_weekday, relative_weekday, easter, date.',
        ],
      ],
      'month out of range' => [
        ['type' => 'fixed', 'month' => 0, 'day' => 1],
        ['holidays.christmas_day.month' => 'The month must be a number from 1 to 12.'],
      ],
      'key the type does not use' => [
        ['type' => 'easter', 'month' => 4],
        [
          'holidays.christmas_day.month' => 'The setting <em class="placeholder">month</em> does not apply to <em class="placeholder">easter</em> rules.',
        ],
      ],
      'unknown observance' => [
        ['type' => 'fixed', 'month' => 1, 'day' => 1, 'observance' => 'sometimes'],
        ['holidays.christmas_day.observance' => 'The observance must be one of: none, nearest, next, last_day_forward.'],
      ],
      'years reversed' => [
        ['type' => 'fixed', 'month' => 1, 'day' => 1, 'first_year' => 2030, 'last_year' => 2020],
        ['holidays.christmas_day.last_year' => 'The last year must not be before the first year.'],
      ],
      'special hours reversed' => [
        ['type' => 'fixed', 'month' => 1, 'day' => 1, 'hours' => [['start' => '12:00', 'end' => '09:00']]],
        ['holidays.christmas_day.hours' => 'Each time range must end after it starts.'],
      ],
      'one-off without a date' => [['type' => 'date'], ['holidays.christmas_day.date' => 'The date is required.']],
    ];
  }

  /**
   * A rule's machine name is its key, and must be a machine name.
   */
  public function testRuleKeys(): void {
    $holidays = $this->entity->get('holidays');
    $holidays['Not-A-Machine-Name'] = $holidays['christmas_day'];
    $this->entity->set('holidays', $holidays);
    $this->assertValidationErrors(['holidays.Not-A-Machine-Name' => 'The machine name must be 1 to 64 lowercase letters, digits and underscores.']);
  }

  /**
   * A rule without a weekend policy is valid and is not moved.
   */
  public function testObservanceIsOptional(): void {
    $holidays = $this->entity->get('holidays');
    unset($holidays['christmas_day']['observance']);
    $this->entity->set('holidays', $holidays);
    $this->assertValidationErrors([]);
    $this->assertInstanceOf(BusinessCalendar::class, $this->entity);
    $this->assertSame(Observance::None, $this->entity->getRule('christmas_day')?->observance);
  }

  /**
   * The weekend is distinct ISO weekdays, at most six.
   *
   * @param list<mixed> $weekend
   *   The weekend days.
   * @param string|null $error
   *   The expected error, or NULL when valid.
   */
  #[DataProvider('providerWeekend')]
  public function testWeekend(array $weekend, ?string $error): void {
    $this->entity->set('weekend', $weekend);
    $this->assertValidationErrors($error === NULL ? [] : ['weekend' => $error]);
  }

  /**
   * Weekends and the error they must produce.
   *
   * @return array<string, array{list<mixed>, string|null}>
   *   Test cases.
   */
  public static function providerWeekend(): array {
    return [
      'Saturday and Sunday' => [[6, 7], NULL],
      'Friday and Saturday' => [[5, 6], NULL],
      'none' => [[], NULL],
      'six days' => [[1, 2, 3, 4, 5, 6], NULL],
      'seven days' => [[1, 2, 3, 4, 5, 6, 7], 'A weekend can have at most six days.'],
      'day 8' => [[6, 8], 'Weekend days must be numbers from 1 (Monday) to 7 (Sunday), each listed once.'],
      'a repeated day' => [[6, 6], 'Weekend days must be numbers from 1 (Monday) to 7 (Sunday), each listed once.'],
    ];
  }

  /**
   * Every shipped preset produces a valid calendar.
   */
  public function testPresetsAreValid(): void {
    $repository = $this->container->get('business_calendar.preset_repository');
    $presets = $repository->getPresets();
    $this->assertSame(['ca_federal', 'uk_england_wales', 'us_federal'], array_keys($presets));
    foreach (array_keys($presets) as $id) {
      $this->entity = $repository->createCalendar($id, 'preset_' . $id);
      $this->assertValidationErrors([]);
    }
  }

}
