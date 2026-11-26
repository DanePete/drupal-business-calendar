<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Model;

/**
 * A span of wall-clock time within one day, such as 09:00 to 17:00.
 *
 * Times are minutes after midnight, so arithmetic is exact and independent of
 * time zones. The start is inclusive and the end exclusive. The end may be
 * 24:00 (1440); a range never crosses midnight. Someone open overnight enters
 * 22:00-24:00 on one day and 00:00-02:00 on the next, and the calculator
 * treats the two as one continuous period.
 */
final class TimeRange implements \Stringable, \JsonSerializable {

  /**
   * Exception code: a time is not in HH:MM form or is not a time of day.
   */
  public const ERROR_FORMAT = 1;

  /**
   * Exception code: a range ends at or before its start.
   */
  public const ERROR_REVERSED = 2;

  /**
   * Exception code: ranges are out of order, overlap or touch.
   */
  public const ERROR_OVERLAP = 3;

  /**
   * Constructs a time range.
   *
   * @param int $start
   *   Minutes after midnight, 0 to 1439.
   * @param int $end
   *   Minutes after midnight, 1 to 1440, after $start.
   *
   * @throws \InvalidArgumentException
   *   When the range is empty, reversed or outside one day. The exception
   *   code is one of the ERROR_* constants.
   */
  public function __construct(
    public readonly int $start,
    public readonly int $end,
  ) {
    if ($start < 0 || $start > 1440 || $end < 0 || $end > 1440) {
      throw new \InvalidArgumentException('Time ranges must lie between 00:00 and 24:00.', self::ERROR_FORMAT);
    }
    if ($end <= $start) {
      throw new \InvalidArgumentException(sprintf('A time range must end after it starts (%s-%s).', self::formatMinutes($start), self::formatMinutes($end)), self::ERROR_REVERSED);
    }
  }

  /**
   * Creates a range from two "HH:MM" strings; the end may be "24:00".
   *
   * @throws \InvalidArgumentException
   *   When either time is malformed or the range is empty or reversed.
   */
  public static function fromStrings(string $start, string $end): self {
    return new self(self::parseTime($start, FALSE), self::parseTime($end, TRUE));
  }

  /**
   * Creates a range from its configuration form.
   *
   * @param array<mixed> $values
   *   The range, as stored in configuration: "start" and "end" strings.
   *
   * @throws \InvalidArgumentException
   *   When the values are malformed.
   */
  public static function fromArray(array $values): self {
    if (!isset($values['start'], $values['end']) || !is_string($values['start']) || !is_string($values['end'])) {
      throw new \InvalidArgumentException('A time range needs "start" and "end" strings.', self::ERROR_FORMAT);
    }
    return self::fromStrings($values['start'], $values['end']);
  }

  /**
   * Parses a comma-separated list such as "08:00-12:00, 13:00-17:00".
   *
   * Whitespace is ignored and an empty string is an empty list. The ranges
   * must be in order and must not overlap or touch; touching ranges should be
   * entered as one.
   *
   * @return list<self>
   *   The ranges, in order.
   *
   * @throws \InvalidArgumentException
   *   When the text cannot be parsed or the ranges overlap.
   */
  public static function parseList(string $text): array {
    $ranges = array_map(static fn (array $range): self => self::fromArray($range), self::splitText($text));
    self::assertOrdered($ranges);
    return $ranges;
  }

  /**
   * Splits text such as "9:00-12:00, 13:00-17:00" into configuration arrays.
   *
   * The two times are separated by a hyphen or an en dash. Unlike
   * parseList() this never throws: it only splits and tidies (a
   * single-digit hour gains a leading zero), leaving validation to the
   * configuration constraints so that a form can show their messages. A
   * piece without a separator becomes a range with an empty end, which
   * then fails validation.
   *
   * @return list<array{start: string, end: string}>
   *   The ranges as entered.
   */
  public static function splitText(string $text): array {
    $ranges = [];
    foreach (explode(',', $text) as $part) {
      $part = preg_replace('/\s+/', '', $part) ?? '';
      if ($part === '') {
        continue;
      }
      $times = preg_split('/-|–/u', $part, 2) ?: [$part];
      $ranges[] = [
        'start' => self::padTime($times[0]),
        'end' => self::padTime($times[1] ?? ''),
      ];
    }
    return $ranges;
  }

  /**
   * Gives "9:00" a leading zero; anything else is returned unchanged.
   */
  private static function padTime(string $time): string {
    return preg_match('/^\d:\d{2}$/', $time) ? '0' . $time : $time;
  }

  /**
   * Checks that ranges are in order with a gap between each pair.
   *
   * @param list<self> $ranges
   *   The ranges.
   *
   * @throws \InvalidArgumentException
   *   When a range starts before the previous one has ended.
   */
  public static function assertOrdered(array $ranges): void {
    $previous = NULL;
    foreach ($ranges as $range) {
      if ($previous !== NULL && $range->start <= $previous->end) {
        throw new \InvalidArgumentException(sprintf('%s overlaps or touches %s; list ranges in order with a gap between them.', $range, $previous), self::ERROR_OVERLAP);
      }
      $previous = $range;
    }
  }

  /**
   * Formats a list of ranges the way parseList() reads them.
   *
   * @param list<self> $ranges
   *   The ranges.
   */
  public static function formatList(array $ranges): string {
    return implode(', ', array_map(static fn (self $range): string => $range->toString(), $ranges));
  }

  /**
   * Returns whether a minute of the day falls inside the range.
   */
  public function contains(int $minute): bool {
    return $minute >= $this->start && $minute < $this->end;
  }

  /**
   * Returns the start as "HH:MM".
   */
  public function startTime(): string {
    return self::formatMinutes($this->start);
  }

  /**
   * Returns the end as "HH:MM"; midnight at the end of the day is "24:00".
   */
  public function endTime(): string {
    return self::formatMinutes($this->end);
  }

  /**
   * Returns the configuration form of the range.
   *
   * @return array{start: string, end: string}
   *   The start and end times.
   */
  public function toArray(): array {
    return ['start' => $this->startTime(), 'end' => $this->endTime()];
  }

  /**
   * Returns the range as "HH:MM-HH:MM".
   */
  public function toString(): string {
    return $this->startTime() . '-' . $this->endTime();
  }

  /**
   * {@inheritdoc}
   */
  public function __toString(): string {
    return $this->toString();
  }

  /**
   * {@inheritdoc}
   *
   * @return array{start: string, end: string}
   *   The start and end times.
   */
  public function jsonSerialize(): array {
    return $this->toArray();
  }

  /**
   * Parses "HH:MM" into minutes after midnight.
   */
  private static function parseTime(string $time, bool $allowEndOfDay): int {
    if (!preg_match('/^(\d{2}):(\d{2})$/', $time, $matches)) {
      throw new \InvalidArgumentException(sprintf('"%s" is not a time in HH:MM format.', $time), self::ERROR_FORMAT);
    }
    $hours = (int) $matches[1];
    $minutes = (int) $matches[2];
    if ($allowEndOfDay && $hours === 24 && $minutes === 0) {
      return 1440;
    }
    if ($hours > 23 || $minutes > 59) {
      throw new \InvalidArgumentException(sprintf('"%s" is not a time of day.', $time), self::ERROR_FORMAT);
    }
    return $hours * 60 + $minutes;
  }

  /**
   * Formats minutes after midnight as "HH:MM".
   */
  private static function formatMinutes(int $minutes): string {
    return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
  }

}
