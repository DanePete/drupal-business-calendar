<?php

declare(strict_types=1);

namespace Drupal\business_calendar;

use Drupal\business_calendar\Engine\HolidayResolver;
use Drupal\business_calendar\Engine\YearSchedule;
use Drupal\business_calendar\Event\HolidayRulesAlterEvent;
use Drupal\business_calendar\Event\HolidaysAlterEvent;
use Drupal\business_calendar\Exception\DateOutOfRangeException;
use Drupal\business_calendar\Exception\NoBusinessDayException;
use Drupal\business_calendar\Exception\SpanTooLargeException;
use Drupal\business_calendar\Exception\UnknownCalendarException;
use Drupal\business_calendar\Model\CalendarDate;
use Drupal\business_calendar\Model\Holiday;
use Drupal\business_calendar\Model\HolidayRule;
use Drupal\business_calendar\Model\OpeningPeriod;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Cache\MemoryCache\MemoryCacheInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Computes business days, holidays and opening times, with caching.
 *
 * Two kinds of cached item exist per calendar and year: the holidays whose
 * actual date is in the year (after the alter events), and the year's
 * schedule, built from the holidays of that year and its neighbors because
 * observance can move a holiday across New Year. Cache IDs include a hash of
 * the calendar's settings and the interface language, so a form preview of
 * unsaved changes never shares results with the saved calendar, and items
 * carry the calendar's cache tags so that saving it invalidates them.
 *
 * Only years near today are written to the persistent bin; others are kept
 * for the current process only, so a call over centuries cannot fill the
 * database. The in-memory copies are re-checked against the persistent bin
 * after a minute, so a long-running process (a queue worker, a Drush loop)
 * sees calendars saved by other processes.
 */
class BusinessCalendarCalculator implements BusinessCalendarCalculatorInterface {

  /**
   * Bumped when the cached data structures change shape.
   */
  private const CACHE_VERSION = 2;

  /**
   * How long persisted years live, so unused preview entries get collected.
   */
  private const CACHE_LIFETIME = 2592000;

  /**
   * Seconds an in-memory year is trusted before the bin is checked again.
   */
  private const MEMORY_LIFETIME = 60;

  /**
   * Years before and after the current year that are persisted.
   */
  private const PERSIST_YEARS_BEFORE = 10;

  /**
   * Years after the current year that are persisted.
   */
  private const PERSIST_YEARS_AFTER = 30;

  /**
   * Closed years in a row after which a search for a business day gives up.
   */
  private const MAX_EMPTY_YEARS = 10;

  /**
   * How far nextOpening() and nextClosing() look ahead, in days.
   */
  private const SEARCH_DAYS = 3660;

  /**
   * Constructs the calculator.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Loads calendars by machine name.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache
   *   The persistent 'business_calendar' bin.
   * @param \Drupal\Core\Cache\MemoryCache\MemoryCacheInterface $memoryCache
   *   The in-memory 'business_calendar_memory' bin, cleared by tag
   *   invalidation within the process.
   * @param \Psr\EventDispatcher\EventDispatcherInterface $eventDispatcher
   *   Dispatches the alter events.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   Supplies the current time for today() and cache lifetimes.
   * @param \Drupal\Core\Language\LanguageManagerInterface $languageManager
   *   Supplies the interface language, which labels added by subscribers can
   *   depend on.
   */
  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    #[Autowire(service: 'cache.business_calendar')]
    protected CacheBackendInterface $cache,
    #[Autowire(service: 'cache.business_calendar_memory')]
    protected MemoryCacheInterface $memoryCache,
    protected EventDispatcherInterface $eventDispatcher,
    protected TimeInterface $time,
    protected LanguageManagerInterface $languageManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function isBusinessDay(BusinessCalendarInterface|string $calendar, CalendarDate|\DateTimeInterface $day): bool {
    $calendar = $this->calendar($calendar);
    $date = $this->date($calendar, $day);
    $schedule = $this->schedule($calendar, $date->year);
    return $schedule->isBusinessDayAt($schedule->indexOf($date));
  }

