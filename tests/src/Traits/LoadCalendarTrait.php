<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Traits;

use Drupal\business_calendar\BusinessCalendarInterface;
use Drupal\business_calendar\Entity\BusinessCalendar;

/**
 * Loads a calendar fresh from storage, failing the test if it is missing.
 */
trait LoadCalendarTrait {

  /**
   * Loads a calendar, bypassing the entity static cache.
   */
  protected function loadCalendar(string $id): BusinessCalendarInterface {
    \Drupal::entityTypeManager()->getStorage('business_calendar')->resetCache([$id]);
    $calendar = BusinessCalendar::load($id);
    $this->assertInstanceOf(BusinessCalendarInterface::class, $calendar, "Calendar $id exists.");
    return $calendar;
  }

}
