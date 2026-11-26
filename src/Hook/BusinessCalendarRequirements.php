<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Hook;

use Drupal\business_calendar\BusinessCalendarCalculatorInterface;
use Drupal\business_calendar\BusinessCalendarInterface;
use Drupal\business_calendar\Exception\BusinessCalendarException;
use Drupal\business_calendar\TimezoneIdentifiers;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Link;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Status report entries for business calendars.
 */
class BusinessCalendarRequirements {

  use StringTranslationTrait;

  /**
   * Constructs the requirements check.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Loads the calendars.
   * @param \Drupal\business_calendar\BusinessCalendarCalculatorInterface $calculator
   *   Computes each calendar's next twelve months.
   */
  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected BusinessCalendarCalculatorInterface $calculator,
  ) {}

  /**
   * Implements hook_runtime_requirements().
   *
   * Reports calendars whose stored configuration cannot be computed, which
   * only configuration written outside the admin forms can cause; calendars
   * that have no business days; calendars that have holiday rules but none
   * in the next twelve months; and calendars saved under an older time zone
   * name.
   *
   * @return array<string, array<string, mixed>>
   *   The requirements.
   */
  #[Hook('runtime_requirements')]
  public function runtime(): array {
    $calendars = $this->entityTypeManager->getStorage('business_calendar')->loadMultiple();
    $errors = [];
    $warnings = [];
    foreach ($calendars as $calendar) {
      assert($calendar instanceof BusinessCalendarInterface);
      $link = Link::fromTextAndUrl((string) ($calendar->label() ?? $calendar->id()), $calendar->toUrl('edit-form'))->toString();
      try {
        $today = $this->calculator->today($calendar);
        if (!TimezoneIdentifiers::isCanonical($calendar->getTimezoneId())) {
          $warnings[] = $this->t('@calendar uses %zone, an older name for its time zone. It still works; choose the current name on the calendar form.', [
            '@calendar' => $link,
            '%zone' => $calendar->getTimezoneId(),
          ]);
        }
        $calendar->getWeeklyHours();
        $calendar->getRules();
        if ($this->hasNoOpeningHours($calendar)) {
          $warnings[] = $this->t('@calendar has no opening hours, so it has no business days and date calculations with it fail.', ['@calendar' => $link]);
        }
        elseif ($calendar->getRules() !== [] && $this->calculator->holidaysBetween($calendar, $today, $today->addDays(365)) === []) {
          $warnings[] = $this->t('@calendar has no holidays or closures in the next twelve months. If it lists only one-off dates, add the coming ones.', ['@calendar' => $link]);
        }
      }
      catch (BusinessCalendarException $e) {
        $errors[] = $this->t('@calendar cannot be used: @message', [
          '@calendar' => $link,
          '@message' => $e->getMessage(),
        ]);
      }
    }

    $requirement = [
      'title' => $this->t('Business calendars'),
      'value' => $this->formatPlural(count($calendars), '1 calendar', '@count calendars'),
      'severity' => RequirementSeverity::OK,
    ];
    $problems = array_merge($errors, $warnings);
    if ($problems !== []) {
      $requirement['severity'] = $errors !== [] ? RequirementSeverity::Error : RequirementSeverity::Warning;
      $requirement['description'] = [
        '#theme' => 'item_list',
        '#items' => $problems,
      ];
    }
    return ['business_calendar' => $requirement];
  }

  /**
   * Returns whether a calendar can never be open.
   */
  protected function hasNoOpeningHours(BusinessCalendarInterface $calendar): bool {
    foreach ($calendar->getWeeklyHours() as $hours) {
      if ($hours !== []) {
        return FALSE;
      }
    }
    foreach ($calendar->getRules() as $rule) {
      if (!$rule->isClosure()) {
        return FALSE;
      }
    }
    return TRUE;
  }

}
