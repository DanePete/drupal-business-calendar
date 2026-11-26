<?php

declare(strict_types=1);

namespace Drupal\business_calendar;

/**
 * The time zone identifiers a calendar accepts.
 *
 * Any name in PHP's time zone database is accepted, including backward-
 * compatible links such as Europe/Kiev. tzdata renames zones from time to
 * time, and a calendar saved under the old name must keep working after a PHP
 * or operating system update. Offsets and abbreviations such as +02:00 or CET
 * are refused: a calendar needs a named zone so that DST changes are known.
 */
final class TimezoneIdentifiers {

  /**
   * Returns every accepted identifier.
   *
   * @return list<string>
   *   Canonical names and backward-compatible links.
   */
  public static function all(): array {
    return \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC);
  }

  /**
   * Returns whether an identifier is accepted.
   */
  public static function isValid(string $identifier): bool {
    return in_array($identifier, self::all(), TRUE);
  }

  /**
   * Returns whether an identifier is a current, canonical name.
   *
   * A backward-compatible link still works; the status report suggests
   * moving to the current name.
   */
  public static function isCanonical(string $identifier): bool {
    return in_array($identifier, \DateTimeZone::listIdentifiers(), TRUE);
  }

}
