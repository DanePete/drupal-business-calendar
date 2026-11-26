<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Hook implementations for the Business Calendar module.
 */
class BusinessCalendarHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): ?string {
    switch ($route_name) {
      case 'help.page.business_calendar':
        $collection = Url::fromRoute('entity.business_calendar.collection')->toString();
        $import = Url::fromRoute('business_calendar.preset_import')->toString();
        $output = '<h2>' . $this->t('About') . '</h2>';
        $output .= '<p>' . $this->t('The Business Calendar module defines calendars of opening hours, holidays and closures, and computes business days from them: whether a date is a working day, the next working day, a date a number of working days away, and when a calendar next opens or closes. Other modules use it through an API, for example to promise a delivery date. For more information, see the <a href=":project">project page</a>.', [':project' => 'https://www.drupal.org/project/business_calendar']) . '</p>';
        $output .= '<h2>' . $this->t('Uses') . '</h2>';
        $output .= '<dl>';
        $output .= '<dt>' . $this->t('Creating calendars') . '</dt>';
        $output .= '<dd>' . $this->t('On the <a href=":collection">Business calendars</a> page, add a calendar with its time zone and weekly opening hours, or <a href=":import">import a preset</a> of public holidays (United States federal, England and Wales, Canada federal) and edit it.', [
          ':collection' => $collection,
          ':import' => $import,
        ]) . '</dd>';
        $output .= '<dt>' . $this->t('Holiday rules') . '</dt>';
        $output .= '<dd>' . $this->t('Each holiday is a rule: a fixed date (25 December), the nth or last weekday of a month (the fourth Thursday of November, the last Monday of May), a weekday on or before, on or after, or nearest to a date (the Monday on or before 24 May), a number of days from Western or Orthodox Easter (Good Friday is -2), or a one-off date or range. A rule can move by weekday, apply from or until a year, skip years, close the calendar or give it special hours. Holidays from lunar calendars, or announced each year, are added as one-off dates.') . '</dd>';
        $output .= '<dt>' . $this->t('Weekend observance') . '</dt>';
        $output .= '<dd>' . $this->t('Each calendar has its weekend days, Saturday and Sunday unless changed. A one-day holiday that falls on one of them can stay where it is, move to the nearest working day (with a Saturday and Sunday weekend: Saturday to Friday, Sunday to Monday), move to the next working day, or move only from the last weekend day. A substitute day that lands on another holiday moves on to the next free working day, so Christmas Day and Boxing Day at a weekend become Monday and Tuesday. The edit form previews the next twelve months as you change a rule.') . '</dd>';
        $output .= '<dt>' . $this->t('Checking from the command line') . '</dt>';
        $output .= '<dd>' . $this->t('With Drush, <code>drush business-calendar:holidays CALENDAR YEAR</code> lists a year of holidays and <code>drush business-calendar:check CALENDAR DATE</code> explains a date.') . '</dd>';
        $output .= '</dl>';
        return $output;
    }
    return NULL;
  }

}
