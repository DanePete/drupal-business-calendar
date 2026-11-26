<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Drush\Commands;

use Consolidation\OutputFormatters\StructuredData\PropertyList;
use Consolidation\OutputFormatters\StructuredData\RowsOfFields;
use Drupal\business_calendar\BusinessCalendarCalculatorInterface;
use Drupal\business_calendar\BusinessCalendarInterface;
use Drupal\business_calendar\Exception\UnknownCalendarException;
use Drupal\business_calendar\Model\CalendarDate;
use Drupal\business_calendar\Model\Holiday;
use Drupal\business_calendar\Model\HolidayRule;
use Drupal\business_calendar\Model\TimeRange;
use Drupal\business_calendar\Preset\PresetRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;

/**
 * Drush commands to inspect business calendars and import presets.
 */
final class BusinessCalendarCommands extends DrushCommands {

  use AutowireTrait;

  /**
   * Constructs the commands.
   *
   * @param \Drupal\business_calendar\BusinessCalendarCalculatorInterface $calculator
   *   Computes holidays and business days.
   * @param \Drupal\business_calendar\Preset\PresetRepositoryInterface $presetRepository
   *   Finds presets.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Loads calendars.
   */
  public function __construct(
    protected BusinessCalendarCalculatorInterface $calculator,
    protected PresetRepositoryInterface $presetRepository,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct();
  }

