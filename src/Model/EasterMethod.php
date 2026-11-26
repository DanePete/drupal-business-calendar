<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Model;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Which Easter an Easter-relative rule counts from.
 */
enum EasterMethod: string {

  /*
   * Western Easter: the Gregorian computus used by Catholic and Protestant
   * churches and by most civil calendars.
   */
  case Western = 'western';

  /*
   * Orthodox Easter: the Julian computus, expressed as a Gregorian date.
   */
  case Orthodox = 'orthodox';

  /**
   * Returns the human-readable name of the method.
   */
  public function label(): TranslatableMarkup {
    return match ($this) {
      self::Western => new TranslatableMarkup('Western (Gregorian)'),
      self::Orthodox => new TranslatableMarkup('Orthodox (Julian)'),
    };
  }

}
