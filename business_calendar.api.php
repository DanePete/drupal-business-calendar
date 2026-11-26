<?php

/**
 * @file
 * Hooks and events provided by the Business Calendar module.
 *
 * The module invokes no hooks. Extend it in these ways instead:
 * - Subscribe to \Drupal\business_calendar\Event\HolidayRulesAlterEvent to
 *   add or remove holiday rules before weekend observance is worked out, so
 *   that added closures take part in collisions. Its class documentation has
 *   an example.
 * - Subscribe to \Drupal\business_calendar\Event\HolidaysAlterEvent to add,
 *   remove or replace the holidays computed for a calendar and year, after
 *   observance.
 * - Ship holiday presets that administrators can import, in a
 *   MODULE.business_calendar_presets.yml file. This module's own
 *   business_calendar.business_calendar_presets.yml shows the format.
 * - Ask business-day questions through the 'business_calendar.calculator'
 *   service, \Drupal\business_calendar\BusinessCalendarCalculatorInterface.
 */

declare(strict_types=1);

/**
 * @defgroup business_calendar_events Business Calendar events
 * @{
 * Events dispatched by the Business Calendar module.
 *
 * HolidaysAlterEvent fires once per calendar and year when the holidays are
 * computed, after HolidayRulesAlterEvent and before they are cached. This
 * subscriber adds a warehouse's stocktake day, the first Monday of February,
 * and drops a holiday the warehouse works through:
 * @code
 * namespace Drupal\acme_warehouse\EventSubscriber;
 *
 * use Drupal\business_calendar\Event\HolidaysAlterEvent;
 * use Drupal\business_calendar\Model\CalendarDate;
 * use Drupal\business_calendar\Model\Holiday;
 * use Symfony\Component\EventDispatcher\EventSubscriberInterface;
 *
 * final class StocktakeSubscriber implements EventSubscriberInterface {
 *
 *   public static function getSubscribedEvents(): array {
 *     return [HolidaysAlterEvent::class => 'onHolidaysAlter'];
 *   }
 *
 *   public function onHolidaysAlter(HolidaysAlterEvent $event): void {
 *     if ($event->getCalendar()->id() !== 'warehouse') {
 *       return;
 *     }
 *     // Observance is not applied to added holidays; pick a weekday.
 *     $date = CalendarDate::create($event->getYear(), 2, 1);
 *     $date = $date->addDays((8 - $date->isoWeekday()) % 7);
 *     $event->addHoliday(new Holiday('acme_stocktake', 'Stocktake', $date));
 *     $event->removeHolidays('columbus_day');
 *   }
 *
 * }
 * @endcode
 *
 * Register the class as a service tagged event_subscriber, or with
 * autoconfigure: true. The results are cached per calendar and year, so when
 * the stocktake date changes, invalidate the calendar's cache tags:
 * @code
 * \Drupal\Core\Cache\Cache::invalidateTags($calendar->getCacheTags());
 * @endcode
 *
 * Subscribers must not vary their changes by user, session or request; the
 * results are shared by every visitor.
 * @}
 */
