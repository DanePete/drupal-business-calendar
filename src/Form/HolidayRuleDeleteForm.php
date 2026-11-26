<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Form;

use Drupal\business_calendar\BusinessCalendarInterface;
use Drupal\Core\Config\Entity\ConfigEntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Confirms and deletes one holiday rule of a business calendar.
 */
class HolidayRuleDeleteForm extends ConfirmFormBase {

  /**
   * The calendar the rule belongs to.
   */
  protected ?BusinessCalendarInterface $calendar = NULL;

  /**
   * The machine name of the rule.
   */
  protected string $ruleId = '';

  /**
   * The rule's name, for the confirmation text.
   */
  protected string $ruleLabel = '';

  /**
   * Constructs the form.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Loads the calendar afresh before saving.
   */
  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'business_calendar_holiday_rule_delete_form';
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion(): TranslatableMarkup {
    return $this->t('Delete the holiday rule %rule from %calendar?', [
      '%rule' => $this->ruleLabel,
      '%calendar' => $this->calendar?->label() ?? '',
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): TranslatableMarkup {
    return $this->t('Dates computed from this calendar, such as delivery estimates, change at once. This cannot be undone.');
  }

  /**
   * {@inheritdoc}
   */
  public function getConfirmText(): TranslatableMarkup {
    return $this->t('Delete');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl(): Url {
    assert($this->calendar !== NULL);
    return $this->calendar->toUrl('edit-form');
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
   * @param string $rule_id
   *   The rule's machine name, from the route.
   *
   * @return array<string, mixed>
   *   The form.
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?BusinessCalendarInterface $business_calendar = NULL, string $rule_id = ''): array {
    if ($business_calendar === NULL) {
      throw new NotFoundHttpException();
    }
    $this->calendar = $business_calendar;
    $this->ruleId = $rule_id;
    $values = $business_calendar->get('holidays')[$rule_id] ?? NULL;
    if (!is_array($values)) {
      throw new NotFoundHttpException();
    }
    $this->ruleLabel = is_string($values['label'] ?? NULL) ? $values['label'] : $rule_id;
    return parent::buildForm($form, $form_state);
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
    assert($this->calendar !== NULL);
    $storage = $this->entityTypeManager->getStorage('business_calendar');
    assert($storage instanceof ConfigEntityStorageInterface);
    // Load afresh and without overrides, so the save keeps others' changes
    // and never stores translated values as the originals.
    $calendar = $storage->loadOverrideFree($this->calendar->id());
    if ($calendar instanceof BusinessCalendarInterface) {
      $calendar->removeRule($this->ruleId)->save();
    }
    $this->messenger()->addStatus($this->t('Deleted the holiday rule %rule.', ['%rule' => $this->ruleLabel]));
    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
