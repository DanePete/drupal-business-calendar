<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Entity;

use Drupal\business_calendar\BusinessCalendarInterface;
use Drupal\business_calendar\BusinessCalendarListBuilder;
use Drupal\business_calendar\Exception\InvalidCalendarException;
use Drupal\business_calendar\Form\BusinessCalendarForm;
use Drupal\business_calendar\Model\HolidayRule;
use Drupal\business_calendar\Model\TimeRange;
use Drupal\business_calendar\TimezoneIdentifiers;
use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\Entity\EntityDeleteForm;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines the business calendar configuration entity.
 */
#[ConfigEntityType(
  id: 'business_calendar',
  label: new TranslatableMarkup('Business calendar'),
  label_collection: new TranslatableMarkup('Business calendars'),
  label_singular: new TranslatableMarkup('business calendar'),
  label_plural: new TranslatableMarkup('business calendars'),
  config_prefix: 'business_calendar',
  entity_keys: [
    'id' => 'id',
    'label' => 'label',
  ],
  handlers: [
    'list_builder' => BusinessCalendarListBuilder::class,
    'form' => [
      'add' => BusinessCalendarForm::class,
      'edit' => BusinessCalendarForm::class,
      'delete' => EntityDeleteForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
  ],
  links: [
    'collection' => '/admin/config/regional/business-calendar',
    'add-form' => '/admin/config/regional/business-calendar/add',
    'edit-form' => '/admin/config/regional/business-calendar/manage/{business_calendar}',
    'delete-form' => '/admin/config/regional/business-calendar/manage/{business_calendar}/delete',
  ],
  admin_permission: 'administer business calendars',
  label_count: [
    'singular' => '@count business calendar',
    'plural' => '@count business calendars',
  ],
  config_export: [
    'id',
    'label',
    'description',
    'timezone',
    'weekend',
    'hours',
    'holidays',
  ],
)]
class BusinessCalendar extends ConfigEntityBase implements BusinessCalendarInterface {

  /**
   * The machine name.
   */
  protected ?string $id = NULL;

  /**
   * The human-readable name.
   */
  protected ?string $label = NULL;

  /**
   * The administrative description.
   *
   * Properties are nullable so that a hand-edited configuration file with an
   * empty value still loads; the getters supply the defaults.
   */
  protected ?string $description = '';

  /**
   * The IANA time zone identifier.
   */
  protected ?string $timezone = 'UTC';

  /**
   * The ISO weekdays that weekend observance moves holidays away from.
   *
   * @var list<int>|null
   */
  protected ?array $weekend = [6, 7];

  /**
   * Weekly opening hours keyed by lowercase English day name.
   *
   * @var array<string, list<array{start: string, end: string}>>|null
   */
  protected ?array $hours = [];

  /**
   * Holiday rules, in order, keyed by machine name.
   *
   * Keyed rather than listed so that a translation of a rule's name stays
   * attached to that rule when another rule is removed: configuration
   * translations are stored by key.
   *
   * @var array<string, array<string, mixed>>|null
   */
  protected ?array $holidays = [];

  /**
   * The computation hash, kept until a setting changes.
   *
   * Every calculator call asks for it, and hashing hundreds of rules each
   * time would dominate a warm lookup. Not exported.
   */
  protected ?string $computationHash = NULL;

  /**
   * The validated time zone, kept until the identifier changes.
   */
  protected ?\DateTimeZone $timezoneObject = NULL;

  /**
   * {@inheritdoc}
   *
   * New calendars default to the site's time zone, a Saturday and Sunday
   * weekend and 09:00-17:00 on weekdays, so a calendar made in code has
   * business days from the start. Holidays may be given as a list of rules
   * with an "id" each; they are stored keyed by it.
   */
  public static function preCreate(EntityStorageInterface $storage, array &$values): void {
    parent::preCreate($storage, $values);
    if (!isset($values['timezone'])) {
      $site_timezone = \Drupal::config('system.date')->get('timezone.default');
      $values['timezone'] = is_string($site_timezone) && $site_timezone !== '' ? $site_timezone : 'UTC';
    }
    if (!isset($values['hours'])) {
      $values['hours'] = [];
      foreach (self::WEEKDAYS as $weekday => $key) {
        $values['hours'][$key] = $weekday <= 5 ? [['start' => '09:00', 'end' => '17:00']] : [];
      }
    }
    if (isset($values['holidays']) && is_array($values['holidays'])) {
      $values['holidays'] = self::keyRules($values['holidays']);
    }
  }

  /**
   * {@inheritdoc}
   *
   * Clears the memoized hash and time zone, and keys a list of holiday rules
   * by their "id".
   */
  public function set($property_name, $value): static {
    $this->computationHash = NULL;
    $this->timezoneObject = NULL;
    if ($property_name === 'holidays' && is_array($value)) {
      $value = self::keyRules($value);
    }
    parent::set($property_name, $value);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return $this->description ?? '';
  }

