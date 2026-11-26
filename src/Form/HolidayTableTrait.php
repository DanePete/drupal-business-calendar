<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Form;

use Drupal\business_calendar\BusinessCalendarInterface;
use Drupal\business_calendar\CalendarDateFormatTrait;
use Drupal\business_calendar\Exception\BusinessCalendarException;
use Drupal\business_calendar\Model\Holiday;
use Drupal\business_calendar\Model\TimeRange;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Renders computed holidays as an accessible table.
 *
 * Classes using this trait need $dateFormatter (the 'date.formatter'
 * service) and the t() method.
 */
trait HolidayTableTrait {

  use CalendarDateFormatTrait;

  /**
   * Builds a table of holidays.
   *
   * @param list<\Drupal\business_calendar\Model\Holiday> $holidays
   *   The holidays, in date order.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $caption
   *   The table caption, which names the period shown.
   * @param string|null $highlight
   *   A rule ID whose rows are marked "This rule" in words, not by color.
   * @param \Drupal\business_calendar\BusinessCalendarInterface|null $calendar
   *   The calendar, to mention a moved holiday's actual date only when that
   *   date would otherwise be open.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  protected function holidayTable(array $holidays, TranslatableMarkup $caption, ?string $highlight = NULL, ?BusinessCalendarInterface $calendar = NULL): array {
    $weekly = [];
    if ($calendar !== NULL) {
      try {
        $weekly = $calendar->getWeeklyHours();
      }
      catch (BusinessCalendarException) {
        // The table still renders; the notes are just less selective.
      }
    }
    $rows = [];
    foreach ($holidays as $holiday) {
      $rows[] = [
        $this->formatCalendarDate($holiday->getObservedDate()),
        $holiday->label,
        ['data' => ['#theme' => 'item_list', '#items' => $this->holidayNotes($holiday, $highlight, $weekly)]],
      ];
    }
    return [
      '#type' => 'container',
      // A focusable region, so keyboard users can scroll a table wider than
      // a phone screen.
      '#attributes' => [
        'class' => ['business-calendar-scroll'],
        'role' => 'region',
        'tabindex' => '0',
        'aria-label' => $caption,
      ],
      '#attached' => ['library' => ['business_calendar/admin']],
      'table' => [
        '#type' => 'table',
        '#caption' => $caption,
        '#header' => [
          ['data' => $this->t('Date'), 'scope' => 'col'],
          ['data' => $this->t('Holiday'), 'scope' => 'col'],
          ['data' => $this->t('Notes'), 'scope' => 'col'],
        ],
        '#rows' => $rows,
        '#empty' => $this->t('No holidays or closures in this period.'),
      ],
    ];
  }

  /**
   * Explains how a holiday affects the calendar.
   *
   * @param \Drupal\business_calendar\Model\Holiday $holiday
   *   The holiday.
   * @param string|null $highlight
   *   The rule ID to mark as "This rule".
   * @param array<int, list<\Drupal\business_calendar\Model\TimeRange>> $weekly
   *   The calendar's weekly hours; empty when unknown.
   *
   * @return list<\Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Short notes.
   */
  protected function holidayNotes(Holiday $holiday, ?string $highlight, array $weekly = []): array {
    $notes = [];
    if ($highlight !== NULL && $holiday->ruleId === $highlight) {
      $notes[] = $this->t('This rule');
    }
    if ($holiday->isMoved()) {
      $notes[] = $this->t('Moved from @date', ['@date' => $this->formatCalendarDate($holiday->date)]);
      // Mention the actual date only when the calendar would be open then.
      $open_that_day = $weekly === [] || ($weekly[$holiday->date->isoWeekday()] ?? []) !== [];
      if ($holiday->includesActualDate && $open_that_day) {
        $notes[] = $holiday->isClosure()
          ? $this->t('Also closed on @date', ['@date' => $this->formatCalendarDate($holiday->date)])
          : $this->t('Special hours also on @date', ['@date' => $this->formatCalendarDate($holiday->date)]);
      }
    }
    $notes[] = $holiday->isClosure()
      ? $this->t('Closed all day')
      : $this->t('Open @hours only', ['@hours' => TimeRange::formatList($holiday->hours)]);
    return $notes;
  }

}
