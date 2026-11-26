<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Model;

/**
 * A span of real time during which a calendar is open.
 *
 * Unlike a TimeRange, which is wall-clock minutes, an opening period is a
 * pair of instants: on the day clocks spring forward, 01:00-04:00 lasts two
 * hours. The start is inclusive and the end exclusive.
 */
final class OpeningPeriod implements \JsonSerializable {

  /**
   * Constructs an opening period.
   *
   * @param \DateTimeImmutable $start
   *   The first instant of the period, in the calendar's time zone.
   * @param \DateTimeImmutable $end
   *   The instant the period ends, in the calendar's time zone.
   * @param \Drupal\business_calendar\Model\CalendarDate $date
   *   The calendar date the period belongs to.
   */
  public function __construct(
    public readonly \DateTimeImmutable $start,
    public readonly \DateTimeImmutable $end,
    public readonly CalendarDate $date,
  ) {
    if ($end <= $start) {
      throw new \InvalidArgumentException('An opening period must end after it starts.');
    }
  }

  /**
   * Returns whether an instant falls inside the period.
   */
  public function contains(\DateTimeInterface $instant): bool {
    return $instant >= $this->start && $instant < $this->end;
  }

  /**
   * Returns the length of the period in seconds.
   */
  public function getDuration(): int {
    return $this->end->getTimestamp() - $this->start->getTimestamp();
  }

  /**
   * {@inheritdoc}
   *
   * @return array{date: string, start: string, end: string}
   *   ISO 8601 instants with offsets, and the calendar date.
   */
  public function jsonSerialize(): array {
    return [
      'date' => $this->date->toString(),
      'start' => $this->start->format(\DateTimeInterface::ATOM),
      'end' => $this->end->format(\DateTimeInterface::ATOM),
    ];
  }

}
