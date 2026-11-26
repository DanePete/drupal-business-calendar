<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Form;

/**
 * Lists weekdays starting from the site's first day of the week.
 *
 * Classes using this trait need the config() method of FormBase.
 */
trait WeekdayOrderTrait {

  /**
   * Returns the ISO weekdays in the site's order.
   *
   * @return list<int>
   *   1 (Monday) to 7 (Sunday), starting with the day set as the first day
   *   of the week in the regional settings.
   */
  protected function orderedWeekdays(): array {
    // system.date:first_day counts from Sunday (0); ISO counts from Monday.
    $first = (int) $this->config('system.date')->get('first_day');
    $first = $first === 0 ? 7 : $first;
    $days = [];
    for ($i = 0; $i < 7; $i++) {
      $days[] = (($first - 1 + $i) % 7) + 1;
    }
    return $days;
  }

}
