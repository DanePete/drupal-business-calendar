# Holiday presets: sources and observance rules

Each preset reproduces an official, published holiday list. The kernel test
`tests/src/Kernel/PresetDatesTest.php` imports every preset and compares the
days off it computes with the dates below, copied from the sources on
25 November 2026 (GOV.UK's 2029 dates on 3 December 2026). When a government
changes a holiday, update the preset and the test together.

The presets are a starting point: an imported calendar is ordinary
configuration, and a site edits it to match its own practice (a shop that
works Columbus Day, a warehouse that also closes the day after Thanksgiving).

## United States: federal holidays (`us_federal`)

**Legal basis.** [5 U.S.C. 6103(a)](https://www.law.cornell.edu/uscode/text/5/6103)
lists eleven legal public holidays:

| Holiday | Rule | Since |
|---|---|---|
| New Year's Day | 1 January | |
| Birthday of Martin Luther King, Jr. | third Monday of January | 1986 (Pub. L. 98-144) |
| Washington's Birthday | third Monday of February | |
| Memorial Day | last Monday of May | |
| Juneteenth National Independence Day | 19 June | 2021 (Pub. L. 117-17) |
| Independence Day | 4 July | |
| Labor Day | first Monday of September | |
| Columbus Day | second Monday of October | |
| Veterans Day | 11 November | |
| Thanksgiving Day | fourth Thursday of November | |
| Christmas Day | 25 December | |

The names are the ones the law uses, as the Office of Personnel Management
does; rename them after import if the site prefers others.

**Observance.** 5 U.S.C. 6103(b) moves a Saturday holiday to the Friday before,
and section 3(a) of Executive Order 11582 moves a Sunday holiday to the Monday
after, for employees who work Monday to Friday. The preset uses the
*nearest weekday* policy. The consequence that surprises people: New Year's Day
2028 falls on a Saturday and is observed on **Friday 31 December 2027**. It is
still the 2028 holiday, and `holidaysForYear(2028)` returns it, as OPM's 2028
schedule lists it.

**Checked against.** [OPM, Federal Holidays](https://www.opm.gov/policy-data-oversight/pay-leave/federal-holidays/),
every published year from 2021 to 2030 (110 dates).

**Not included.**
- Inauguration Day (20 January every fourth year after 1965) is a holiday only
  for federal employees in the Washington, DC area, under 6103(c), and is not
  moved when it falls at a weekend.
- Days off granted by executive order for a single year (for example extra
  days around Christmas) are not law; add them as one-off rules.
- Dates before 1986 follow today's rules, not the law of the time (the Monday
  holidays date from 1971, and Veterans Day was in October from 1971 to 1977).

## United Kingdom: England and Wales bank holidays (`uk_england_wales`)

**Legal basis.** The [Banking and Financial Dealings Act 1971, Schedule 1](https://www.legislation.gov.uk/ukpga/1971/80/schedule/1)
and an annual Royal Proclamation. The eight bank holidays:

| Holiday | Rule |
|---|---|
| New Year's Day | 1 January |
| Good Friday | 2 days before Easter Sunday |
| Easter Monday | 1 day after Easter Sunday |
| Early May bank holiday | first Monday of May |
| Spring bank holiday | last Monday of May |
| Summer bank holiday | last Monday of August |
| Christmas Day | 25 December |
| Boxing Day | 26 December |

**Observance.** A bank holiday that falls at a weekend gets a *substitute day*
on the next weekday that is not already a bank holiday. The preset uses the
*next weekday* policy, and the module's collision handling produces the
published pairs:
- Christmas Day on a Saturday (2021, 2027): Christmas on Monday 27, Boxing Day
  on Tuesday 28.
- Christmas Day on a Sunday (2022): Boxing Day stays on Monday 26, Christmas
  moves to Tuesday 27.
- Boxing Day on a Saturday (2026): Monday 28.

**One-off changes included** (each as a one-off rule, with the normal rule
skipping that year): the Early May bank holiday moved to Friday 8 May 2020 for
VE Day; the Spring bank holiday moved to Thursday 2 June 2022, with the
Platinum Jubilee bank holiday on Friday 3 June; the State Funeral of Queen
Elizabeth II on 19 September 2022; and the Coronation of King Charles III on
8 May 2023.

**Checked against.** [GOV.UK bank holidays](https://www.gov.uk/bank-holidays)
(the `bank-holidays.json` feed), every year it has listed: 2019 to 2029
(91 dates).

**Not included.** Scotland and Northern Ireland have different bank holidays;
build them from this preset (Scotland adds 2 January and St Andrew's Day and
has its summer holiday in early August; Northern Ireland adds 17 March and
12 July). One-off bank holidays before 2019 are not included.

## Canada: federal statutory holidays (`ca_federal`)

**Legal basis.** The *general holidays* of the
[Canada Labour Code, section 166](https://laws-lois.justice.gc.ca/eng/acts/L-2/),
which apply to federally regulated workplaces. The dates come from the
[Holidays Act](https://laws-lois.justice.gc.ca/eng/acts/H-5/FullText.html)
(Canada Day, Remembrance Day, Victoria Day), the Interpretation Act, s. 35
(Labour Day, the first Monday in September) and the 1957 proclamation of
Thanksgiving Day.

| Holiday | Rule | Since |
|---|---|---|
| New Year's Day | 1 January | |
| Good Friday | 2 days before Easter Sunday | |
| Victoria Day | Monday on or before 24 May ("the first Monday immediately preceding May 25") | |
| Canada Day | 1 July | |
| Labour Day | first Monday of September | |
| National Day for Truth and Reconciliation | 30 September | 2021 |
| Thanksgiving Day | second Monday of October | |
| Remembrance Day | 11 November | |
| Christmas Day | 25 December | |
| Boxing Day | 26 December | |

Easter Monday and the August civic holiday are not general holidays under the
Code (the federal public service has them by collective agreement); add them
after import if needed.

**Observance.** Section 193(2) of the Code gives an employee whose New Year's
Day, Canada Day, National Day for Truth and Reconciliation, Remembrance Day,
Christmas Day or Boxing Day falls on a non-working Saturday or Sunday a holiday
"on the working day immediately preceding or following". The employer chooses
which. The preset uses the *following* working day (the *next weekday* policy),
which is what the federal public service does (Treasury Board collective
agreements, for example clause 30.04 of the Border Services agreement, which
also moves two coinciding holidays to the first two working days). The Holidays
Act itself makes Canada Day 2 July when 1 July is a Sunday, which the same
policy produces. An employer that chooses the preceding day changes those six
rules to *nearest weekday* or edits individual years.

**Checked against.** Canada publishes no list of observed dates for federally
regulated workplaces, because of the employer's choice above. The test applies
the statutes for 2025 to 2028 (40 dates) and checks the actual 2026 dates
against the [Canada Revenue Agency's 2026 list of public holidays](https://www.canada.ca/en/revenue-agency/services/tax/public-holidays.html).

## Easter

Easter-relative rules compute Western Easter with the anonymous Gregorian
algorithm and Orthodox Easter with Meeus' Julian algorithm (Jean Meeus,
*Astronomical Algorithms*, 2nd edition, chapter 8), converted to a Gregorian
date. `tests/src/Unit/EasterTest.php` checks:
- every Western Easter from 1583 to 3000 against the
  [Royal Observatory of Belgium's table](https://robinfo.oma.be/en/astro-info/calendar/easter-dates-from-1583-to-3000/)
  (1,418 years, in `tests/fixtures/`);
- Orthodox Easter 2026 to 2029 against the Listing of Movable Feasts of the
  American Carpatho-Russian Orthodox Diocese, and other published years;
- both methods against PHP's optional calendar extension for 1583 to 4099,
  when the extension is installed.

PHP's `easter_date()` is not used because the calendar extension is often
missing, and because `easter_date()` uses the Julian calendar for years before
1753 unless told otherwise.
