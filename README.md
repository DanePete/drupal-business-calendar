# Business Calendar

Business-day and holiday calendars for Drupal, with real recurrence and
weekend-observance rules, as an API for other modules.

- Project page: https://www.drupal.org/project/business_calendar
- Issues: https://www.drupal.org/project/issues/business_calendar


## Contents of this file

- Introduction
- Requirements
- Installation
- Configuration
- Usage
- API
- Limitations
- Architecture
- Testing
- Troubleshooting
- FAQ
- Maintainers


## Introduction

A shop that promises "ships in two business days" needs to know which days
are business days. That depends on the weekly opening hours, on public
holidays that move every year (the fourth Thursday of November, Good Friday),
and on what happens when a holiday falls at a weekend: US federal holidays
move to the nearest weekday, UK bank holidays get a substitute day on the next
free weekday, and New Year's Day 2028, a Saturday, is observed on Friday
31 December 2027.

This module stores calendars as configuration and answers questions about
them:

- Is this date a business day? Is the calendar open at this moment?
- What is the next (or previous) business day?
- What date is five business days after this one, or three before?
- How many business days are there between two dates?
- Which holidays fall in a year, with their actual and observed dates?
- When does the calendar next open, or next close?

Every answer is computed from rules, never from a list of dates someone has to
keep up to date, and cached per calendar and year.

Holiday rules can be:

- a fixed date (25 December; 29 February in leap years only);
- the nth weekday of a month (the fourth Thursday of November);
- the last weekday of a month (the last Monday of May);
- a weekday on or before, on or after, or nearest to a date (Victoria Day:
  the Monday on or before 24 May; Wellington Anniversary Day: the Monday
  nearest 22 January);
- a number of days from Western or Orthodox Easter (Good Friday: -2);
- a one-off date or date range (a stocktake closure);

each with an optional offset in days, a move by weekday (Chile and Argentina
move some holidays towards a Monday depending on the weekday they fall on),
first and last year, skipped years (for holidays moved by proclamation), a
weekend observance policy, and either closing the calendar or giving it
special hours (a short Christmas Eve).

Each calendar has its own weekend for observance: Saturday and Sunday unless
changed, Friday and Saturday where that is the weekend, or Sunday alone where
only a Sunday holiday gets a substitute day.

Three presets are included, each checked against the official published
dates: United States federal holidays, England and Wales bank holidays, and
Canada federal statutory holidays. See `docs/holiday-sources.md`.


## Requirements

- Drupal 11.3 or later, or Drupal 12.
- PHP 8.3 or later.
- No other modules. Drush 13 or 14 is optional, for the
  `business-calendar:*` commands.


## Installation

Install as you would normally install a contributed Drupal module:

```
composer require 'drupal/business_calendar:^1.0@beta'
drush en business_calendar
```

While only beta releases exist, Composer needs the `@beta` flag shown above;
from 1.0.0 on, `composer require drupal/business_calendar` is enough.

