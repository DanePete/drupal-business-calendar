<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Form;

use Drupal\business_calendar\Entity\BusinessCalendar;
use Drupal\business_calendar\Preset\PresetRepositoryInterface;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Datetime\TimeZoneFormHelper;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Link;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Creates a business calendar from a holiday preset.
 *
 * The new calendar is an ordinary calendar with no link to the preset, so it
 * can be edited freely and a module update never changes it.
 */
class PresetImportForm extends FormBase {

  /**
   * Constructs the form.
   *
   * @param \Drupal\business_calendar\Preset\PresetRepositoryInterface $presetRepository
   *   Finds presets and builds calendars from them.
   * @param \Psr\Log\LoggerInterface $logger
   *   The module's logger channel.
   */
  public function __construct(
    protected PresetRepositoryInterface $presetRepository,
    #[Autowire(service: 'logger.channel.business_calendar')]
    protected LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'business_calendar_preset_import_form';
  }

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
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $presets = $this->presetRepository->getPresets();
    if ($presets === []) {
      $form['empty'] = ['#markup' => $this->t('No module provides holiday presets.')];
      return $form;
    }
    $options = [];
    foreach ($presets as $id => $preset) {
      // Preset names come from module YAML files, translated at run time as
      // core does for YAML-discovered titles. Radio titles pass through the
      // admin XSS filter.
      // phpcs:ignore Drupal.Semantics.FunctionT.NotLiteralString
      $options[$id] = new TranslatableMarkup($preset->label, [], ['context' => 'Business calendar preset']);
    }
    $selected = $form_state->getValue('preset') ?? array_key_first($presets);
    $form['preset'] = [
      '#type' => 'radios',
      '#title' => $this->t('Preset'),
      '#options' => $options,
      '#default_value' => $selected,
      '#required' => TRUE,
    ];
    foreach ($presets as $id => $preset) {
      $sources = [];
      foreach ($preset->sources as $source) {
        if (UrlHelper::isValid($source['url'], TRUE) && UrlHelper::isExternal($source['url'])) {
          $sources[] = Link::fromTextAndUrl($source['title'], Url::fromUri($source['url']))->toRenderable();
        }
      }
      $form['preset'][$id]['#description'] = [
        '#type' => 'container',
        'description' => [
          '#type' => 'html_tag',
          '#tag' => 'p',
          // phpcs:ignore Drupal.Semantics.FunctionT.NotLiteralString
          '#plain_text' => (string) new TranslatableMarkup($preset->description, [], ['context' => 'Business calendar preset']),
        ],
        'sources' => $sources === [] ? [] : [
          '#type' => 'container',
          'label' => ['#markup' => $this->t('Sources:') . ' '],
          'list' => [
            '#theme' => 'item_list',
            '#items' => $sources,
            '#context' => ['list_style' => 'comma-list'],
            '#attributes' => ['class' => ['business-calendar-sources']],
          ],
        ],
      ];
    }
    $form['#attached']['library'][] = 'business_calendar/admin';
    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Calendar name'),
      '#maxlength' => 255,
      '#description' => $this->t("Leave empty to use the preset's name."),
    ];
    $form['id'] = [
      '#type' => 'machine_name',
      '#maxlength' => 64,
      '#required' => FALSE,
      '#machine_name' => [
        'exists' => [BusinessCalendar::class, 'load'],
        'source' => ['label'],
      ],
      '#description' => $this->t('Leave empty to use the preset ID.'),
    ];
    $form['timezone'] = [
      '#type' => 'select',
      '#title' => $this->t('Time zone'),
      '#options' => ['' => $this->t("The preset's time zone")] + TimeZoneFormHelper::getOptionsListByRegion(),
      '#default_value' => '',
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Import'),
      '#button_type' => 'primary',
    ];
    return $form;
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
    $preset_id = (string) $form_state->getValue('preset');
    if ($this->presetRepository->getPreset($preset_id) === NULL) {
      $form_state->setErrorByName('preset', $this->t('Choose a preset.'));
      return;
    }
    $id = $this->calendarId($form_state);
    if (!preg_match('/^[a-z0-9_]{1,64}$/', $id)) {
      $form_state->setErrorByName('id', $this->t('The machine name must be 1 to 64 lowercase letters, digits and underscores.'));
      return;
    }
    if (BusinessCalendar::load($id) !== NULL) {
      $form_state->setErrorByName('id', $this->t('A calendar with the machine name %id already exists. Enter another one.', ['%id' => $id]));
      return;
    }
    try {
      $form_state->set('calendar', $this->presetRepository->createCalendar($preset_id, $id, $this->overrides($form_state)));
    }
    catch (\InvalidArgumentException $e) {
      // A preset that does not validate is a bug in the module that ships
      // it, not something the administrator can fix here.
      $this->logger->error('Holiday preset @preset could not be imported: @message', [
        '@preset' => $preset_id,
        '@message' => $e->getMessage(),
      ]);
      $form_state->setErrorByName('preset', $this->t('This preset cannot be imported; the details are in the site log.'));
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
    $calendar = $form_state->get('calendar');
    $calendar->save();
    $this->messenger()->addStatus($this->t('Imported %label. Review its opening hours and holidays.', ['%label' => $calendar->label()]));
    $form_state->setRedirectUrl($calendar->toUrl('edit-form'));
  }

  /**
   * Returns the machine name to use: the one entered, or the preset ID.
   */
  protected function calendarId(FormStateInterface $form_state): string {
    $id = trim((string) $form_state->getValue('id'));
    return $id !== '' ? $id : (string) $form_state->getValue('preset');
  }

  /**
   * Returns the entity values the administrator chose to override.
   *
   * @return array<string, string>
   *   Values for "label" and "timezone", when entered.
   */
  protected function overrides(FormStateInterface $form_state): array {
    return array_filter([
      'label' => trim((string) $form_state->getValue('label')),
      'timezone' => (string) $form_state->getValue('timezone'),
    ], static fn (string $value): bool => $value !== '');
  }

  /**
   * Returns the page title.
   */
  public function title(): TranslatableMarkup {
    return $this->t('Import a holiday preset');
  }

}
