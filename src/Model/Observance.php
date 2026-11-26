<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Model;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * What happens when a holiday falls on a weekend day.
 *
 * The weekend is the calendar's own list of weekend days (Saturday and
 * Sunday unless configured otherwise, Friday and Saturday in much of the
 * Middle East). It is independent of the opening hours: a shop open on
 * Saturdays still has its Saturday public holidays observed on the Friday
 * under US federal rules.
 *
 * When the substitute day is already taken by another holiday (its actual
 * date, or a substitute assigned earlier), the substitute moves on in the
 * same direction to the next free working day. This is how England and Wales
 * get Christmas Day on Monday 27 and Boxing Day on Tuesday 28 when
 * 25 December is a Saturday.
 */
enum Observance: string {

  /*
   * The holiday stays on its date, even at a weekend.
   */
  case None = 'none';

  /*
   * The holiday moves to the nearer working day: with a Saturday and Sunday
   * weekend, Saturday to the Friday before and Sunday to the Monday after, as
   * US federal holidays do (5 U.S.C. 6103(b) and Executive Order 11582). On a
   * tie (a one-day weekend) it moves forward.
   */
  case Nearest = 'nearest';

  /*
   * The holiday moves forward to the next working day: Saturday and Sunday
   * both to Monday, as UK bank holidays and Canadian federal public service
   * holidays do.
   */
  case Next = 'next';

  /*
   * Only a holiday on the last weekend day moves forward; one on an earlier
   * weekend day stays. With a Saturday and Sunday weekend: Sunday to Monday,
   * Saturday not moved, as Federal Reserve Bank holidays do.
   */
  case LastDayForward = 'last_day_forward';

  /**
   * Returns the human-readable name of the policy.
   *
   * The name does not depend on the weekend:
   * RuleDescriber::describeObservance() adds where each of a calendar's
   * weekend days moves.
   */
  public function label(): TranslatableMarkup {
    return match ($this) {
      self::None => new TranslatableMarkup('Not moved'),
      self::Nearest => new TranslatableMarkup('Nearest working day'),
      self::Next => new TranslatableMarkup('Next working day'),
      self::LastDayForward => new TranslatableMarkup('Only the last weekend day moves forward'),
    };
  }

  /**
   * Returns the direction a date moves: -1 earlier, 1 later, 0 not at all.
   *
   * @param \Drupal\business_calendar\Model\CalendarDate $date
   *   The holiday's date.
   * @param list<int> $weekend
   *   The ISO weekdays of the weekend, at most six of them.
   */
  public function direction(CalendarDate $date, array $weekend = [6, 7]): int {
    return $this->shift($date->isoWeekday(), $weekend) <=> 0;
  }

  /**
   * Returns how many days a holiday on a weekday moves, before collisions.
   *
   * @param int $weekday
   *   The ISO weekday, 1 (Monday) to 7 (Sunday).
   * @param list<int> $weekend
   *   The ISO weekdays of the weekend, at most six of them.
   *
   * @return int
   *   Days to the first working day in the policy's direction: negative to
   *   move earlier, zero to stay.
   */
  public function shift(int $weekday, array $weekend = [6, 7]): int {
    if ($this === self::None || !in_array($weekday, $weekend, TRUE)) {
      return 0;
    }
    // Days to the first working day on each side.
    $back = 1;
    while (in_array((($weekday - $back - 1 + 14) % 7) + 1, $weekend, TRUE)) {
      $back++;
    }
    $forward = 1;
    while (in_array((($weekday + $forward - 1) % 7) + 1, $weekend, TRUE)) {
      $forward++;
    }
    return match ($this) {
      self::Next => $forward,
      self::Nearest => $back < $forward ? -$back : $forward,
      default => $forward <= $back ? $forward : 0,
    };
  }

}