See [Installing Drupal Modules](https://www.drupal.org/docs/extending-drupal/installing-drupal-modules)
for more.


## Configuration

1. Give administrators the *Administer business calendars* permission.
2. Go to *Administration > Configuration > Region and language > Business
   calendars* (`/admin/config/regional/business-calendar`).
3. Either *Add business calendar*, or *Import a holiday preset* and adjust
   the imported calendar.
4. On the calendar's page set the time zone, the weekend days used for
   observance, and the weekly opening hours. Hours use the 24-hour clock,
   such as `09:00-17:00`; separate periods with commas
   (`08:00-12:00, 13:00-17:30`); leave a day empty when closed. To stay open
   past midnight, end one day at `24:00` and start the next at `00:00`.
5. Add holiday rules. The rule form previews this rule's next five years and
   the whole calendar's next twelve months as you change it, so a substitute
   day that collides with another holiday shows before you save.

Calendars are configuration: export them with `drush config:export` and
deploy them like any other configuration. Labels can be translated with the
Configuration Translation module. Holiday rules are stored keyed by their
machine name, so a translated holiday name stays with its rule when other
rules are added or deleted.

Dates on the admin screens use the *Business calendar date* format
(`D j M Y`, such as "Fri 31 Dec 2027"), which can be changed under
*Administration > Configuration > Region and language > Date and time
formats*. Weekdays are listed from the site's first day of the week.


## Usage

From the command line:

```
drush business-calendar:presets
drush business-calendar:import-preset us_federal --id=warehouse \
  --timezone=America/Chicago
drush business-calendar:holidays warehouse 2028
drush business-calendar:check warehouse 2027-12-31
drush business-calendar:check warehouse '2027-12-30 16:30' --format=json
```

`business-calendar:check` explains a date: whether it is a business day,
which holidays affect it, its opening hours, and the previous and next
business days. Given a time as well (`YYYY-MM-DD HH:MM`, read in the
calendar's time zone), it says whether the calendar is open then, and when
it next opens and closes. It accepts only those two forms, `today` and
`now`, and refuses dates that do not exist.

The status report lists calendars whose configuration cannot be used, that
have no opening hours, that have holiday rules but no holidays in the next
twelve months, or that are saved under an older name for their time zone.


## API

The module is an API first. The `business_calendar.calculator` service
(`\Drupal\business_calendar\BusinessCalendarCalculatorInterface`, which can
be autowired) answers every question:

```php
use Drupal\business_calendar\BusinessCalendarCalculatorInterface;
use Drupal\business_calendar\Model\CalendarDate;

$calculator = \Drupal::service(BusinessCalendarCalculatorInterface::class);

$calculator->isBusinessDay('warehouse', CalendarDate::fromString('2027-12-31'));
// FALSE: New Year's Day 2028 is observed that day.

$today = $calculator->today('warehouse');
$ship = $calculator->addBusinessDays('warehouse', $today, 2);
$calculator->businessDaysBetween('warehouse', $from, $to);
$calculator->nextBusinessDay('warehouse', $date, includeStart: TRUE);
$calculator->holidaysForYear('warehouse', 2028);
$calculator->nextOpening('warehouse', new \DateTimeImmutable());
```

**Conventions.**

- A calendar argument is the entity or its machine name.
- A day argument is a `CalendarDate` or a `\DateTimeInterface`. An instant is
  read as a date in the calendar's time zone: 23:30 UTC on 1 July is still
  1 July in Chicago but already 2 July in London. Pass a `CalendarDate` to ask
  about a date.
- Day results are `CalendarDate` objects, free of time zones and daylight
  saving. Instant results are `\DateTimeImmutable` objects in the calendar's
  time zone.
- `addBusinessDays()` follows the spreadsheet `WORKDAY()` convention: the
  start day is not counted, so Friday + 1 and Saturday + 1 are both Monday,
  and + 0 returns the start day unchanged.
  `businessDaysBetween()` is its exact inverse.
- Opening hours are wall-clock times. On the day clocks spring forward,
  01:00-04:00 is open for two real hours, and a time inside the skipped hour
  is read as the moment clocks change. A time that occurs twice when clocks
  fall back is read as its first occurrence, in every time zone.
- Dates from 1583 (the first Gregorian Easter) to 9999 are supported; others
  throw `DateOutOfRangeException`.
- Counts and spans are bounded, so that one call can never compute (and
  cache) centuries of schedules: `addBusinessDays()` moves at most
  `BusinessCalendarCalculatorInterface::MAX_BUSINESS_DAYS` (50,000, about
  190 years), and counting or listing calls cover at most `MAX_SPAN_YEARS`
  (200) years. Larger values throw `SpanTooLargeException`.

**Value objects** (`Drupal\business_calendar\Model`), all immutable:

- `CalendarDate`: a date with no time zone, with day arithmetic.
- `TimeRange`: a wall-clock span such as 09:00-17:00.
- `OpeningPeriod`: a span of real time, start and end instants.
- `Holiday`: one occurrence of a holiday, with `date` (actual),
  `getObservedDate()`, `isMoved()`, `isClosure()`, `hours` and
  `getAffectedDates()`.
- `HolidayRule`: a rule in typed form; `HolidayRule::validate()` checks a
  rule's configuration array.
- `Easter::sunday($year, EasterMethod::Western)`.

**Exceptions.** Methods throw subclasses of
`\Drupal\business_calendar\Exception\BusinessCalendarException`:
`UnknownCalendarException` (no such machine name), `InvalidCalendarException`
(stored configuration that cannot be used), `DateOutOfRangeException` (a
date, or a result, outside 1583 to 9999), `SpanTooLargeException` (over the
limits above) and `NoBusinessDayException` (a calendar with no business days
in ten years). Catch the base class to degrade gracefully, for example by
hiding a delivery estimate.

**Caching.** Results are cached in the `business_calendar` bin, per calendar
and year, tagged with the calendar's cache tags. When you render something
computed from a calendar, add the calendar's cacheability:

```php
CacheableMetadata::createFromObject($calendar)->applyTo($build);
```

Results that depend on the current time ("open now", "order within 2 hours")
also need a max-age, and Drupal's internal page cache for anonymous users
ignores max-age, so compute such text in the browser.

Years within ten years before and thirty after today are kept in the bin;
others are computed when asked and kept only in memory, so a scan across
centuries does not fill the cache. Within one process, computed years are
also kept in memory and re-checked against the bin after a minute, so a
queue worker or a long Drush command sees a calendar saved elsewhere within
a minute.

**Adding holidays from code.** Two events fire once per calendar and year,
before results are cached; when your data changes, invalidate the calendar's
cache tags. See `business_calendar.api.php`.

- `\Drupal\business_calendar\Event\HolidayRulesAlterEvent` adds or removes
  rules before weekend observance is worked out, so a closure added here
  takes part in collisions: a substitute day moves past it as it would past a
  configured holiday. Use it for closures from an ERP, or for holidays from
  another calendar system (see Limitations).
- `\Drupal\business_calendar\Event\HolidaysAlterEvent` adds, removes or
  replaces the finished holidays, after observance. Use it for days that
  depend on the final result, such as a day between two holidays.

**Presets.** Any module can ship presets in a
`MODULE.business_calendar_presets.yml` file; this module's own file shows the
format. `business_calendar.preset_repository` lists them and builds calendars
from them.

**Calendar entities.** `\Drupal\business_calendar\BusinessCalendarInterface`
has typed accessors (`getTimezone()`, `getWeeklyHours()`, `getWeekend()`,
`getRules()`, `setRule()`, `removeRule()`, `setHours()`, `setWeekend()`).
In configuration, `holidays` maps each rule's machine name to its settings;
`set('holidays', ...)` also accepts a list of rules that each carry an `id`.
The configuration schema is fully validatable, so
`$calendar->getTypedData()->validate()` checks a calendar built in code.


## Limitations

The rules describe holidays that follow the Gregorian calendar: fixed dates,
weekdays of a month, weekdays near a date, and days from Easter. Beyond the
three presets, they cover, for example, Germany's Easter-based holidays and
its Day of Prayer and Repentance (the Wednesday before 23 November),
Colombia's holidays moved to the following Monday, Chile's and Argentina's
moves by weekday, and New Zealand's Mondays nearest a date. Some patterns
cannot be expressed as a rule:

- **Lunar and lunisolar calendars**: Islamic holidays (Eid al-Fitr, Eid
  al-Adha), Jewish holidays, Chinese and Vietnamese New Year, Hindu
  festivals such as Diwali, Vesak, New Zealand's Matariki. Their Gregorian
  dates move every year, and some depend on the sighting of the moon.
- **Astronomical dates**: Japan's spring and autumn equinox days, which are
  announced each year from observations, and Chile's Indigenous Peoples' Day
  on the winter solstice.
- **Days that depend on other holidays' final dates**, beyond a substitute
  day: Japan's citizens' holiday, a weekday between two holidays.
- **Holidays every few years** (a holiday that recurs every four years, or an
  election day); first year, last year and skipped years cover a few, not a
  pattern.
- **Holidays by announcement**: royal events, days of mourning, bridge days
  decided each year.

To add them:

- as one-off dates on the calendar, a year or two ahead (the status report
  warns when a calendar with rules has nothing in the next twelve months);
- or from code, with a `HolidayRulesAlterEvent` subscriber that adds one-off
  rules for the year (from a published list, a calendar-conversion library or
  your ERP), or a `HolidaysAlterEvent` subscriber for days that depend on the
  finished holidays.

A calendar answers for one place. Where holidays differ by state, province or
region, create a calendar for each.


## Architecture

**Pure engine, thin Drupal layer.** The date arithmetic lives in plain PHP
classes (`src/Model`, `src/Engine`) that use nothing from Drupal except
`TranslatableMarkup` for their labels and messages, so it is unit-tested
exhaustively and fast, without a site. The Drupal layer adds configuration,
caching, the alter event, forms and Drush.

**Dates without time zones.** Business-day questions are about calendar dates,
so `CalendarDate` counts days on a day number (Howard Hinnant's civil-date
algorithms) instead of using `\DateTime`. Adding a business day can never
drift by an hour at a daylight-saving change, and a UTC midnight can never
turn into the previous day.

**Observance with collisions.** For each window of years, every holiday
occurrence is sorted by actual date. All closure dates are marked as taken
first; then each holiday on one of the calendar's weekend days is moved by
its policy and, if the substitute is a weekend day or already taken, moved
on in the same direction. A closure of several days is never moved. This
one rule reproduces the published US, UK and Canadian results, including
Christmas Day and Boxing Day at a weekend.

**Year schedules.** For each calendar and year the module builds a
`YearSchedule`: a business-day flag and opening hours for each day, and a
running total of business days. Checking a day is an array lookup; counting
business days between two dates is a subtraction per year, so a century costs
a hundred steps. A year depends on its neighbors' holidays (New Year's Day
can be observed on 31 December), so a schedule is built from three years of
holidays.

**Caching.** Holidays and schedules are cached per calendar and year in a
memory cache backed by the `business_calendar` bin. Cache IDs include a hash
of the calendar's settings, so a form preview of unsaved changes never reads
or overwrites the saved calendar's results. They also include the interface
language: configuration translations already change the hash, but the alter
events' subscribers may add holidays with names translated for the current
language, and those must not be served in another. Items carry the
calendar's cache tags, so saving a calendar invalidates them, and expire
after 30 days so that unused preview entries are garbage collected. One
year of the US federal preset takes about 11 KB in the bin: 7 KB for the
schedule (its running totals packed into a string) and 4 KB for the
holidays.

**Validation in one place.** `HolidayRule::validate()` is the only definition
of a valid rule. The configuration constraints use it, so the admin forms,
the preset importer and `getTypedData()->validate()` all report the same
errors on the same setting.

**No work on ordinary requests.** Nothing runs unless something asks the
calculator a question.


## Testing

The module has unit, kernel, functional and functional JavaScript suites.
`.gitlab-ci.yml` runs them on drupal.org's CI on MariaDB, PostgreSQL and
SQLite, and on the next major version of Drupal; before a release they are
also run locally on Drupal 11 (SQLite and MariaDB) and Drupal 12. The
browser tests check every admin screen in each administration theme core
ships (Claro and Default Admin on Drupal 11, Default Admin on Drupal 12) and
right to left.

`AccessibilityTest` runs axe-core's WCAG 2.2 A and AA rules on every admin
screen. It needs axe-core from core's JavaScript development dependencies,
and is skipped with a message when `core/node_modules/axe-core` is missing,
which is the case in drupal.org's PHPUnit jobs. To run it, install core's
JavaScript dependencies first:

```
cd web/core && yarn install
```


## Troubleshooting

**A holiday is on the wrong day.** Run
`drush business-calendar:check CALENDAR DATE` and
`drush business-calendar:holidays CALENDAR YEAR`. Check the rule's weekend
observance and the calendar's time zone; an instant late in the evening may
already be the next day in the calendar's zone.

**Dates are off by one day.** You probably passed a `\DateTime` at UTC
midnight to a calendar in the Americas, which is still the previous evening
there. Pass a `CalendarDate` instead.

**Changes made by an event subscriber do not show.** Results are cached;
invalidate the calendar's cache tags when your data changes.

**The status report says a calendar cannot be used.** Its configuration was
written outside the admin forms (for example a hand-edited file imported with
`config:import`). Open the calendar and the rule named in the message, or run
`$calendar->getTypedData()->validate()` to list every problem.

**`NoBusinessDayException`.** The calendar has no opening hours, or is closed
for ten years in a row.


## FAQ

**Does it know about every country's holidays?**
No. It ships three checked presets and the rules to build any calendar whose
holidays follow fixed dates, weekdays of a month or near a date, or Easter.
See Limitations for what cannot be a rule, and how to add it.

**What weekend does observance use?**
The calendar's weekend days: Saturday and Sunday unless changed on the
calendar's page, whatever its opening hours, because holiday laws define the
weekend, not the shop. A shop that opens on Saturdays still has its Saturday
holiday observed on the Friday under US federal rules, and the *also apply to
the actual date* option keeps it closed on the Saturday too. Choose Friday
and Saturday where that is the weekend, or Sunday alone where only a holiday
on a Sunday gets a substitute day (Japan, for example).

**Can a day have shorter hours instead of closing?**
Yes: choose *Open with special hours* on the rule, for example 09:00-12:00 on
Christmas Eve. That day is still a business day.

**Is the opening-hours status safe on cached pages?**
The module renders nothing on the front end. When you build "open now" or
"order by" text from it, follow the caching advice in the API section.

**How does this relate to the Office Hours module?**
Office Hours is a field for showing an entity's opening hours. Business
Calendar is a calendar API with holiday rules and business-day arithmetic;
the two can be used side by side.


## Maintainers

- Dane Petersen - [deadnorth](https://www.drupal.org/u/deadnorth)