  /**
   * Lists a calendar's holidays for a year, with observed dates.
   *
   * @param string $calendar
   *   The calendar's machine name.
   * @param int|string $year
   *   The year.
   * @param array<string, mixed> $options
   *   The command options.
   */
  #[CLI\Command(name: 'business-calendar:holidays', aliases: ['bc-holidays'])]
  #[CLI\Argument(name: 'calendar', description: 'The calendar machine name.')]
  #[CLI\Argument(name: 'year', description: 'The year, such as 2027.')]
  #[CLI\FieldLabels(labels: [
    'observed' => 'Observed',
    'weekday' => 'Day',
    'label' => 'Holiday',
    'date' => 'Actual date',
    'moved' => 'Moved',
    'effect' => 'Effect',
    'rule' => 'Rule',
  ])]
  #[CLI\DefaultTableFields(fields: ['observed', 'weekday', 'label', 'date', 'effect'])]
  #[CLI\Usage(name: 'drush business-calendar:holidays us_federal 2028', description: "Lists 2028's federal holidays; New Year's Day is observed on Friday 31 December 2027.")]
  #[CLI\Usage(name: 'drush bc-holidays uk_england_wales 2027 --format=json', description: 'The same, as JSON.')]
  public function holidays(string $calendar, int|string $year, array $options = ['format' => 'table']): RowsOfFields {
    $entity = $this->loadCalendar($calendar);
    $year = $this->year($year);
    $rows = [];
    foreach ($this->calculator->holidaysForYear($entity, $year) as $holiday) {
      $rows[] = $this->holidayRow($holiday);
    }
    if ($rows === []) {
      $this->logger()?->notice(dt('@calendar has no holidays in @year.', [
        '@calendar' => $entity->label(),
        '@year' => $year,
      ]));
    }
    return new RowsOfFields($rows);
  }

  /**
   * Explains a date (and optionally a time) on a calendar.
   *
   * @param string $calendar
   *   The calendar's machine name.
   * @param string $date
   *   A date (YYYY-MM-DD) or a date and time in the calendar's time zone.
   * @param array<string, mixed> $options
   *   The command options.
   */
  #[CLI\Command(name: 'business-calendar:check', aliases: ['bc-check'])]
  #[CLI\Argument(name: 'calendar', description: 'The calendar machine name.')]
  #[CLI\Argument(name: 'date', description: "A date as YYYY-MM-DD, 'today', 'now', or a date and time as 'YYYY-MM-DD HH:MM', read in the calendar's time zone.")]
  #[CLI\FieldLabels(labels: [
    'calendar' => 'Calendar',
    'date' => 'Date',
    'business_day' => 'Business day',
    'holidays' => 'Holidays',
    'opening_hours' => 'Opening hours',
    'previous_business_day' => 'Previous business day',
    'next_business_day' => 'Next business day',
    'time' => 'Time',
    'open' => 'Open at that time',
    'next_opening' => 'Next opening',
    'next_closing' => 'Next closing',
  ])]
  #[CLI\Usage(name: 'drush business-calendar:check ca_federal 2028-07-03', description: 'Canada Day 2028 falls on a Saturday; shows that Monday 3 July is the day off.')]
  #[CLI\Usage(name: "drush bc-check uk_england_wales '2026-12-24 16:30' --format=json", description: 'Whether the calendar is open at 16:30 on Christmas Eve, and when it next opens.')]
  public function check(string $calendar, string $date, array $options = ['format' => 'table']): PropertyList {
    $entity = $this->loadCalendar($calendar);
    $timezone = $entity->getTimezone();
    $instant = NULL;
    if ($date === 'today') {
      $day = $this->calculator->today($entity);
    }
    elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
      $day = $this->parseDate($date);
    }
    else {
      if ($date === 'now') {
        $instant = (new \DateTimeImmutable())->setTimezone($timezone);
      }
      elseif (preg_match('/^(\d{4}-\d{2}-\d{2}) ([01]\d|2[0-3]):([0-5]\d)$/', $date, $matches)) {
        // Read the wall time as the calculator does, including across DST
        // changes.
        $instant = $this->parseDate($matches[1])->atMinutes($timezone, (int) $matches[2] * 60 + (int) $matches[3]);
      }
      if (!isset($instant)) {
        throw new \InvalidArgumentException(dt('"@date" is not a date (YYYY-MM-DD), a date and time (YYYY-MM-DD HH:MM), today or now.', ['@date' => $date]));
      }
      $day = CalendarDate::fromDateTime($instant, $timezone);
    }

    $names = array_map(static fn (Holiday $holiday): string => $holiday->label . ($holiday->isClosure() ? '' : ' (' . TimeRange::formatList($holiday->hours) . ')'), $this->calculator->holidaysOn($entity, $day));
    $hours = $this->calculator->openingHours($entity, $day);
    $properties = [
      'calendar' => $entity->label() . ' (' . $entity->getTimezoneId() . ')',
      'date' => $day->toString() . ' ' . $day->format('l'),
      'business_day' => $this->calculator->isBusinessDay($entity, $day) ? 'yes' : 'no',
      'holidays' => $names === [] ? '-' : implode('; ', $names),
      'opening_hours' => $hours === [] ? 'closed' : TimeRange::formatList($hours),
      'previous_business_day' => $this->calculator->previousBusinessDay($entity, $day)->toString(),
      'next_business_day' => $this->calculator->nextBusinessDay($entity, $day)->toString(),
    ];
    if ($instant !== NULL) {
      $opening = $this->calculator->nextOpening($entity, $instant);
      $closing = $this->calculator->nextClosing($entity, $instant);
      $properties += [
        'time' => $instant->setTimezone($timezone)->format('Y-m-d H:i T'),
        'open' => $this->calculator->isOpenAt($entity, $instant) ? 'yes' : 'no',
        'next_opening' => $opening?->format('Y-m-d H:i T') ?? '-',
        'next_closing' => $closing?->format('Y-m-d H:i T') ?? '-',
      ];
    }
    return new PropertyList($properties);
  }

  /**
   * Lists the holiday presets that can be imported.
   *
   * @param array<string, mixed> $options
   *   The command options.
   */
  #[CLI\Command(name: 'business-calendar:presets', aliases: ['bc-presets'])]
  #[CLI\FieldLabels(labels: [
    'id' => 'ID',
    'label' => 'Preset',
    'provider' => 'Module',
    'rules' => 'Rules',
  ])]
  #[CLI\Usage(name: 'drush business-calendar:presets', description: 'Lists the presets.')]
  public function presets(array $options = ['format' => 'table']): RowsOfFields {
    $rows = [];
    foreach ($this->presetRepository->getPresets() as $id => $preset) {
      $rows[$id] = [
        'id' => $id,
        'label' => $preset->label,
        'provider' => $preset->provider,
        'rules' => count($preset->values['holidays'] ?? []),
      ];
    }
    return new RowsOfFields($rows);
  }

  /**
   * Creates a calendar from a holiday preset.
   *
   * @param string $preset
   *   The preset ID.
   * @param array<string, mixed> $options
   *   The command options.
   */
  #[CLI\Command(name: 'business-calendar:import-preset', aliases: ['bc-import'])]
  #[CLI\Argument(name: 'preset', description: 'The preset ID; see business-calendar:presets.')]
  #[CLI\Option(name: 'id', description: 'The new calendar machine name; defaults to the preset ID.')]
  #[CLI\Option(name: 'label', description: "The calendar name; defaults to the preset's.")]
  #[CLI\Option(name: 'timezone', description: "An IANA time zone; defaults to the preset's.")]
  #[CLI\Usage(name: 'drush business-calendar:import-preset us_federal --id=warehouse --timezone=America/Chicago', description: 'Creates a "warehouse" calendar with US federal holidays in Central time.')]
  public function importPreset(string $preset, array $options = ['id' => NULL, 'label' => NULL, 'timezone' => NULL]): void {
    $id = is_string($options['id']) && $options['id'] !== '' ? $options['id'] : $preset;
    if ($this->entityTypeManager->getStorage('business_calendar')->load($id) !== NULL) {
      throw new \InvalidArgumentException(dt('A business calendar "@id" already exists; choose another --id.', ['@id' => $id]));
    }
    $overrides = array_filter([
      'label' => $options['label'],
      'timezone' => $options['timezone'],
    ], static fn (mixed $value): bool => is_string($value) && $value !== '');
    $calendar = $this->presetRepository->createCalendar($preset, $id, $overrides);
    $calendar->save();
    // io()->success() works on Drush 13 and 14; Drush 14's logger has no
    // "success" level.
    $this->io()->success(dt('Created business calendar @id (@label) from the @preset preset.', [
      '@id' => $id,
      '@label' => (string) $calendar->label(),
      '@preset' => $preset,
    ]));
  }

  /**
   * Loads a calendar or fails with a helpful message.
   */
  protected function loadCalendar(string $id): BusinessCalendarInterface {
    $calendar = $this->entityTypeManager->getStorage('business_calendar')->load($id);
    if (!$calendar instanceof BusinessCalendarInterface) {
      $known = array_keys($this->entityTypeManager->getStorage('business_calendar')->loadMultiple());
      throw new UnknownCalendarException(dt('There is no business calendar "@id". Calendars: @known.', [
        '@id' => $id,
        '@known' => $known === [] ? dt('none') : implode(', ', $known),
      ]));
    }
    return $calendar;
  }

  /**
   * Validates a year argument.
   */
  protected function year(int|string $year): int {
    if (!preg_match('/^\d{4}$/', (string) $year) || (int) $year < HolidayRule::MIN_YEAR) {
      throw new \InvalidArgumentException(dt('The year must be a four-digit year from @min to @max.', [
        '@min' => HolidayRule::MIN_YEAR,
        '@max' => HolidayRule::MAX_YEAR,
      ]));
    }
    return (int) $year;
  }

  /**
   * Parses a YYYY-MM-DD argument.
   */
  protected function parseDate(string $date): CalendarDate {
    try {
      return CalendarDate::fromString($date);
    }
    catch (\InvalidArgumentException) {
      throw new \InvalidArgumentException(dt('"@date" is not a real date.', ['@date' => $date]));
    }
  }

  /**
   * Builds one output row for a holiday.
   *
   * @return array<string, string>
   *   The row.
   */
  protected function holidayRow(Holiday $holiday): array {
    return [
      'observed' => $holiday->getObservedDate()->toString(),
      'weekday' => $holiday->getObservedDate()->format('D'),
      'label' => $holiday->label,
      'date' => $holiday->date->toString(),
      'moved' => $holiday->isMoved() ? 'yes' : 'no',
      'effect' => $holiday->isClosure() ? 'closed' : 'open ' . TimeRange::formatList($holiday->hours),
      'rule' => $holiday->ruleId,
    ];
  }

}
