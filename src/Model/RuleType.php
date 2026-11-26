<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Model;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The ways a holiday rule can place its date.
 */
enum RuleType: string {

  /*
   * The same month and day every year, such as 25 December.
   */
  case Fixed = 'fixed';

  /*
   * The nth weekday of a month, such as the fourth Thursday of November.
   */
  case NthWeekday = 'nth_weekday';

  /*
   * The last weekday of a month, such as the last Monday of May.
   */
  case LastWeekday = 'last_weekday';

  /*
   * A weekday on or before, or on or after, a date, such as the Monday on or
   * before 24 May.
   */
  case RelativeWeekday = 'relative_weekday';

  /*
   * A number of days from Easter Sunday, such as Good Friday (-2).
   */
  case Easter = 'easter';

  /*
   * A one-off date or date range, such as a stocktake closure.
   */
  case Date = 'date';

  /**
   * Returns the human-readable name of the rule type.
   */
  public function label(): TranslatableMarkup {
    return match ($this) {
      self::Fixed => new TranslatableMarkup('Fixed date'),
      self::NthWeekday => new TranslatableMarkup('Nth weekday of a month'),
      self::LastWeekday => new TranslatableMarkup('Last weekday of a month'),
      self::RelativeWeekday => new TranslatableMarkup('Weekday before or after a date'),
      self::Easter => new TranslatableMarkup('Days from Easter'),
      self::Date => new TranslatableMarkup('One-off date'),
    };
  }

  /**
   * Returns whether the rule repeats every year.
   */
  public function isRecurring(): bool {
    return $this !== self::Date;
  }

}
