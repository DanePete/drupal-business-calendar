<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Unit;

use Drupal\business_calendar\Event\HolidaysAlterEvent;
use Drupal\business_calendar\BusinessCalendarInterface;
use Drupal\business_calendar\Model\CalendarDate;
use Drupal\business_calendar\Model\Holiday;
use Drupal\business_calendar\Model\TimeRange;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the holiday value object and the alter event's guards.
 */
#[CoversClass(Holiday::class)]
#[CoversClass(HolidaysAlterEvent::class)]
#[Group('business_calendar')]
final class HolidayTest extends UnitTestCase {

  /**
   * Affected dates depend on whether the actual date is included.
   */
  public function testAffectedDates(): void {
    $date = CalendarDate::fromString('2026-07-04');
    $observed = CalendarDate::fromString('2026-07-03');
    $both = new Holiday('independence_day', 'Independence Day', $date, $observed);
    $this->assertTrue($both->isMoved());
    $this->assertSame(['2026-07-03', '2026-07-04'], array_map('strval', $both->getAffectedDates()));
    $this->assertTrue($both->affects($date));
    $this->assertTrue($both->affects($observed));
    $this->assertFalse($both->affects(CalendarDate::fromString('2026-07-05')));

    $observed_only = new Holiday('independence_day', 'Independence Day', $date, $observed, FALSE);
    $this->assertSame(['2026-07-03'], array_map('strval', $observed_only->getAffectedDates()));
    $this->assertFalse($observed_only->affects($date));

    $unmoved = new Holiday('x', 'X', $date, $date);
    $this->assertFalse($unmoved->isMoved());
    $this->assertSame(['2026-07-04'], array_map('strval', $unmoved->getAffectedDates()));
    $this->assertTrue($unmoved->withObservedDate($observed)->isMoved());
    $this->assertNull($unmoved->withObservedDate($date)->observedDate);
  }

  /**
   * The JSON form carries everything a consumer needs.
   */
  public function testJson(): void {
    $holiday = new Holiday('christmas_eve', 'Christmas Eve', CalendarDate::fromString('2026-12-24'), NULL, TRUE, [TimeRange::fromStrings('09:00', '12:00')]);
    $this->assertSame([
      'rule' => 'christmas_eve',
      'label' => 'Christmas Eve',
      'date' => '2026-12-24',
      'observed' => '2026-12-24',
      'moved' => FALSE,
      'closed' => FALSE,
      'hours' => [['start' => '09:00', 'end' => '12:00']],
    ], $holiday->jsonSerialize());
  }

  /**
   * Hours must be TimeRange objects, in order.
   */
  public function testHoursValidated(): void {
    $this->expectException(\InvalidArgumentException::class);
    new Holiday('x', 'X', CalendarDate::fromString('2026-12-24'), NULL, TRUE, [
      TimeRange::fromStrings('13:00', '14:00'),
      TimeRange::fromStrings('09:00', '12:00'),
    ]);
  }

  /**
   * The event keeps its list ordered and refuses holidays from other years.
   */
  public function testAlterEvent(): void {
    $calendar = $this->createStub(BusinessCalendarInterface::class);
    $event = new HolidaysAlterEvent($calendar, 2026, [new Holiday('b', 'B', CalendarDate::fromString('2026-06-01'))]);
    $event->addHoliday(new Holiday('a', 'A', CalendarDate::fromString('2026-03-01')));
    $this->assertSame(['a', 'b'], array_map(static fn (Holiday $h): string => $h->ruleId, $event->getHolidays()));
    $event->removeHolidays('a');
    $this->assertSame(['b'], array_map(static fn (Holiday $h): string => $h->ruleId, $event->getHolidays()));
    $this->assertSame(2026, $event->getYear());
    $this->assertSame($calendar, $event->getCalendar());
    // Observed in another year is fine; dated in another year is not.
    $event->addHoliday(new Holiday('ny', 'NY', CalendarDate::fromString('2026-01-01'), CalendarDate::fromString('2025-12-31')));
    $this->expectException(\InvalidArgumentException::class);
    $event->addHoliday(new Holiday('c', 'C', CalendarDate::fromString('2027-01-01')));
  }

  /**
   * Replacing the list refuses anything that is not a Holiday.
   */
  public function testAlterEventRejectsOtherValues(): void {
    $event = new HolidaysAlterEvent($this->createStub(BusinessCalendarInterface::class), 2026, []);
    $this->expectException(\InvalidArgumentException::class);
    // @phpstan-ignore argument.type
    $event->setHolidays(['2026-01-01']);
  }

}
