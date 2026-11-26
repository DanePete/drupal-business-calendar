<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Model;

/**
 * One occurrence of a holiday or closure in a particular year.
 *
 * A holiday has an actual date (when it falls) and an observed date (the day
 * off, after weekend observance and collisions). They differ only when the
 * holiday was moved. The observed date can fall in a different year: New
 * Year's Day 2028 is a Saturday and US federal employees observe it on Friday
 * 31 December 2027. It is still New Year's Day 2028, and is returned for 2028.
 *
 * Most holidays close the calendar for the whole day. A holiday with special
 * hours instead opens for those hours only, such as a short Christmas Eve.
 */
final class Holiday implements \JsonSerializable {

  /**
   * Constructs a holiday occurrence.
   *
   * @param string $ruleId
   *   The machine name of the rule that produced it. Holidays added by an
   *   event subscriber use an ID of the subscriber's choosing.
   * @param string $label
   *   The holiday's name, such as "Christmas Day".
   * @param \Drupal\business_calendar\Model\CalendarDate $date
   *   The actual date.
   * @param \Drupal\business_calendar\Model\CalendarDate|null $observedDate
   *   The observed date; NULL when it is the actual date.
   * @param bool $includesActualDate
   *   Whether the actual date is also affected when the holiday is moved. A
   *   shop that opens on Saturdays and observes a Saturday holiday on the
   *   Friday may still close on the Saturday itself.
   * @param list<\Drupal\business_calendar\Model\TimeRange> $hours
   *   Special opening hours for the affected dates. Empty means closed.
   */
  public function __construct(
    public readonly string $ruleId,
    public readonly string $label,
    public readonly CalendarDate $date,
    public readonly ?CalendarDate $observedDate = NULL,
    public readonly bool $includesActualDate = TRUE,
    public readonly array $hours = [],
  ) {
    foreach ($hours as $range) {
      if (!$range instanceof TimeRange) {
        throw new \InvalidArgumentException('Holiday hours must be TimeRange objects.');
      }
    }
    TimeRange::assertOrdered($hours);
  }

  /**
   * Returns the date the holiday is observed on.
   */
  public function getObservedDate(): CalendarDate {
    return $this->observedDate ?? $this->date;
  }

  /**
   * Returns whether observance moved the holiday off its actual date.
   */
  public function isMoved(): bool {
    return $this->observedDate !== NULL && !$this->observedDate->equals($this->date);
  }

  /**
   * Returns whether the holiday closes the calendar for the whole day.
   */
  public function isClosure(): bool {
    return $this->hours === [];
  }

  /**
   * Returns the dates the holiday closes or shortens, in order.
   *
   * @return list<\Drupal\business_calendar\Model\CalendarDate>
   *   The observed date, and the actual date when the holiday was moved and
   *   includes it.
   */
  public function getAffectedDates(): array {
    if (!$this->isMoved()) {
      return [$this->date];
    }
    $dates = [$this->getObservedDate()];
    if ($this->includesActualDate) {
      $dates[] = $this->date;
      usort($dates, static fn (CalendarDate $a, CalendarDate $b): int => $a->compareTo($b));
    }
    return $dates;
  }

  /**
   * Returns whether the holiday closes or shortens a date.
   */
  public function affects(CalendarDate $date): bool {
    foreach ($this->getAffectedDates() as $affected) {
      if ($affected->equals($date)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Orders holidays by observed date, then actual date.
   *
   * Use with usort(), which is stable, so holidays on the same dates keep
   * their order.
   */
  public static function compare(Holiday $a, Holiday $b): int {
    return $a->getObservedDate()->compareTo($b->getObservedDate()) ?: $a->date->compareTo($b->date);
  }

  /**
   * Returns a copy observed on another date.
   */
  public function withObservedDate(CalendarDate $observedDate): self {
    return new self($this->ruleId, $this->label, $this->date, $observedDate->equals($this->date) ? NULL : $observedDate, $this->includesActualDate, $this->hours);
  }

  /**
   * {@inheritdoc}
   *
   * @return array{rule: string, label: string, date: string, observed: string, moved: bool, closed: bool, hours: list<array{start: string, end: string}>}
   *   A plain representation, for JSON and Drush output.
   */
  public function jsonSerialize(): array {
    return [
      'rule' => $this->ruleId,
      'label' => $this->label,
      'date' => $this->date->toString(),
      'observed' => $this->getObservedDate()->toString(),
      'moved' => $this->isMoved(),
      'closed' => $this->isClosure(),
      'hours' => array_map(static fn (TimeRange $range): array => $range->toArray(), $this->hours),
    ];
  }

}
