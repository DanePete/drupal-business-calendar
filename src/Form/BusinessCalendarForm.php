<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Form;

use Drupal\business_calendar\BusinessCalendarCalculatorInterface;
use Drupal\business_calendar\BusinessCalendarInterface;
use Drupal\business_calendar\Entity\BusinessCalendar;
use Drupal\business_calendar\Exception\BusinessCalendarException;
use Drupal\business_calendar\Model\HolidayRule;
use Drupal\business_calendar\Model\Observance;
use Drupal\business_calendar\Model\TimeRange;
use Drupal\business_calendar\RuleDescriber;
use Drupal\business_calendar\TimezoneIdentifiers;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Datetime\DateHelper;
use Drupal\Core\Datetime\TimeZoneFormHelper;
use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;

/**
 * Adds and edits business calendars.
 *
 * The form holds the calendar's own settings. Holiday rules have their own
 * form (HolidayRuleForm), listed here in a table, with the computed holidays
 * of the next twelve months below it.
 */
class BusinessCalendarForm extends EntityForm {

  use HolidayTableTrait;
  use WeekdayOrderTrait;

  /**
   * The calendar being edited.
   *
   * @var \Drupal\business_calendar\BusinessCalendarInterface
   */
  protected $entity;

  /**
   * Constructs the form.
   *
   * Services are protected, not private or readonly, because the form object
   * is serialized into the form cache.
   *
   * @param \Drupal\business_calendar\BusinessCalendarCalculatorInterface $calculator
   *   Computes the preview.
   * @param \Drupal\business_calendar\RuleDescriber $ruleDescriber
   *   Describes each rule in words.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   Formats dates.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The current time, for the preview's cache lifetime.
   */
  public function __construct(
    protected BusinessCalendarCalculatorInterface $calculator,
    protected RuleDescriber $ruleDescriber,
    protected DateFormatterInterface $dateFormatter,
    protected TimeInterface $time,
  ) {}

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The form.
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);
    $calendar = $this->entity;

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Name'),
      '#default_value' => $calendar->label(),
      '#maxlength' => 255,
      '#required' => TRUE,
    ];
    $form['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $calendar->id(),
      '#maxlength' => 64,
      '#machine_name' => [
        'exists' => [BusinessCalendar::class, 'load'],
        'source' => ['label'],
      ],
      '#disabled' => !$calendar->isNew(),
      '#description' => $this->t('Code and other modules refer to the calendar by this name. It cannot be changed later.'),
    ];
    $form['description'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Description'),
      '#default_value' => $calendar->getDescription(),
      '#rows' => 2,
      '#description' => $this->t('Shown to administrators only.'),
    ];
    $timezones = TimeZoneFormHelper::getOptionsListByRegion();
    // Keep an older name the calendar was saved with selectable, so the form
    // can be saved without changing it; the status report suggests the
    // current name.
    if (!$calendar->isNew() && !TimezoneIdentifiers::isCanonical($calendar->getTimezoneId())) {
      $timezones = [$calendar->getTimezoneId() => $calendar->getTimezoneId()] + $timezones;
    }
    $form['timezone'] = [
      '#type' => 'select',
      '#title' => $this->t('Time zone'),
      '#options' => $timezones,
      '#default_value' => $calendar->getTimezoneId(),
      '#required' => TRUE,
      '#description' => $this->t('Opening hours and dates are read in this time zone, with its daylight saving changes.'),
    ];

    $form['#attached']['library'][] = 'business_calendar/admin';
    $form['hours'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Weekly opening hours'),
      '#attributes' => ['class' => ['business-calendar-hours']],
      '#description' => $this->t('Use the 24-hour clock, such as 09:00-17:00. Separate several periods with commas, such as 08:00-12:00, 13:00-17:30. Leave a day empty when closed. To stay open past midnight, end one day at 24:00 and start the next at 00:00.'),
      '#tree' => TRUE,
    ];
    $stored = $calendar->get('hours') ?? [];
    $names = DateHelper::weekDays(TRUE);
    foreach ($this->orderedWeekdays() as $weekday) {
      $key = BusinessCalendarInterface::WEEKDAYS[$weekday];
      $form['hours'][$key] = [
        '#type' => 'textfield',
        '#title' => $names[$weekday % 7],
        '#default_value' => $this->hoursText($stored[$key] ?? []),
        '#size' => 40,
        '#maxlength' => 255,
        '#placeholder' => $this->t('Closed'),
      ];
    }

    $weekend = [];
    foreach ($this->orderedWeekdays() as $weekday) {
      $weekend[$weekday] = $names[$weekday % 7];
    }
    // Checkboxes pass #attributes to each box, not to their group, so a
    // container carries the class that lays the days out in a row. Without
    // #tree the value is still "weekend".
    $form['weekend_days'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['business-calendar-weekend']],
    ];
    $form['weekend_days']['weekend'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Weekend days'),
      '#options' => $weekend,
      '#default_value' => $calendar->get('weekend') ?? [6, 7],
      '#description' => $this->t('Holidays that fall on these days can move to a working day, as each rule sets. Choose Friday and Saturday where that is the weekend. This is separate from the opening hours above.'),
    ];

    // The rules and the preview come after the Save button (weight 100):
    // they are edited on their own pages, and Save keeps only the settings
    // above it.
    if (!$calendar->isNew()) {
      $form['rules'] = $this->rulesTable($calendar) + ['#weight' => 110];
      $form['preview'] = $this->previewTable($calendar) + ['#weight' => 120];
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);
    $calendar = $this->buildEntity($form, $form_state);
    assert($calendar instanceof BusinessCalendarInterface);
    foreach ($calendar->getTypedData()->validate() as $violation) {
      $path = explode('.', $violation->getPropertyPath());
      $element = match ($path[0]) {
        'label', 'id', 'description', 'timezone', 'weekend' => $path[0],
        'hours' => isset($path[1]) ? 'hours][' . $path[1] : 'hours',
        default => '',
      };
      $form_state->setErrorByName($element, $violation->getMessage());
    }
  }

  /**
   * {@inheritdoc}
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The calendar.
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  protected function copyFormValuesToEntity(EntityInterface $entity, array $form, FormStateInterface $form_state): void {
    assert($entity instanceof BusinessCalendarInterface);
    $entity->set('label', trim((string) $form_state->getValue('label')));
    if ($entity->isNew()) {
      $entity->set('id', (string) $form_state->getValue('id'));
    }
    $entity->setDescription(trim((string) $form_state->getValue('description')));
    $entity->setTimezoneId((string) $form_state->getValue('timezone'));
    $weekend = array_map('intval', array_keys(array_filter((array) $form_state->getValue('weekend'))));
    sort($weekend);
    $entity->set('weekend', $weekend);
    $hours = [];
    foreach (BusinessCalendarInterface::WEEKDAYS as $key) {
      $hours[$key] = TimeRange::splitText((string) $form_state->getValue(['hours', $key]));
    }
    $entity->set('hours', $hours);
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return int
   *   SAVED_NEW or SAVED_UPDATED.
   */
  public function save(array $form, FormStateInterface $form_state): int {
    $is_new = $this->entity->isNew();
    $status = $this->entity->save();
    $arguments = ['%label' => (string) $this->entity->label()];
    if ($is_new) {
      $this->messenger()->addStatus($this->t('Created the %label business calendar. Add its holidays below.', $arguments));
      $form_state->setRedirectUrl($this->entity->toUrl('edit-form'));
    }
    else {
      $this->messenger()->addStatus($this->t('Saved the %label business calendar.', $arguments));
      $form_state->setRedirectUrl($this->entity->toUrl('collection'));
    }
    return $status;
  }

  /**
   * Formats stored ranges for the text field, keeping invalid ones visible.
   *
   * @param array<mixed> $ranges
   *   The ranges as stored.
   */
  protected function hoursText(array $ranges): string {
    $parts = [];
    foreach ($ranges as $range) {
      if (is_array($range)) {
        $parts[] = ($range['start'] ?? '') . '-' . ($range['end'] ?? '');
      }
    }
    return implode(', ', $parts);
  }

  /**
   * Builds the table of holiday rules with links to edit them.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  protected function rulesTable(BusinessCalendarInterface $calendar): array {
    $element = [
      '#type' => 'details',
      '#title' => $this->t('Holiday rules'),
      '#open' => TRUE,
    ];
    $element['add'] = [
      '#type' => 'link',
      '#title' => $this->t('Add a holiday rule'),
      '#url' => Url::fromRoute('business_calendar.holiday_add', ['business_calendar' => $calendar->id()]),
      '#attributes' => ['class' => ['button', 'button--small']],
    ];
    $rows = [];
    // Each weekend policy in use, explained once under the table rather than
    // in every row.
    $policies = [];
    foreach ($calendar->get('holidays') ?? [] as $id => $values) {
      $id = (string) $id;
      $label = is_array($values) && is_string($values['label'] ?? NULL) ? $values['label'] : $id;
      try {
        $rule = HolidayRule::fromArray(['id' => $id] + (is_array($values) ? $values : []));
        $date = $this->ruleDescriber->describeDate($rule);
        $observance = $rule->observance->label();
        if ($rule->observance !== Observance::None) {
          $policies[$rule->observance->value] = $rule->observance;
        }
        $years = $this->ruleDescriber->describeYears($rule);
        $effect = $this->ruleDescriber->describeEffect($rule);
      }
      catch (\InvalidArgumentException) {
        $date = $this->t('Invalid settings: edit this rule to fix them.');
        $observance = $years = $effect = '';
      }
      $parameters = ['business_calendar' => $calendar->id(), 'rule_id' => $id];
      // The rule routes take machine names only; a key imported with other
      // characters would make the links fail to build, and the whole page
      // with them.
      $operations = !preg_match('/^[a-z0-9_]+$/', $id) ? [] : [
        'edit' => [
          'title' => $this->t('Edit'),
          'url' => Url::fromRoute('business_calendar.holiday_edit', $parameters),
        ],
        'delete' => [
          'title' => $this->t('Delete'),
          'url' => Url::fromRoute('business_calendar.holiday_delete', $parameters),
        ],
      ];
      if ($operations === []) {
        $date = $this->t('Invalid settings: the machine name %id must be lowercase letters, digits and underscores. Fix it in the configuration.', ['%id' => $id]);
        $observance = $years = $effect = '';
      }
      $rows[] = [
        $label,
        $date,
        $observance,
        $years,
        // "Open 09:00-12:00" must not break inside a time range.
        ['data' => $effect, 'class' => ['business-calendar-nowrap']],
        ['data' => ['#type' => 'operations', '#links' => $operations]],
      ];
    }
    $element['scroll'] = [
      '#type' => 'container',
      // A focusable region, so keyboard users can scroll a table wider than
      // a phone screen.
      '#attributes' => [
        'class' => ['business-calendar-scroll'],
        'role' => 'region',
        'tabindex' => '0',
        'aria-label' => $this->t('Holiday rules'),
      ],
    ];
    $element['scroll']['table'] = [
      '#type' => 'table',
      '#header' => [
        ['data' => $this->t('Holiday'), 'scope' => 'col'],
        ['data' => $this->t('Date'), 'scope' => 'col'],
        ['data' => $this->t('At a weekend'), 'scope' => 'col', 'class' => ['priority-medium']],
        ['data' => $this->t('Years'), 'scope' => 'col', 'class' => ['priority-low']],
        ['data' => $this->t('Effect'), 'scope' => 'col', 'class' => ['priority-low']],
        ['data' => $this->t('Operations'), 'scope' => 'col'],
      ],
      '#rows' => $rows,
      '#empty' => $this->t('This calendar has no holidays yet.'),
    ];
    try {
      $weekend = $calendar->getWeekend();
    }
    catch (BusinessCalendarException) {
      // An invalid weekend from imported configuration: the status report
      // names it, and the weekend field above fixes it.
      $weekend = NULL;
    }
    if ($policies !== [] && $weekend !== NULL) {
      $element['weekend_moves'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['business-calendar-weekend-moves']],
        'intro' => [
          '#markup' => '<p>' . $this->t('At a weekend, on this calendar:') . '</p>',
        ],
        'list' => [
          '#theme' => 'item_list',
          '#items' => array_values(array_map(
            fn (Observance $policy): TranslatableMarkup => $this->ruleDescriber->describeObservance($policy, $weekend),
            $policies,
          )),
        ],
      ];
    }
    return $element;
  }

  /**
   * Builds the table of holidays in the next twelve months.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  protected function previewTable(BusinessCalendarInterface $calendar): array {
    $element = [
      '#type' => 'details',
      '#title' => $this->t('Holidays in the next 12 months'),
      '#open' => TRUE,
    ];
    try {
      $today = $this->calculator->today($calendar);
      $end = $today->addDays(364);
      $element['table'] = $this->holidayTable(
        $this->calculator->holidaysBetween($calendar, $today, $end),
        $this->t('Holidays and closures from @start to @end', [
          '@start' => $this->formatCalendarDate($today),
          '@end' => $this->formatCalendarDate($end),
        ]),
        NULL,
        $calendar,
      );
      // The period starts today, so the table is stale after midnight.
      $midnight = $today->addDays(1)->atMinutes($calendar->getTimezone());
      $cacheability = CacheableMetadata::createFromObject($calendar)->setCacheMaxAge(max(1, $midnight->getTimestamp() - $this->time->getCurrentTime()));
      $cacheability->applyTo($element);
    }
    catch (BusinessCalendarException $e) {
      $element['error'] = [
        '#markup' => $this->t('The holidays cannot be computed: @message', ['@message' => $e->getMessage()]),
      ];
    }
    return $element;
  }

}
