<?php

declare(strict_types=1);

namespace Drupal\business_calendar_test\EventSubscriber;

use Drupal\business_calendar\Event\HolidayRulesAlterEvent;
use Drupal\business_calendar\Event\HolidaysAlterEvent;
use Drupal\business_calendar\Model\CalendarDate;
use Drupal\business_calendar\Model\Holiday;
use Drupal\business_calendar\Model\HolidayRule;
use Drupal\Core\State\StateInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Alters holidays as tests instruct through state, and counts dispatches.
 *
 * State 'business_calendar_test.add' holds a list of [calendar ID, date,
 * label] to add after observance; 'business_calendar_test.remove' a list of
 * rule IDs to drop after observance; 'business_calendar_test.add_rules' a
 * list of [calendar ID, date, label] to add as one-off rules before
 * observance. 'business_calendar_test.count' counts holiday events per
 * "calendar:year".
 */
final class HolidaysSubscriber implements EventSubscriberInterface {

  public function __construct(
    protected StateInterface $state,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      HolidayRulesAlterEvent::class => 'onRulesAlter',
      HolidaysAlterEvent::class => 'onHolidaysAlter',
    ];
  }

  /**
   * Adds the one-off rules the test asked for.
   */
  public function onRulesAlter(HolidayRulesAlterEvent $event): void {
    foreach ($this->state->get('business_calendar_test.add_rules', []) as $index => [$calendar, $date, $label]) {
      if ($calendar === $event->getCalendar()->id()) {
        $event->addRule(HolidayRule::fromArray([
          'id' => 'test_rule_' . $index,
          'label' => $label,
          'type' => 'date',
          'date' => $date,
        ]));
      }
    }
  }

  /**
   * Applies the changes the test asked for.
   */
  public function onHolidaysAlter(HolidaysAlterEvent $event): void {
    $key = $event->getCalendar()->id() . ':' . $event->getYear();
    $counts = $this->state->get('business_calendar_test.count', []);
    $counts[$key] = ($counts[$key] ?? 0) + 1;
    $this->state->set('business_calendar_test.count', $counts);

    foreach ($this->state->get('business_calendar_test.add', []) as [$calendar, $date, $label]) {
      $date = CalendarDate::fromString($date);
      if ($calendar === $event->getCalendar()->id() && $date->year === $event->getYear()) {
        $event->addHoliday(new Holiday('test_added', $label, $date));
      }
    }
    foreach ($this->state->get('business_calendar_test.remove', []) as $rule) {
      $event->removeHolidays($rule);
    }
  }

}