  /**
   * {@inheritdoc}
   */
  public function setDescription(string $description): static {
    $this->description = $description;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getTimezoneId(): string {
    return $this->timezone ?? 'UTC';
  }

  /**
   * {@inheritdoc}
   */
  public function getTimezone(): \DateTimeZone {
    if ($this->timezoneObject !== NULL) {
      return $this->timezoneObject;
    }
    $timezone = $this->getTimezoneId();
    if (!TimezoneIdentifiers::isValid($timezone)) {
      throw new InvalidCalendarException(sprintf('Business calendar "%s" has an unknown time zone "%s".', $this->id(), $timezone));
    }
    return $this->timezoneObject = new \DateTimeZone($timezone);
  }

  /**
   * {@inheritdoc}
   */
  public function setTimezoneId(string $timezone): static {
    $this->computationHash = NULL;
    $this->timezoneObject = NULL;
    $this->timezone = $timezone;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getWeekend(): array {
    $weekend = [];
    foreach ($this->weekend ?? [6, 7] as $weekday) {
      if (!is_int($weekday) || $weekday < 1 || $weekday > 7) {
        throw new InvalidCalendarException(sprintf('Business calendar "%s" has an invalid weekend day.', $this->id()));
      }
      $weekend[$weekday] = $weekday;
    }
    if (count($weekend) > 6) {
      throw new InvalidCalendarException(sprintf('Business calendar "%s" has a weekend of seven days.', $this->id()));
    }
    sort($weekend);
    return $weekend;
  }

  /**
   * {@inheritdoc}
   */
  public function setWeekend(array $weekdays): static {
    $weekend = array_values(array_unique($weekdays));
    sort($weekend);
    foreach ($weekend as $weekday) {
      if (!is_int($weekday) || $weekday < 1 || $weekday > 7) {
        throw new \InvalidArgumentException('Weekend days must be ISO weekdays, 1 to 7.');
      }
    }
    if (count($weekend) > 6) {
      throw new \InvalidArgumentException('A weekend can have at most six days.');
    }
    $this->computationHash = NULL;
    $this->weekend = $weekend;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getWeeklyHours(): array {
    $weekly = [];
    foreach (self::WEEKDAYS as $weekday => $key) {
      $ranges = $this->hours[$key] ?? [];
      $problems = HolidayRule::hoursProblems($ranges);
      if ($problems !== []) {
        throw new InvalidCalendarException(sprintf('Business calendar "%s" has invalid opening hours for %s.', $this->id(), $key));
      }
      $weekly[$weekday] = array_map(static fn (array $range): TimeRange => TimeRange::fromArray($range), $ranges);
    }
    return $weekly;
  }

  /**
   * {@inheritdoc}
   */
  public function setHours(int $weekday, array $hours): static {
    if (!isset(self::WEEKDAYS[$weekday])) {
      throw new \InvalidArgumentException(sprintf('%d is not an ISO weekday (1 to 7).', $weekday));
    }
    foreach ($hours as $range) {
      if (!$range instanceof TimeRange) {
        throw new \InvalidArgumentException('Opening hours must be TimeRange objects.');
      }
    }
    $hours = array_values($hours);
    TimeRange::assertOrdered($hours);
    $this->computationHash = NULL;
    $this->hours[self::WEEKDAYS[$weekday]] = array_map(static fn (TimeRange $range): array => $range->toArray(), $hours);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getRules(): array {
    $rules = [];
    foreach ($this->holidays ?? [] as $id => $values) {
      $rules[] = $this->parseRule((string) $id, $values);
    }
    return $rules;
  }

  /**
   * {@inheritdoc}
   */
  public function getRule(string $id): ?HolidayRule {
    return isset($this->holidays[$id]) ? $this->parseRule($id, $this->holidays[$id]) : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function hasRule(string $id): bool {
    return isset($this->holidays[$id]);
  }

  /**
   * {@inheritdoc}
   */
  public function setRule(HolidayRule $rule): static {
    $values = $rule->toArray();
    unset($values['id']);
    $this->computationHash = NULL;
    // Assigning an existing key keeps its position; a new key goes last.
    $this->holidays ??= [];
    $this->holidays[$rule->id] = $values;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function removeRule(string $id): static {
    $this->computationHash = NULL;
    unset($this->holidays[$id]);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getComputationHash(): string {
    $settings = [$this->id, $this->timezone, $this->weekend, $this->hours, $this->holidays];
    return $this->computationHash ??= hash('xxh128', serialize($settings));
  }

  /**
   * Parses one stored rule.
   *
   * @throws \Drupal\business_calendar\Exception\InvalidCalendarException
   *   When the stored rule is invalid.
   */
  protected function parseRule(string $id, mixed $values): HolidayRule {
    try {
      return HolidayRule::fromArray(['id' => $id] + (is_array($values) ? $values : []));
    }
    catch (\InvalidArgumentException $e) {
      throw new InvalidCalendarException(sprintf('Business calendar "%s": %s', $this->id(), $e->getMessage()), 0, $e);
    }
  }

  /**
   * Keys a list of rules by their "id"; keyed rules are returned unchanged.
   *
   * @param array<mixed> $rules
   *   Rules as a list with "id" in each, or keyed by machine name.
   *
   * @return array<mixed>
   *   Rules keyed by machine name, without "id".
   */
  protected static function keyRules(array $rules): array {
    if ($rules === [] || !array_is_list($rules)) {
      return $rules;
    }
    $keyed = [];
    foreach ($rules as $rule) {
      if (!is_array($rule) || !is_string($rule['id'] ?? NULL)) {
        // Not a list of rules; leave it for validation to report.
        return $rules;
      }
      $id = $rule['id'];
      unset($rule['id']);
      $keyed[$id] = $rule;
    }
    return $keyed;
  }

}
