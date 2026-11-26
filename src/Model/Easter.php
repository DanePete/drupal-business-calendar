<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Model;

/**
 * Computes the date of Easter Sunday.
 *
 * PHP's easter_date() and easter_days() need the optional calendar extension,
 * which many hosts lack, so the computus is implemented here. Both methods
 * are exact integer algorithms from Jean Meeus, "Astronomical Algorithms"
 * (2nd edition, 1998), chapter 8. The Western result is checked against the
 * Royal Observatory of Belgium's table for every year from 1583 to 3000.
 */
final class Easter {

  /**
   * The first year of the Gregorian calendar's Easter tables.
   */
  public const FIRST_YEAR = 1583;

  /**
   * Returns Easter Sunday for a year.
   *
   * @param int $year
   *   A year from 1583 to 9999.
   * @param \Drupal\business_calendar\Model\EasterMethod $method
   *   Western or Orthodox Easter. Orthodox Easter is returned as a Gregorian
   *   date.
   *
   * @throws \OutOfRangeException
   *   When the year is before the Gregorian reform or after 9999.
   */
  public static function sunday(int $year, EasterMethod $method = EasterMethod::Western): CalendarDate {
    if ($year < self::FIRST_YEAR || $year > 9999) {
      throw new \OutOfRangeException(sprintf('Easter is computed for the years %d to 9999, not %d.', self::FIRST_YEAR, $year));
    }
    return $method === EasterMethod::Western ? self::gregorian($year) : self::julian($year);
  }

  /**
   * The anonymous Gregorian algorithm (Meeus/Jones/Butcher).
   */
  private static function gregorian(int $year): CalendarDate {
    $a = $year % 19;
    $b = intdiv($year, 100);
    $c = $year % 100;
    $d = intdiv($b, 4);
    $e = $b % 4;
    $f = intdiv($b + 8, 25);
    $g = intdiv($b - $f + 1, 3);
    $h = (19 * $a + $b - $d - $g + 15) % 30;
    $i = intdiv($c, 4);
    $k = $c % 4;
    $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
    $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $month = intdiv($h + $l - 7 * $m + 114, 31);
    $day = (($h + $l - 7 * $m + 114) % 31) + 1;
    return CalendarDate::create($year, $month, $day);
  }

  /**
   * Meeus' Julian algorithm, converted to the Gregorian calendar.
   */
  private static function julian(int $year): CalendarDate {
    $a = $year % 4;
    $b = $year % 7;
    $c = $year % 19;
    $d = (19 * $c + 15) % 30;
    $e = (2 * $a + 4 * $b - $d + 34) % 7;
    $month = intdiv($d + $e + 114, 31);
    $day = (($d + $e + 114) % 31) + 1;
    // The Julian calendar falls one day further behind at each century year
    // the Gregorian calendar does not treat as a leap year: 10 days in 1583,
    // 13 days from 1900 to 2099. Julian Easter (22 March to 25 April, Julian)
    // always comes after that year's extra Julian leap day, so the year's
    // offset converts it.
    $offset = intdiv($year, 100) - intdiv($year, 400) - 2;
    return CalendarDate::create($year, $month, $day)->addDays($offset);
  }

}
