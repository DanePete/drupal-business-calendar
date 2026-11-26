<?php

declare(strict_types=1);

namespace Drupal\business_calendar;

use Drupal\business_calendar\Model\CalendarDate;
use Drupal\business_calendar\Model\EasterMethod;
use Drupal\business_calendar\Model\HolidayRule;
use Drupal\business_calendar\Model\Observance;
use Drupal\business_calendar\Model\RuleType;
use Drupal\business_calendar\Model\TimeRange;
use Drupal\business_calendar\Model\WeekdayRelation;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Datetime\DateHelper;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Describes holiday rules in words, for admin screens and Drush.
 */
class RuleDescriber {

  use CalendarDateFormatTrait;
  use StringTranslationTrait;

  /**
   * Constructs the describer.
   *
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   Formats one-off dates.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   Translates the descriptions.
   */
  public function __construct(
    protected DateFormatterInterface $dateFormatter,
    TranslationInterface $stringTranslation,
  ) {
    $this->stringTranslation = $stringTranslation;
  }

  /**
   * Describes when a rule's date falls, such as "Fourth Thursday of November".
   */
  public function describeDate(HolidayRule $rule): TranslatableMarkup {
    $months = DateHelper::monthNames(TRUE);
    $weekdays = DateHelper::weekDays(TRUE);
    $month = $months[$rule->month ?? 1] ?? '';
    // DateHelper numbers days from Sunday (0); rules use ISO (Sunday is 7).
    $weekday = $weekdays[($rule->weekday ?? 1) % 7] ?? '';
    $args = ['@weekday' => $weekday, '@month' => $month, '@day' => $rule->day ?? 1];
    $base = match ($rule->type) {
      RuleType::Fixed => $this->t('@day @month', $args),
      RuleType::NthWeekday => match ($rule->nth) {
        1 => $this->t('First @weekday of @month', $args),
        2 => $this->t('Second @weekday of @month', $args),
        3 => $this->t('Third @weekday of @month', $args),
        4 => $this->t('Fourth @weekday of @month', $args),
        default => $this->t('Fifth @weekday of @month, when there is one', $args),
      },
      RuleType::LastWeekday => $this->t('Last @weekday of @month', $args),
      RuleType::RelativeWeekday => match ($rule->relation) {
        WeekdayRelation::OnOrAfter => $this->t('@weekday on or after @day @month', $args),
        WeekdayRelation::Nearest => $this->t('@weekday nearest @day @month', $args),
        default => $this->t('@weekday on or before @day @month', $args),
      },
      RuleType::Easter => $rule->easterMethod === EasterMethod::Orthodox ? $this->t('Orthodox Easter Sunday') : $this->t('Easter Sunday'),
      RuleType::Date => $rule->endDate !== NULL && !$rule->endDate->equals($rule->date ?? $rule->endDate)
        ? $this->t('@start to @end', [
          '@start' => $this->formatDay($rule->date),
          '@end' => $this->formatDay($rule->endDate),
        ])
        : $this->t('@date only', ['@date' => $this->formatDay($rule->date)]),
    };
    if ($rule->offset !== 0 && $rule->type->isRecurring()) {
      $base = $rule->offset > 0
        ? $this->formatPlural($rule->offset, '1 day after @base', '@count days after @base', ['@base' => $base])
        : $this->formatPlural(-$rule->offset, '1 day before @base', '@count days before @base', ['@base' => $base]);
    }
    if ($rule->weekdayShift !== []) {
      $base = $this->t('@base, then moved by weekday', ['@base' => $base]);
    }
    return $base;
  }

  /**
   * Describes the years a rule applies in, such as "From 2021".
   */
  public function describeYears(HolidayRule $rule): TranslatableMarkup {
    if (!$rule->type->isRecurring()) {
      return $this->t('Once');
    }
    $years_args = ['@first' => $rule->firstYear ?? '', '@last' => $rule->lastYear ?? ''];
    $years = match (TRUE) {
      $rule->firstYear !== NULL && $rule->lastYear !== NULL => $this->t('@first to @last', $years_args),
      $rule->firstYear !== NULL => $this->t('From @first', $years_args),
      $rule->lastYear !== NULL => $this->t('Until @last', $years_args),
      default => $this->t('Every year'),
    };
    if ($rule->skipYears === []) {
      return $years;
    }
    return $this->t('@years, except @skipped', ['@years' => $years, '@skipped' => implode(', ', $rule->skipYears)]);
  }

  /**
   * Describes a weekend policy for a calendar's weekend.
   *
   * For a Saturday and Sunday weekend, "Nearest working day (Saturday to
   * Friday, Sunday to Monday)"; for Friday and Saturday, "Nearest working
   * day (Friday to Thursday, Saturday to Sunday)".
   *
   * @param \Drupal\business_calendar\Model\Observance $observance
   *   The policy.
   * @param list<int> $weekend
   *   The calendar's weekend, as ISO weekdays.
   */
  public function describeObservance(Observance $observance, array $weekend): TranslatableMarkup {
    $moves = [];
    if ($observance !== Observance::None) {
      $weekdays = DateHelper::weekDays(TRUE);
      $sorted = $weekend;
      sort($sorted);
      foreach ($sorted as $weekday) {
        $shift = $observance->shift($weekday, $weekend);
        $name = $weekdays[$weekday % 7] ?? '';
        $moves[] = $shift === 0
          ? $this->t('@day stays', ['@day' => $name])
          : $this->t('@day to @target', [
            '@day' => $name,
            '@target' => $weekdays[(($weekday + $shift - 1 + 14) % 7 + 1) % 7] ?? '',
          ]);
      }
    }
    if ($moves === []) {
      return $observance->label();
    }
    return $this->t('@policy (@moves)', [
      '@policy' => $observance->label(),
      '@moves' => implode(', ', array_map('strval', $moves)),
    ]);
  }

  /**
   * Describes what a rule does to the day: closes it or sets special hours.
   */
  public function describeEffect(HolidayRule $rule): TranslatableMarkup {
    return $rule->isClosure()
      ? $this->t('Closed')
      : $this->t('Open @hours', ['@hours' => TimeRange::formatList($rule->hours)]);
  }

  /**
   * Formats a date, or a dash when there is none.
   */
  protected function formatDay(?CalendarDate $date): string {
    return $date === NULL ? '-' : $this->formatCalendarDate($date);
  }

}
