<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Unit;

use Drupal\business_calendar\Model\TimeRange;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests wall-clock time ranges and their parsing.
 */
#[CoversClass(TimeRange::class)]
#[Group('business_calendar')]
final class TimeRangeTest extends UnitTestCase {

  /**
   * Valid lists parse and format back the same way.
   */
  public function testParseList(): void {
    $ranges = TimeRange::parseList(' 8:00-12:00 , 13:00 – 17:30 ');
    $this->assertCount(2, $ranges);
    $this->assertSame(480, $ranges[0]->start);
    $this->assertSame(720, $ranges[0]->end);
    $this->assertSame('08:00-12:00, 13:00-17:30', TimeRange::formatList($ranges));
    $this->assertSame([], TimeRange::parseList(''));
    $this->assertSame([], TimeRange::parseList('   '));
    $all_day = TimeRange::parseList('00:00-24:00');
    $this->assertSame(0, $all_day[0]->start);
    $this->assertSame(1440, $all_day[0]->end);
    $this->assertSame('24:00', $all_day[0]->endTime());
    $this->assertSame('09:00-17:00', (string) TimeRange::parseList('9:00 – 17:00')[0]);
  }

  /**
   * Malformed lists fail with an error code a form can translate.
   */
  #[DataProvider('providerInvalidLists')]
  public function testInvalidLists(string $text, int $code): void {
    try {
      TimeRange::parseList($text);
      $this->fail("'$text' must not parse.");
    }
    catch (\InvalidArgumentException $e) {
      $this->assertSame($code, $e->getCode(), $e->getMessage());
    }
  }

  /**
   * Bad input and the error code it must produce.
   *
   * @return array<string, array{string, int}>
   *   Test cases.
   */
  public static function providerInvalidLists(): array {
    return [
      'hours only' => ['9-17', TimeRange::ERROR_FORMAT],
      'one time' => ['09:00', TimeRange::ERROR_FORMAT],
      '24:00 can only end a range' => ['24:00-24:00', TimeRange::ERROR_FORMAT],
      'minute 60' => ['09:60-17:00', TimeRange::ERROR_FORMAT],
      'hour 25' => ['09:00-25:00', TimeRange::ERROR_FORMAT],
      '24:30' => ['09:00-24:30', TimeRange::ERROR_FORMAT],
      'reversed' => ['17:00-09:00', TimeRange::ERROR_REVERSED],
      'empty range' => ['09:00-09:00', TimeRange::ERROR_REVERSED],
      'overlap' => ['09:00-13:00, 12:00-17:00', TimeRange::ERROR_OVERLAP],
      'touching' => ['09:00-12:00, 12:00-17:00', TimeRange::ERROR_OVERLAP],
      'out of order' => ['13:00-17:00, 09:00-12:00', TimeRange::ERROR_OVERLAP],
      'letters' => ['nine-five', TimeRange::ERROR_FORMAT],
      'an English word as separator' => ['09:00 to 17:00', TimeRange::ERROR_FORMAT],
    ];
  }

  /**
   * Splitting text never throws; validation is left to the constraints.
   */
  public function testSplitText(): void {
    $this->assertSame([
      ['start' => '09:00', 'end' => '12:00'],
      ['start' => '13:00', 'end' => '17:00'],
    ], TimeRange::splitText('9:00-12:00,, 13:00 - 17:00'));
    $this->assertSame([['start' => 'nonsense', 'end' => '']], TimeRange::splitText('nonsense'));
    $this->assertSame([], TimeRange::splitText(''));
  }

  /**
   * The start is inclusive and the end exclusive.
   */
  public function testContains(): void {
    $range = TimeRange::fromStrings('09:00', '17:00');
    $this->assertFalse($range->contains(539));
    $this->assertTrue($range->contains(540));
    $this->assertTrue($range->contains(1019));
    $this->assertFalse($range->contains(1020));
  }

  /**
   * Arrays round-trip, and incomplete arrays are refused.
   */
  public function testArrays(): void {
    $range = TimeRange::fromArray(['start' => '22:00', 'end' => '24:00']);
    $this->assertSame(['start' => '22:00', 'end' => '24:00'], $range->toArray());
    $this->assertSame('{"start":"22:00","end":"24:00"}', json_encode($range));
    $this->expectException(\InvalidArgumentException::class);
    TimeRange::fromArray(['start' => '22:00']);
  }

  /**
   * Out-of-day minutes are refused by the constructor.
   */
  public function testConstructorBounds(): void {
    $this->expectException(\InvalidArgumentException::class);
    new TimeRange(-1, 60);
  }

}
