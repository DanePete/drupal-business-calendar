<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Model;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * How a relative-weekday rule finds its weekday from a date.
 */
enum WeekdayRelation: string {

  /*
   * The weekday on the date or the first one after it.
   */
  case OnOrAfter = 'on_or_after';

  /*
   * The weekday on the date or the last one before it.
   */
  case OnOrBefore = 'on_or_before';

  /*
   * The weekday nearest the date, at most three days away, such as a New
   * Zealand anniversary day on the Monday nearest 22 January.
   */
  case Nearest = 'nearest';

  /**
   * Returns the human-readable name of the relation.
   */
  public function label(): TranslatableMarkup {
    return match ($this) {
      self::OnOrAfter => new TranslatableMarkup('on or after'),
      self::OnOrBefore => new TranslatableMarkup('on or before'),
      self::Nearest => new TranslatableMarkup('nearest to'),
    };
  }

}
