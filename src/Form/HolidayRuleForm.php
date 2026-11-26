<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Form;

use Drupal\business_calendar\BusinessCalendarCalculatorInterface;
use Drupal\business_calendar\BusinessCalendarInterface;
use Drupal\business_calendar\Exception\BusinessCalendarException;
use Drupal\business_calendar\Model\EasterMethod;
use Drupal\business_calendar\Model\HolidayRule;
use Drupal\business_calendar\Model\Observance;
use Drupal\business_calendar\Model\RuleType;
use Drupal\business_calendar\Model\TimeRange;
use Drupal\business_calendar\Model\WeekdayRelation;
use Drupal\business_calendar\RuleDescriber;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\AnnounceCommand;
use Drupal\Core\Ajax\ReplaceCommand;
use Drupal\Core\Config\Entity\ConfigEntityStorageInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Datetime\DateHelper;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Adds or edits one holiday rule of a business calendar.
 *
 * Changing any setting refreshes a preview of the rule's next occurrences
 * and of the whole calendar's next twelve months, so collisions with other
 * holidays show before saving. Without JavaScript, the "Update preview"
 * button does the same with a page reload.
 */
class HolidayRuleForm extends FormBase {

  use HolidayTableTrait;
  use WeekdayOrderTrait;

  /**
   * The HTML ID of the preview wrapper.
   */
  protected const PREVIEW_ID = 'business-calendar-rule-preview';

  /**
   * The calendar the rule belongs to.
   */
  protected ?BusinessCalendarInterface $calendar = NULL;

  /**
   * The machine name of the rule being edited; NULL when adding.
   */
  protected ?string $ruleId = NULL;

