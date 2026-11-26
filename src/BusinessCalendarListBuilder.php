<?php

declare(strict_types=1);

namespace Drupal\business_calendar;

use Drupal\business_calendar\Exception\BusinessCalendarException;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Config\Entity\ConfigEntityListBuilder;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists business calendars with their time zone and next closure.
 */
class BusinessCalendarListBuilder extends ConfigEntityListBuilder {

  use CalendarDateFormatTrait;

  /**
   * The soonest instant a listed "next closure" can change, as a timestamp.
   */
  protected ?int $expires = NULL;

  /**
   * The listed calendars' cache tags.
   *
   * @var list<string>
   */
  protected array $cacheTags = [];

  /**
   * Constructs the list builder.
   *
   * @param \Drupal\Core\Entity\EntityTypeInterface $entity_type
   *   The entity type definition.
   * @param \Drupal\Core\Entity\EntityStorageInterface $storage
   *   The calendar storage.
   * @param \Drupal\business_calendar\BusinessCalendarCalculatorInterface $calculator
   *   Computes the next closure of each calendar.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The current time, for the cache lifetime of the listing.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   Formats dates with translated names.
   */
  public function __construct(
    EntityTypeInterface $entity_type,
    EntityStorageInterface $storage,
    protected BusinessCalendarCalculatorInterface $calculator,
    protected TimeInterface $time,
    protected DateFormatterInterface $dateFormatter,
  ) {
    parent::__construct($entity_type, $storage);
  }

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    return new static(
      $entity_type,
      $container->get('entity_type.manager')->getStorage($entity_type->id()),
      $container->get(BusinessCalendarCalculatorInterface::class),
      $container->get(TimeInterface::class),
      $container->get(DateFormatterInterface::class),
    );
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The header cells.
   */
  public function buildHeader(): array {
    return [
      'label' => $this->t('Name'),
      'timezone' => ['data' => $this->t('Time zone'), 'class' => ['priority-low']],
      'rules' => ['data' => $this->t('Holiday rules'), 'class' => ['priority-low']],
      'next' => $this->t('Next closure'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The row cells.
   */
  public function buildRow(EntityInterface $entity): array {
    assert($entity instanceof BusinessCalendarInterface);
    $row = [
      'label' => $entity->label(),
      'timezone' => $entity->getTimezoneId(),
      'rules' => count($entity->get('holidays') ?? []),
      'next' => $this->nextClosure($entity),
    ];
    return $row + parent::buildRow($entity);
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The render array.
   */
  public function render(): array {
    $build = parent::render();
    $build['table']['#empty'] = $this->t('There are no business calendars yet. Add one, or import a holiday preset.');
    // A focusable region, so keyboard users can scroll the table on a phone.
    $build['scroll'] = [
      '#type' => 'container',
      '#weight' => $build['table']['#weight'] ?? 0,
      '#attributes' => [
        'class' => ['business-calendar-scroll'],
        'role' => 'region',
        'tabindex' => '0',
        'aria-label' => $this->t('Business calendars'),
      ],
      '#attached' => ['library' => ['business_calendar/admin']],
      'table' => $build['table'],
    ];
    unset($build['table']);
    $build['scroll']['table']['#cache']['tags'] = Cache::mergeTags($build['scroll']['table']['#cache']['tags'] ?? [], $this->cacheTags);
    // "Next closure" moves on at midnight in each calendar's time zone.
    if ($this->expires !== NULL) {
      $build['scroll']['table']['#cache']['max-age'] = Cache::mergeMaxAges($build['scroll']['table']['#cache']['max-age'] ?? Cache::PERMANENT, max(1, $this->expires - $this->time->getCurrentTime()));
    }
    return $build;
  }

  /**
   * Describes a calendar's next closure, from today on.
   */
  protected function nextClosure(BusinessCalendarInterface $calendar): TranslatableMarkup {
    // The column is computed from the calendar's results, which event
    // subscribers invalidate through the calendar's own tags.
    $this->cacheTags = Cache::mergeTags($this->cacheTags, $calendar->getCacheTags());
    try {
      $today = $this->calculator->today($calendar);
      $midnight = $today->addDays(1)->atMinutes($calendar->getTimezone())->getTimestamp();
      $this->expires = $this->expires === NULL ? $midnight : min($this->expires, $midnight);
      foreach ($this->calculator->holidaysBetween($calendar, $today, $today->addDays(366)) as $holiday) {
        if ($holiday->isClosure()) {
          foreach ($holiday->getAffectedDates() as $date) {
            if (!$date->isBefore($today)) {
              return $this->t('@date: @name', ['@date' => $this->formatCalendarDate($date), '@name' => $holiday->label]);
            }
          }
        }
      }
      return $this->t('None in the next year');
    }
    catch (BusinessCalendarException) {
      return $this->t('Configuration error; see the status report');
    }
  }

}