  /**
   * {@inheritdoc}
   */
  public function isOpenAt(BusinessCalendarInterface|string $calendar, \DateTimeInterface $instant): bool {
    $calendar = $this->calendar($calendar);
    foreach ($this->periodsOn($calendar, $this->date($calendar, $instant)) as $period) {
      if ($period->contains($instant)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function nextBusinessDay(BusinessCalendarInterface|string $calendar, CalendarDate|\DateTimeInterface $day, bool $includeStart = FALSE): CalendarDate {
    $calendar = $this->calendar($calendar);
    return $this->step($calendar, $this->date($calendar, $day), $includeStart ? 0 : 1, 1);
  }

  /**
   * {@inheritdoc}
   */
  public function previousBusinessDay(BusinessCalendarInterface|string $calendar, CalendarDate|\DateTimeInterface $day, bool $includeStart = FALSE): CalendarDate {
    $calendar = $this->calendar($calendar);
    return $this->step($calendar, $this->date($calendar, $day), $includeStart ? 0 : 1, -1);
  }

  /**
   * {@inheritdoc}
   */
  public function addBusinessDays(BusinessCalendarInterface|string $calendar, CalendarDate|\DateTimeInterface $day, int $days): CalendarDate {
    $calendar = $this->calendar($calendar);
    $date = $this->date($calendar, $day);
    if ($days === 0) {
      return $date;
    }
    if ($days > self::MAX_BUSINESS_DAYS || $days < -self::MAX_BUSINESS_DAYS) {
      throw new SpanTooLargeException(sprintf('Business calendars add at most %d business days at a time, not %d.', self::MAX_BUSINESS_DAYS, $days));
    }
    $direction = $days > 0 ? 1 : -1;
    $remaining = abs($days);
    $year = $date->year;
    // The start day itself never counts.
    $schedule = $this->schedule($calendar, $year);
    $start = $schedule->indexOf($date) + $direction;
    $emptyYears = 0;
    while (TRUE) {
      $available = $direction > 0 ? $schedule->countBetween($start, $schedule->getLength() - 1) : $schedule->countBetween(0, $start);
      if ($available >= $remaining) {
        $index = $schedule->findNth($start, $remaining, $direction);
        assert($index !== NULL);
        return $schedule->dateAt($index);
      }
      $remaining -= $available;
      $emptyYears = $schedule->count() === 0 ? $emptyYears + 1 : 0;
      if ($emptyYears >= self::MAX_EMPTY_YEARS) {
        throw new NoBusinessDayException(sprintf('Business calendar "%s" has no business days for %d years in a row.', $calendar->id(), self::MAX_EMPTY_YEARS));
      }
      $year += $direction;
      $schedule = $this->schedule($calendar, $year);
      $start = $direction > 0 ? 0 : $schedule->getLength() - 1;
    }
  }

  /**
   * {@inheritdoc}
   */
  public function businessDaysBetween(BusinessCalendarInterface|string $calendar, CalendarDate|\DateTimeInterface $from, CalendarDate|\DateTimeInterface $to): int {
    $calendar = $this->calendar($calendar);
    $from = $this->date($calendar, $from);
    $to = $this->date($calendar, $to);
    $this->assertSpan($from, $to);
    $order = $from->compareTo($to);
    if ($order === 0) {
      return 0;
    }
    // Later: (from, to]. Earlier: [to, from), negated. Counting from the
    // day numbers avoids stepping past 9999-12-31.
    return $order < 0
      ? $this->countInclusive($calendar, $from->toDayNumber() + 1, $to->toDayNumber())
      : -$this->countInclusive($calendar, $to->toDayNumber(), $from->toDayNumber() - 1);
  }

  /**
   * {@inheritdoc}
   */
  public function holidaysForYear(BusinessCalendarInterface|string $calendar, int $year): array {
    $calendar = $this->calendar($calendar);
    $this->assertYear($year);
    return $this->holidays($calendar, $year);
  }

  /**
   * {@inheritdoc}
   */
  public function holidaysBetween(BusinessCalendarInterface|string $calendar, CalendarDate|\DateTimeInterface $from, CalendarDate|\DateTimeInterface $to): array {
    $calendar = $this->calendar($calendar);
    $from = $this->date($calendar, $from);
    $to = $this->date($calendar, $to);
    if ($to->isBefore($from)) {
      [$from, $to] = [$to, $from];
    }
    $this->assertSpan($from, $to);
    $found = [];
    for ($year = max(HolidayRule::MIN_YEAR, $from->year - 1); $year <= min(HolidayRule::MAX_YEAR, $to->year + 1); $year++) {
      foreach ($this->holidays($calendar, $year) as $holiday) {
        foreach ($holiday->getAffectedDates() as $date) {
          if (!$date->isBefore($from) && !$date->isAfter($to)) {
            $found[] = $holiday;
            break;
          }
        }
      }
    }
    usort($found, [Holiday::class, 'compare']);
    return $found;
  }

  /**
   * {@inheritdoc}
   */
  public function holidaysOn(BusinessCalendarInterface|string $calendar, CalendarDate|\DateTimeInterface $day): array {
    $calendar = $this->calendar($calendar);
    $date = $this->date($calendar, $day);
    $schedule = $this->schedule($calendar, $date->year);
    return $schedule->holidaysAt($schedule->indexOf($date));
  }

  /**
   * {@inheritdoc}
   */
  public function openingHours(BusinessCalendarInterface|string $calendar, CalendarDate|\DateTimeInterface $day): array {
    $calendar = $this->calendar($calendar);
    $date = $this->date($calendar, $day);
    $schedule = $this->schedule($calendar, $date->year);
    return $schedule->hoursAt($schedule->indexOf($date));
  }

  /**
   * {@inheritdoc}
   */
  public function openingPeriods(BusinessCalendarInterface|string $calendar, CalendarDate|\DateTimeInterface $day): array {
    $calendar = $this->calendar($calendar);
    return $this->periodsOn($calendar, $this->date($calendar, $day));
  }

  /**
   * {@inheritdoc}
   */
  public function nextOpening(BusinessCalendarInterface|string $calendar, \DateTimeInterface $after): ?\DateTimeImmutable {
    $calendar = $this->calendar($calendar);
    $timezone = $calendar->getTimezone();
    foreach ($this->mergedPeriods($calendar, $after) as [$startDate, $startMinute]) {
      $start = $startDate->atMinutes($timezone, $startMinute);
      if ($start > $after) {
        return $start;
      }
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function nextClosing(BusinessCalendarInterface|string $calendar, \DateTimeInterface $after): ?\DateTimeImmutable {
    $calendar = $this->calendar($calendar);
    $timezone = $calendar->getTimezone();
    foreach ($this->mergedPeriods($calendar, $after) as [, , $endDate, $endMinute]) {
      if ($endDate === NULL) {
        // Open to the end of the search: no closing within it.
        return NULL;
      }
      $end = $endDate->atMinutes($timezone, $endMinute);
      if ($end > $after) {
        return $end;
      }
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function today(BusinessCalendarInterface|string $calendar): CalendarDate {
    $calendar = $this->calendar($calendar);
    $now = (new \DateTimeImmutable('@' . $this->time->getCurrentTime()))->setTimezone($calendar->getTimezone());
    return CalendarDate::fromDateTime($now);
  }

  /**
   * Resolves a calendar argument to an entity.
   *
   * @throws \Drupal\business_calendar\Exception\UnknownCalendarException
   *   When no calendar has the machine name.
   */
  protected function calendar(BusinessCalendarInterface|string $calendar): BusinessCalendarInterface {
    if ($calendar instanceof BusinessCalendarInterface) {
      return $calendar;
    }
    $entity = $this->entityTypeManager->getStorage('business_calendar')->load($calendar);
    if (!$entity instanceof BusinessCalendarInterface) {
      throw new UnknownCalendarException(sprintf('There is no business calendar "%s".', $calendar));
    }
    return $entity;
  }

  /**
   * Resolves a day argument to a date in the calendar's time zone.
   *
   * @throws \Drupal\business_calendar\Exception\DateOutOfRangeException
   *   When the date is outside the supported years.
   */
  protected function date(BusinessCalendarInterface $calendar, CalendarDate|\DateTimeInterface $day): CalendarDate {
    if ($day instanceof CalendarDate) {
      $date = $day;
    }
    else {
      try {
        $date = CalendarDate::fromDateTime($day, $calendar->getTimezone());
      }
      catch (\InvalidArgumentException $e) {
        throw new DateOutOfRangeException($e->getMessage(), 0, $e);
      }
    }
    $this->assertYear($date->year);
    return $date;
  }

  /**
   * Checks that a year is within the supported range.
   *
   * @throws \Drupal\business_calendar\Exception\DateOutOfRangeException
   *   When it is not.
   */
  protected function assertYear(int $year): void {
    if ($year < HolidayRule::MIN_YEAR || $year > HolidayRule::MAX_YEAR) {
      throw new DateOutOfRangeException(sprintf('Business calendars support the years %d to %d, not %d.', HolidayRule::MIN_YEAR, HolidayRule::MAX_YEAR, $year));
    }
  }

  /**
   * Checks that two dates are at most MAX_SPAN_YEARS apart.
   *
   * @throws \Drupal\business_calendar\Exception\SpanTooLargeException
   *   When they are further apart.
   */
  protected function assertSpan(CalendarDate $from, CalendarDate $to): void {
    if (abs($from->daysUntil($to)) > self::MAX_SPAN_YEARS * 366) {
      throw new SpanTooLargeException(sprintf('Business calendars count across at most %d years, not from %s to %s.', self::MAX_SPAN_YEARS, $from, $to));
    }
  }

  /**
   * Walks to the nearest business day in one direction.
   *
   * @param \Drupal\business_calendar\BusinessCalendarInterface $calendar
   *   The calendar.
   * @param \Drupal\business_calendar\Model\CalendarDate $date
   *   The day to start from.
   * @param int $skip
   *   One to start at the next day, zero to consider $date itself.
   * @param int $direction
   *   One to move forward, minus one to move back.
   */
  protected function step(BusinessCalendarInterface $calendar, CalendarDate $date, int $skip, int $direction): CalendarDate {
    $year = $date->year;
    $schedule = $this->schedule($calendar, $year);
    $start = $schedule->indexOf($date) + $skip * $direction;
    for ($empty = 0; $empty < self::MAX_EMPTY_YEARS;) {
      $index = $schedule->findNth($start, 1, $direction);
      if ($index !== NULL) {
        return $schedule->dateAt($index);
      }
      // Only a year with no business days at all counts towards giving up;
      // the year the search started in may just have run out.
      $empty = $schedule->count() === 0 ? $empty + 1 : 0;
      $year += $direction;
      $schedule = $this->schedule($calendar, $year);
      $start = $direction > 0 ? 0 : $schedule->getLength() - 1;
    }
    throw new NoBusinessDayException(sprintf('Business calendar "%s" has no business days for %d years in a row.', $calendar->id(), self::MAX_EMPTY_YEARS));
  }

  /**
   * Counts business days between two day numbers, both included.
   */
  protected function countInclusive(BusinessCalendarInterface $calendar, int $first, int $last): int {
    $from = CalendarDate::fromDayNumber($first);
    $to = CalendarDate::fromDayNumber($last);
    $count = 0;
    for ($year = $from->year; $year <= $to->year; $year++) {
      $schedule = $this->schedule($calendar, $year);
      $start = $year === $from->year ? $schedule->indexOf($from) : 0;
      $end = $year === $to->year ? $schedule->indexOf($to) : $schedule->getLength() - 1;
      $count += $schedule->countBetween($start, $end);
    }
    return $count;
  }

  /**
   * Builds the opening periods of one date.
   *
   * @return list<\Drupal\business_calendar\Model\OpeningPeriod>
   *   The periods, in order.
   */
  protected function periodsOn(BusinessCalendarInterface $calendar, CalendarDate $date): array {
    $timezone = $calendar->getTimezone();
    $schedule = $this->schedule($calendar, $date->year);
    $periods = [];
    foreach ($schedule->hoursAt($schedule->indexOf($date)) as $range) {
      $start = $date->atMinutes($timezone, $range->start);
      $end = $date->atMinutes($timezone, $range->end);
      // Hours wholly inside a spring-forward gap have no real time in them.
      if ($end > $start) {
        $periods[] = new OpeningPeriod($start, $end, $date);
      }
    }
    return $periods;
  }

  /**
   * Yields opening periods from the day before an instant on, merged.
   *
   * Periods that touch at midnight are merged, so an overnight opening is one
   * period. Periods are yielded as wall-clock positions (date and minute of
   * the start, date and minute of the end) and turned into instants only by
   * the caller, so walking a calendar that is always open, or never open,
   * costs a schedule lookup per day rather than two time zone conversions.
   * Years without a business day, and years open around the clock, are
   * skipped whole.
   *
   * @return \Generator<int, array{0: \Drupal\business_calendar\Model\CalendarDate, 1: int, 2: \Drupal\business_calendar\Model\CalendarDate|null, 3: int}>
   *   Start date and minute, end date and minute, of each merged period. The
   *   end date is NULL for a period still open when the ten-year search
   *   stops: its start is known, its end is not.
   */
  protected function mergedPeriods(BusinessCalendarInterface $calendar, \DateTimeInterface $after): \Generator {
    $date = $this->date($calendar, $after);
    // Start a day early so a period running past midnight into $after's day
    // is merged with its beginning.
    if ($date->year > HolidayRule::MIN_YEAR || $date->dayOfYear() > 1) {
      $date = $date->addDays(-1);
    }
    $current = NULL;
    $searched = 0;
    $last = FALSE;
    $schedule = NULL;
    while ($searched < self::SEARCH_DAYS) {
      if ($schedule === NULL || $schedule->year !== $date->year) {
        $schedule = $this->schedule($calendar, $date->year);
      }
      $index = $schedule->indexOf($date);
      if ($schedule->count() === 0 && $current === NULL) {
        // A closed year: jump to its end.
        $skip = $schedule->getLength() - 1 - $index;
        $searched += $skip;
        $date = $date->addDays($skip);
      }
      elseif ($current !== NULL && $current[3] === 1440 && $current[2]->addDays(1)->equals($date) && $schedule->isOpenAroundTheClock()) {
        // The running period carries on through a year open around the
        // clock: extend it to the year's last day.
        $skip = $schedule->getLength() - 1 - $index;
        $searched += $skip;
        $date = $date->addDays($skip);
        $current[2] = $date;
      }
      else {
        foreach ($schedule->hoursAt($index) as $range) {
          if ($current !== NULL && $range->start === 0 && $current[3] === 1440 && $current[2]->addDays(1)->equals($date)) {
            $current[2] = $date;
            $current[3] = $range->end;
            continue;
          }
          if ($current !== NULL) {
            yield $current;
          }
          $current = [$date, $range->start, $date, $range->end];
        }
      }
      $searched++;
      $last = $date->month === 12 && $date->day === 31 && $date->year === HolidayRule::MAX_YEAR;
      if ($last) {
        break;
      }
      $date = $date->addDays(1);
    }
    if ($current !== NULL) {
      // A period still running when the search stops has no known end,
      // unless the search stopped at the last supported day.
      $running = !$last && $current[3] === 1440 && $current[2]->addDays(1)->equals($date);
      if ($running) {
        $current[2] = NULL;
      }
      yield $current;
    }
  }

  /**
   * Returns the holidays whose actual date is in a year, cached.
   *
   * @return list<\Drupal\business_calendar\Model\Holiday>
   *   The holidays, ordered by observed date.
   */
  protected function holidays(BusinessCalendarInterface $calendar, int $year): array {
    $cid = $this->cid($calendar, 'holidays', $year);
    $cached = $this->cacheGet($cid);
    if (is_array($cached) && array_is_list($cached)) {
      // Only holidays() writes this cache ID.
      /** @var list<\Drupal\business_calendar\Model\Holiday> $cached */
      return $cached;
    }
    $rules = [];
    foreach ($calendar->getRules() as $rule) {
      $rules[$rule->id] = $rule;
    }
    $rulesEvent = new HolidayRulesAlterEvent($calendar, $year, $rules);
    $this->eventDispatcher->dispatch($rulesEvent);
    $holidays = (new HolidayResolver(array_values($rulesEvent->getRules()), $calendar->getWeekend()))->resolve($year, $year);
    $event = new HolidaysAlterEvent($calendar, $year, $holidays);
    $this->eventDispatcher->dispatch($event);
    $holidays = $event->getHolidays();
    $this->cacheSet($cid, $holidays, $calendar, $year);
    return $holidays;
  }

  /**
   * Returns the schedule of one year, cached.
   */
  protected function schedule(BusinessCalendarInterface $calendar, int $year): YearSchedule {
    $this->assertYear($year);
    $cid = $this->cid($calendar, 'schedule', $year);
    $cached = $this->cacheGet($cid);
    if ($cached instanceof YearSchedule) {
      return $cached;
    }
    $affecting = [];
    for ($y = max(HolidayRule::MIN_YEAR, $year - 1); $y <= min(HolidayRule::MAX_YEAR, $year + 1); $y++) {
      foreach ($this->holidays($calendar, $y) as $holiday) {
        foreach ($holiday->getAffectedDates() as $date) {
          if ($date->year === $year) {
            $affecting[] = $holiday;
            break;
          }
        }
      }
    }
    $schedule = new YearSchedule($year, $calendar->getWeeklyHours(), $affecting);
    $this->cacheSet($cid, $schedule, $calendar, $year);
    return $schedule;
  }

  /**
   * Reads a cached value, from memory or the persistent bin.
   *
   * @param string|null $cid
   *   The cache ID; NULL for a calendar that is never cached.
   */
  protected function cacheGet(?string $cid): mixed {
    if ($cid === NULL) {
      return NULL;
    }
    $now = $this->time->getCurrentTime();
    $item = $this->memoryCache->get($cid);
    if ($item !== FALSE && is_array($item->data) && ($item->data['checked'] ?? 0) >= $now - self::MEMORY_LIFETIME) {
      return $item->data['value'];
    }
    $persisted = $this->cache->get($cid);
    if ($persisted === FALSE) {
      // A value computed in this process for a year that is not persisted.
      return $item !== FALSE && is_array($item->data) && !($item->data['persisted'] ?? TRUE) ? $item->data['value'] : NULL;
    }
    $this->memoryCache->set($cid, ['value' => $persisted->data, 'checked' => $now, 'persisted' => TRUE], Cache::PERMANENT, $persisted->tags);
    return $persisted->data;
  }

  /**
   * Stores a computed value in memory and, for years near today, the bin.
   *
   * @param string|null $cid
   *   The cache ID; NULL for a calendar that is never cached.
   * @param mixed $value
   *   The value.
   * @param \Drupal\business_calendar\BusinessCalendarInterface $calendar
   *   The calendar, for its cache tags.
   * @param int $year
   *   The year the value is for.
   */
  protected function cacheSet(?string $cid, mixed $value, BusinessCalendarInterface $calendar, int $year): void {
    if ($cid === NULL) {
      return;
    }
    $now = $this->time->getCurrentTime();
    $current = (int) gmdate('Y', $now);
    $persist = $year >= $current - self::PERSIST_YEARS_BEFORE && $year <= $current + self::PERSIST_YEARS_AFTER;
    $tags = $calendar->getCacheTags();
    if ($persist) {
      $this->cache->set($cid, $value, $this->time->getRequestTime() + self::CACHE_LIFETIME, $tags);
    }
    $this->memoryCache->set($cid, ['value' => $value, 'checked' => $now, 'persisted' => $persist], Cache::PERMANENT, $tags);
  }

  /**
   * Builds a cache ID, or NULL for a calendar that has not been saved.
   *
   * The interface language is part of the ID because event subscribers may
   * add holidays with translated names; the calendar's own translations are
   * already covered by its computation hash.
   */
  protected function cid(BusinessCalendarInterface $calendar, string $kind, int $year): ?string {
    if ($calendar->isNew() || $calendar->id() === NULL) {
      return NULL;
    }
    $langcode = $this->languageManager->getCurrentLanguage(LanguageInterface::TYPE_INTERFACE)->getId();
    return implode(':', [
      'v' . self::CACHE_VERSION,
      $calendar->id(),
      $calendar->getComputationHash(),
      $langcode,
      $kind,
      $year,
    ]);
  }

}