  /**
   * Constructs the form.
   *
   * Services are protected, not private or readonly, because the form object
   * is serialized into the form cache for AJAX rebuilds.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Loads the calendar afresh before saving.
   * @param \Drupal\business_calendar\BusinessCalendarCalculatorInterface $calculator
   *   Computes the preview.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   Formats dates.
   * @param \Drupal\business_calendar\RuleDescriber $ruleDescriber
   *   Describes the weekend policies for the calendar's weekend.
   */
  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected BusinessCalendarCalculatorInterface $calculator,
    protected DateFormatterInterface $dateFormatter,
    protected RuleDescriber $ruleDescriber,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'business_calendar_holiday_rule_form';
  }

  /**
   * Builds the form.
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param \Drupal\business_calendar\BusinessCalendarInterface|null $business_calendar
   *   The calendar, from the route.
   * @param string|null $rule_id
   *   The rule's machine name when editing, from the route.
   *
   * @return array<string, mixed>
   *   The form.
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?BusinessCalendarInterface $business_calendar = NULL, ?string $rule_id = NULL): array {
    if ($business_calendar === NULL) {
      throw new NotFoundHttpException();
    }
    $this->calendar = $business_calendar;
    $this->ruleId = $rule_id;
    $stored = [];
    if ($rule_id !== NULL) {
      $stored = $this->storedRule($business_calendar, $rule_id);
      if ($stored === NULL) {
        throw new NotFoundHttpException();
      }
    }
    $defaults = $stored + ['type' => RuleType::Fixed->value, 'observance' => Observance::None->value];
    $form['#title'] = $rule_id === NULL
      ? $this->t('Add a holiday rule to %calendar', ['%calendar' => (string) $business_calendar->label()])
      : $this->t('Edit %rule in %calendar', [
        '%rule' => is_string($stored['label'] ?? NULL) ? $stored['label'] : $rule_id,
        '%calendar' => (string) $business_calendar->label(),
      ]);

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Name'),
      '#default_value' => $defaults['label'] ?? '',
      '#maxlength' => 255,
      '#required' => TRUE,
      '#description' => $this->t('As people should see it, such as "Boxing Day" or "Closed for stocktaking".'),
    ];
    $form['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $rule_id,
      '#maxlength' => 64,
      '#machine_name' => [
        'exists' => [$this, 'ruleExists'],
        'source' => ['label'],
      ],
      '#disabled' => $rule_id !== NULL,
    ];

    $form['#attached']['library'][] = 'business_calendar/admin';
    $form['when'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Date'),
    ];
    $types = [];
    foreach (RuleType::cases() as $type) {
      $types[$type->value] = $type->label();
    }
    $form['when']['phrase'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['business-calendar-when']],
      '#weight' => 1,
    ];
    $form['when']['type'] = [
      '#type' => 'select',
      '#title' => $this->t('Rule'),
      '#options' => $types,
      '#default_value' => $defaults['type'],
      '#parents' => ['type'],
    ];
    $form['when']['phrase']['nth'] = [
      '#type' => 'select',
      '#title' => $this->t('Occurrence'),
      '#options' => [
        1 => $this->t('First'),
        2 => $this->t('Second'),
        3 => $this->t('Third'),
        4 => $this->t('Fourth'),
        5 => $this->t('Fifth (skipped in months without one)'),
      ],
      '#default_value' => $defaults['nth'] ?? 1,
      '#parents' => ['nth'],
      '#states' => $this->visibleFor(['nth_weekday']),
    ];
    $form['when']['phrase']['weekday'] = [
      '#type' => 'select',
      '#title' => $this->t('Weekday'),
      '#options' => $this->weekdayOptions(),
      '#default_value' => $defaults['weekday'] ?? 1,
      '#parents' => ['weekday'],
      '#states' => $this->visibleFor(['nth_weekday', 'last_weekday', 'relative_weekday']),
    ];
    $form['when']['phrase']['relation'] = [
      '#type' => 'select',
      '#title' => $this->t('Relation'),
      '#options' => [
        WeekdayRelation::OnOrBefore->value => WeekdayRelation::OnOrBefore->label(),
        WeekdayRelation::OnOrAfter->value => WeekdayRelation::OnOrAfter->label(),
        WeekdayRelation::Nearest->value => WeekdayRelation::Nearest->label(),
      ],
      '#default_value' => $defaults['relation'] ?? WeekdayRelation::OnOrBefore->value,
      '#parents' => ['relation'],
      '#states' => $this->visibleFor(['relative_weekday']),
      '#description' => $this->t('For example, Victoria Day in Canada is the Monday on or before 24 May; a New Zealand anniversary day is the Monday nearest a date.'),
    ];
    $form['when']['phrase']['day'] = [
      '#type' => 'number',
      '#title' => $this->t('Day of the month'),
      '#min' => 1,
      '#max' => 31,
      '#default_value' => $defaults['day'] ?? 1,
      '#parents' => ['day'],
      '#states' => $this->visibleFor(['fixed', 'relative_weekday']),
      '#description' => $this->t('A fixed 29 February applies in leap years only.'),
    ];
    $form['when']['phrase']['month'] = [
      '#type' => 'select',
      '#title' => $this->t('Month'),
      '#options' => DateHelper::monthNames(TRUE),
      '#default_value' => $defaults['month'] ?? 1,
      '#parents' => ['month'],
      '#states' => $this->visibleFor(['fixed', 'nth_weekday', 'last_weekday', 'relative_weekday']),
    ];
    $methods = [];
    foreach (EasterMethod::cases() as $method) {
      $methods[$method->value] = $method->label();
    }
    $form['when']['phrase']['easter_method'] = [
      '#type' => 'select',
      '#title' => $this->t('Easter'),
      '#options' => $methods,
      '#default_value' => $defaults['easter_method'] ?? EasterMethod::Western->value,
      '#parents' => ['easter_method'],
      '#states' => $this->visibleFor(['easter']),
    ];
    $form['when']['offset'] = [
      '#weight' => 2,
      '#type' => 'number',
      '#title' => $this->t('Days after'),
      '#min' => -HolidayRule::MAX_OFFSET,
      '#max' => HolidayRule::MAX_OFFSET,
      '#default_value' => $defaults['offset'] ?? 0,
      '#parents' => ['offset'],
      '#states' => $this->visibleFor(['fixed', 'nth_weekday', 'last_weekday', 'relative_weekday', 'easter']),
      '#description' => $this->t('Move the date by this many calendar days; negative moves it earlier. From Easter Sunday: Good Friday is -2, Easter Monday 1, Ascension Day 39, Whit Monday 50. From the fourth Thursday of November, the day after Thanksgiving is 1.'),
    ];
    $form['when']['date'] = [
      '#weight' => 3,
      '#type' => 'date',
      '#title' => $this->t('Date'),
      '#default_value' => $defaults['date'] ?? '',
      '#parents' => ['date'],
      '#states' => $this->visibleFor(['date']),
    ];
    $form['when']['end_date'] = [
      '#weight' => 4,
      '#type' => 'date',
      '#title' => $this->t('Last day'),
      '#default_value' => $defaults['end_date'] ?? '',
      '#parents' => ['end_date'],
      '#states' => $this->visibleFor(['date']),
      '#description' => $this->t('For a closure of several days, such as a shutdown between Christmas and New Year. Leave empty for one day.'),
    ];

    // A weekday shift moves the date by weekday, after the offset: Chile
    // and Argentina move several holidays towards a Monday this way.
    $form['when']['shift'] = [
      '#type' => 'details',
      '#title' => $this->t('Move by weekday'),
      '#description' => $this->t('Days to add when the date falls on each weekday, after any offset. Chile moves some holidays to the Monday of their week: Tuesday -1, Wednesday -2, Thursday -3, Friday 3. Leave empty for no move.'),
      '#open' => !empty($defaults['weekday_shift']),
      '#weight' => 5,
      '#states' => $this->invisibleFor(['date']),
    ];
    // The seven small fields sit in a row, like the date settings above.
    $form['when']['shift']['days'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['business-calendar-when']],
    ];
    $names = DateHelper::weekDays(TRUE);
    foreach ($this->orderedWeekdays() as $weekday) {
      $key = HolidayRule::WEEKDAY_KEYS[$weekday];
      $form['when']['shift']['days'][$key] = [
        '#type' => 'number',
        '#title' => $names[$weekday % 7],
        '#min' => -6,
        '#max' => 6,
        '#size' => 4,
        '#default_value' => $defaults['weekday_shift'][$key] ?? '',
        '#parents' => ['weekday_shift', $key],
      ];
    }

    $form['weekend'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('At a weekend'),
      // A range is never moved; see HolidayRule::validate().
      '#states' => [
        'invisible' => [
          ':input[name="type"]' => ['value' => 'date'],
          ':input[name="end_date"]' => ['filled' => TRUE],
        ],
      ],
    ];
    $observances = [];
    foreach (Observance::cases() as $observance) {
      $observances[$observance->value] = $this->ruleDescriber->describeObservance($observance, $business_calendar->getWeekend());
    }
    $form['weekend']['observance'] = [
      '#type' => 'radios',
      '#title' => $this->t("When the date falls on one of the calendar's weekend days"),
      '#options' => $observances,
      '#default_value' => $defaults['observance'],
      '#parents' => ['observance'],
      '#description' => $this->t("The weekend days are set on the calendar (Saturday and Sunday unless changed). If the substitute day is already a holiday, it moves on to the next free working day in the same direction."),
    ];
    $form['weekend']['include_actual_date'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('When moved, also apply to the actual date'),
      '#default_value' => $defaults['include_actual_date'] ?? TRUE,
      '#parents' => ['include_actual_date'],
      '#description' => $this->t('Matters only if the calendar is open at weekends.'),
      '#states' => [
        'invisible' => [':input[name="observance"]' => ['value' => Observance::None->value]],
      ],
    ];

    $form['effect_settings'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Effect'),
    ];
    $form['effect_settings']['effect'] = [
      '#type' => 'radios',
      '#title' => $this->t('On this day the calendar is'),
      '#options' => [
        'closed' => $this->t('Closed all day'),
        'hours' => $this->t('Open with special hours'),
      ],
      '#default_value' => empty($defaults['hours']) ? 'closed' : 'hours',
      '#parents' => ['effect'],
    ];
    $form['effect_settings']['special_hours'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Special hours'),
      '#default_value' => $this->hoursText($defaults['hours'] ?? []),
      '#parents' => ['special_hours'],
      '#placeholder' => '09:00-12:00',
      '#description' => $this->t('Use the 24-hour clock, such as 09:00-12:00. Separate several periods with commas.'),
      '#states' => [
        'visible' => [':input[name="effect"]' => ['value' => 'hours']],
      ],
    ];

    $form['years'] = [
      '#type' => 'details',
      '#title' => $this->t('Years'),
      '#open' => isset($defaults['first_year']) || isset($defaults['last_year']) || !empty($defaults['skip_years']),
      '#states' => $this->invisibleFor(['date']),
    ];
    $form['years']['first_year'] = [
      '#type' => 'number',
      '#title' => $this->t('First year'),
      '#min' => HolidayRule::MIN_YEAR,
      '#max' => HolidayRule::MAX_YEAR,
      '#default_value' => $defaults['first_year'] ?? '',
      '#parents' => ['first_year'],
      '#description' => $this->t('Leave empty if the holiday has always applied.'),
    ];
    $form['years']['last_year'] = [
      '#type' => 'number',
      '#title' => $this->t('Last year'),
      '#min' => HolidayRule::MIN_YEAR,
      '#max' => HolidayRule::MAX_YEAR,
      '#default_value' => $defaults['last_year'] ?? '',
      '#parents' => ['last_year'],
      '#description' => $this->t('Leave empty if the holiday continues.'),
    ];
    $form['years']['skip_years'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Skip these years'),
      '#default_value' => implode(', ', array_map('strval', $defaults['skip_years'] ?? [])),
      '#parents' => ['skip_years'],
      '#description' => $this->t('Comma-separated, for years when the holiday was moved by proclamation. Add the moved date as a one-off rule.'),
    ];

    // Every setting refreshes the preview when it changes.
    foreach (['nth', 'weekday', 'relation', 'day', 'month', 'easter_method'] as $key) {
      $form['when']['phrase'][$key]['#ajax'] = $this->previewAjax();
    }
    foreach (['type', 'offset', 'date', 'end_date'] as $key) {
      $form['when'][$key]['#ajax'] = $this->previewAjax();
    }
    $form['weekend']['observance']['#ajax'] = $this->previewAjax();
    $form['weekend']['include_actual_date']['#ajax'] = $this->previewAjax();
    $form['effect_settings']['effect']['#ajax'] = $this->previewAjax();
    $form['effect_settings']['special_hours']['#ajax'] = $this->previewAjax();
    foreach (['first_year', 'last_year', 'skip_years'] as $key) {
      $form['years'][$key]['#ajax'] = $this->previewAjax();
    }
    foreach (HolidayRule::WEEKDAY_KEYS as $key) {
      $form['when']['shift']['days'][$key]['#ajax'] = $this->previewAjax();
    }

    $form['preview'] = [
      '#type' => 'details',
      '#title' => $this->t('Preview'),
      '#open' => TRUE,
      '#attributes' => ['id' => self::PREVIEW_ID],
    ];
    $form['preview']['result'] = $this->previewResult($form_state, $stored);
    $form['preview']['refresh'] = [
      '#type' => 'submit',
      '#value' => $this->t('Update preview'),
      '#name' => 'preview',
      '#submit' => ['::rebuildPreview'],
      '#limit_validation_errors' => [],
      // Buttons keep Drupal's default AJAX event (mousedown, plus Enter and
      // Space from the keyboard); "change" never fires on a button.
      '#ajax' => array_diff_key($this->previewAjax(), ['event' => TRUE]),
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save holiday rule'),
      '#button_type' => 'primary',
    ];
    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Cancel'),
      '#url' => $business_calendar->toUrl('edit-form'),
      '#attributes' => ['class' => ['button']],
    ];
    return $form;
  }

  /**
   * Returns whether a rule machine name is already used in the calendar.
   *
   * @param string $id
   *   The machine name.
   */
  public function ruleExists(string $id): bool {
    return $this->calendar !== NULL && $this->calendar->hasRule($id);
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    // Preview refreshes skip validation; only saving needs it.
    if (($form_state->getTriggeringElement()['#array_parents'] ?? []) !== ['actions', 'submit']) {
      return;
    }
    $values = $this->ruleValues($form_state->getValues());
    if (($form_state->getValue('effect') === 'hours') && empty($values['hours'])) {
      $form_state->setErrorByName('special_hours', $this->t('Enter the special opening hours, or choose "Closed all day".'));
    }
    $calendar = $this->freshCalendar();
    $id = (string) $values['id'];
    if ($id === '' || !preg_match('/^[a-z0-9_]+$/', $id)) {
      // The machine-name element reports this itself.
      return;
    }
    $calendar->set('holidays', $this->withRule($calendar, $values));
    foreach ($calendar->getTypedData()->validate() as $violation) {
      $path = explode('.', $violation->getPropertyPath());
      if ($path[0] !== 'holidays' || ($path[1] ?? NULL) !== $id) {
        continue;
      }
      $key = $path[2] ?? 'id';
      $element = match ($key) {
        'hours' => 'special_hours',
        'weekday_shift' => 'weekday_shift][' . ($path[3] ?? 'monday'),
        'label', 'id', 'type', 'month', 'day', 'weekday', 'nth', 'relation', 'easter_method', 'offset', 'date', 'end_date', 'observance', 'include_actual_date', 'first_year', 'last_year', 'skip_years' => $key,
        default => '',
      };
      $form_state->setErrorByName($element, $violation->getMessage());
    }
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $calendar = $this->freshCalendar();
    $rule = HolidayRule::fromArray($this->ruleValues($form_state->getValues()));
    $calendar->setRule($rule)->save();
    $this->messenger()->addStatus($this->t('Saved the holiday rule %label.', ['%label' => $rule->label]));
    $form_state->setRedirectUrl($calendar->toUrl('edit-form'));
  }

  /**
   * Rebuilds the form so the preview reflects the submitted settings.
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function rebuildPreview(array &$form, FormStateInterface $form_state): void {
    $form_state->setRebuild();
  }

  /**
   * Replaces the preview and announces the change to screen readers.
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function refreshPreview(array &$form, FormStateInterface $form_state): AjaxResponse {
    $response = new AjaxResponse();
    $response->addCommand(new ReplaceCommand('#' . self::PREVIEW_ID, $form['preview']));
    $response->addCommand(new AnnounceCommand((string) ($form['preview']['result']['#announcement'] ?? $this->t('Preview updated.')), 'polite'));
    return $response;
  }

  /**
   * Returns the #ajax settings shared by every preview trigger.
   *
   * @return array<string, mixed>
   *   The settings.
   */
  protected function previewAjax(): array {
    return [
      'callback' => '::refreshPreview',
      'event' => 'change',
      'disable-refocus' => TRUE,
      'progress' => ['type' => 'throbber', 'message' => $this->t('Updating the preview')],
    ];
  }

  /**
   * Builds the preview from what has been entered so far.
   *
   * During an AJAX request the form is built before its values are
   * processed, so the preview reads the raw input. It is only computed from,
   * never saved, and HolidayRule::validate() checks it first.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param array<string, mixed> $stored
   *   The stored rule when editing, used before anything is submitted.
   *
   * @return array<string, mixed>
   *   A render array, with an '#announcement' for screen readers.
   */
  protected function previewResult(FormStateInterface $form_state, array $stored): array {
    $input = $form_state->getUserInput();
    $values = $input !== [] ? $this->ruleValues($input) : $stored;
    if ($values === []) {
      return [
        '#markup' => '<p>' . $this->t('Fill in the settings to see when this holiday falls.') . '</p>',
        '#announcement' => $this->t('Preview updated.'),
      ];
    }
    if ($this->ruleId !== NULL) {
      // A rule being edited keeps its machine name (stored settings and the
      // disabled field carry none), so the preview replaces it, not adds a
      // second copy beside it.
      $values['id'] = $this->ruleId;
    }
    else {
      // The preview does not depend on a new rule's machine name. Stand in
      // for a missing one, and for one another rule already has, which would
      // otherwise replace that rule in the preview.
      $id = is_string($values['id'] ?? NULL) ? $values['id'] : '';
      if ($id === '' || $this->calendar?->hasRule($id)) {
        do {
          $id = 'preview_' . substr(hash('xxh64', $id), 0, 8);
        } while ($this->calendar?->hasRule($id));
      }
      $values['id'] = $id;
    }
    if (trim((string) ($values['label'] ?? '')) === '') {
      $values['label'] = (string) $this->t('This holiday');
    }
    if (HolidayRule::validate($values) !== []) {
      return [
        '#markup' => '<p>' . $this->t('The preview will appear when the settings above are complete and valid.') . '</p>',
        '#announcement' => $this->t('Preview unavailable until the settings are complete.'),
      ];
    }
    $rule = HolidayRule::fromArray($values);
    // A copy marked as new is never cached, so previews leave no trace.
    assert($this->calendar !== NULL);
    $calendar = clone $this->calendar;
    $calendar->enforceIsNew();
    $calendar->setRule($rule);

    $build = [];
    try {
      $today = $this->calculator->today($calendar);
      $occurrences = [];
      for ($year = $today->year; $year < $today->year + 5 && $year <= HolidayRule::MAX_YEAR; $year++) {
        foreach ($this->calculator->holidaysForYear($calendar, $year) as $holiday) {
          if ($holiday->ruleId === $rule->id) {
            $occurrences[] = $holiday;
          }
        }
      }
      $build['rule'] = $this->holidayTable($occurrences, $this->t('This rule from @start to @end', [
        '@start' => $today->year,
        '@end' => $today->year + 4,
      ]), NULL, $calendar);
      $end = $today->addDays(364);
      $build['calendar'] = $this->holidayTable(
        $this->calculator->holidaysBetween($calendar, $today, $end),
        $this->t('The whole calendar from @start to @end', [
          '@start' => $this->formatCalendarDate($today),
          '@end' => $this->formatCalendarDate($end),
        ]),
        $rule->id,
        $calendar,
      );
      $build['#announcement'] = $this->formatPlural(count($occurrences), 'Preview updated: this rule falls once in the next five years.', 'Preview updated: this rule falls @count times in the next five years.');
    }
    catch (BusinessCalendarException $e) {
      $build['error'] = ['#markup' => '<p>' . $this->t('The preview cannot be computed: @message', ['@message' => $e->getMessage()]) . '</p>'];
      $build['#announcement'] = $this->t('Preview unavailable.');
    }
    return $build;
  }

  /**
   * Turns submitted settings into a rule's configuration array.
   *
   * Only the settings the chosen type uses are kept. Text that is not a whole
   * number is passed through as text, so validation reports it.
   *
   * @param array<mixed> $values
   *   Form values or raw input.
   *
   * @return array<string, mixed>
   *   The rule's configuration.
   */
  protected function ruleValues(array $values): array {
    $type = RuleType::tryFrom(is_string($values['type'] ?? NULL) ? $values['type'] : '') ?? RuleType::Fixed;
    $rule = [
      'id' => $this->ruleId ?? (is_string($values['id'] ?? NULL) ? $values['id'] : ''),
      'label' => is_string($values['label'] ?? NULL) ? trim($values['label']) : '',
      'type' => $type->value,
    ];
    $keys = match ($type) {
      RuleType::Fixed => ['month', 'day'],
      RuleType::NthWeekday => ['month', 'weekday', 'nth'],
      RuleType::LastWeekday => ['month', 'weekday'],
      RuleType::RelativeWeekday => ['month', 'day', 'weekday', 'relation'],
      RuleType::Easter => ['easter_method'],
      RuleType::Date => ['date', 'end_date'],
    };
    foreach ($keys as $key) {
      $value = $values[$key] ?? '';
      if (in_array($key, ['relation', 'easter_method', 'date', 'end_date'], TRUE)) {
        if (is_string($value) && $value !== '') {
          $rule[$key] = $value;
        }
        elseif ($key !== 'end_date') {
          $rule[$key] = NULL;
        }
        continue;
      }
      $rule[$key] = $this->integer($value);
    }
    if ($type->isRecurring()) {
      $offset = $this->integer($values['offset'] ?? '');
      if ($offset !== NULL && $offset !== 0) {
        $rule['offset'] = $offset;
      }
      foreach (['first_year', 'last_year'] as $key) {
        $year = $this->integer($values[$key] ?? '');
        if ($year !== NULL) {
          $rule[$key] = $year;
        }
      }
      $skip = is_string($values['skip_years'] ?? NULL) ? trim($values['skip_years']) : '';
      if ($skip !== '') {
        $pieces = array_filter(array_map('trim', explode(',', $skip)), static fn (string $year): bool => $year !== '');
        $rule['skip_years'] = array_values(array_map(fn (string $year): int|string => $this->integer($year) ?? $year, $pieces));
      }
      $shift = [];
      foreach (HolidayRule::WEEKDAY_KEYS as $key) {
        $days = $this->integer($values['weekday_shift'][$key] ?? '');
        if ($days !== NULL && $days !== 0) {
          $shift[$key] = $days;
        }
      }
      if ($shift !== []) {
        $rule['weekday_shift'] = $shift;
      }
    }
    $rule['observance'] = is_string($values['observance'] ?? NULL) ? $values['observance'] : Observance::None->value;
    // The weekend settings are hidden for a closure of several days, which
    // is never moved.
    if ($type === RuleType::Date && !empty($rule['end_date']) && $rule['end_date'] !== ($rule['date'] ?? NULL)) {
      $rule['observance'] = Observance::None->value;
    }
    // Checkboxes are absent from raw input when unticked.
    $include = $values['include_actual_date'] ?? 0;
    if (empty($include) && $rule['observance'] !== Observance::None->value) {
      $rule['include_actual_date'] = FALSE;
    }
    if (($values['effect'] ?? 'closed') === 'hours') {
      $hours = TimeRange::splitText(is_string($values['special_hours'] ?? NULL) ? $values['special_hours'] : '');
      if ($hours !== []) {
        $rule['hours'] = $hours;
      }
    }
    return array_filter($rule, static fn (mixed $value): bool => $value !== NULL);
  }

  /**
   * Reads a whole number from form input, or NULL for anything else.
   */
  protected function integer(mixed $value): int|string|null {
    if (is_int($value)) {
      return $value;
    }
    if (!is_string($value) || trim($value) === '') {
      return NULL;
    }
    return preg_match('/^-?\d+$/', trim($value)) ? (int) trim($value) : trim($value);
  }

  /**
   * Returns the calendar as stored now, without configuration overrides.
   *
   * Saving the copy built with the form would undo changes someone else saved
   * meanwhile, and saving one loaded with overrides would store translations
   * as the original values.
   */
  protected function freshCalendar(): BusinessCalendarInterface {
    assert($this->calendar !== NULL);
    $storage = $this->entityTypeManager->getStorage('business_calendar');
    assert($storage instanceof ConfigEntityStorageInterface);
    $calendar = $storage->loadOverrideFree($this->calendar->id());
    if (!$calendar instanceof BusinessCalendarInterface) {
      throw new NotFoundHttpException();
    }
    return $calendar;
  }

  /**
   * Returns the calendar's stored rules with this rule added or replaced.
   *
   * @param \Drupal\business_calendar\BusinessCalendarInterface $calendar
   *   The calendar.
   * @param array<string, mixed> $values
   *   The rule's settings, with its machine name as "id".
   *
   * @return array<string, mixed>
   *   The rules keyed by machine name; a replaced rule keeps its position.
   */
  protected function withRule(BusinessCalendarInterface $calendar, array $values): array {
    $holidays = $calendar->get('holidays') ?? [];
    $id = (string) $values['id'];
    unset($values['id']);
    $holidays[$id] = $values;
    return $holidays;
  }

  /**
   * Returns a rule's stored settings, or NULL when there is none.
   *
   * @return array<string, mixed>|null
   *   The settings as stored, even if invalid, so they can be fixed.
   */
  protected function storedRule(BusinessCalendarInterface $calendar, string $id): ?array {
    $values = $calendar->get('holidays')[$id] ?? NULL;
    return is_array($values) ? $values : NULL;
  }

  /**
   * Formats stored ranges for a text field.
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
   * Returns weekday options keyed by ISO number, from the site's first day.
   *
   * @return array<int, \Drupal\Core\StringTranslation\TranslatableMarkup|string>
   *   The options.
   */
  protected function weekdayOptions(): array {
    $names = DateHelper::weekDays(TRUE);
    $options = [];
    foreach ($this->orderedWeekdays() as $weekday) {
      $options[$weekday] = $names[$weekday % 7];
    }
    return $options;
  }

  /**
   * Returns #states that show an element for some rule types only.
   *
   * @param list<string> $types
   *   Rule type values.
   *
   * @return array<string, mixed>
   *   The #states array.
   */
  protected function visibleFor(array $types): array {
    return ['visible' => [':input[name="type"]' => $this->stateConditions($types)]];
  }

  /**
   * Returns #states that hide an element for some rule types.
   *
   * @param list<string> $types
   *   Rule type values.
   *
   * @return array<string, mixed>
   *   The #states array.
   */
  protected function invisibleFor(array $types): array {
    return ['invisible' => [':input[name="type"]' => $this->stateConditions($types)]];
  }

  /**
   * Builds "value is one of" conditions for #states.
   *
   * @param list<string> $types
   *   Rule type values.
   *
   * @return list<array<string, string>|string>
   *   Conditions joined by "or".
   */
  protected function stateConditions(array $types): array {
    $conditions = [];
    foreach ($types as $type) {
      if ($conditions !== []) {
        $conditions[] = 'or';
      }
      $conditions[] = ['value' => $type];
    }
    return $conditions;
  }

}
