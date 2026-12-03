<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Functional;

use Drupal\business_calendar\Entity\BusinessCalendar;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\business_calendar\Traits\LoadCalendarTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the calendar list, the calendar form and the holiday rule forms.
 */
#[Group('business_calendar')]
#[RunTestsInSeparateProcesses]
final class CalendarUiTest extends BrowserTestBase {

  use LoadCalendarTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['business_calendar', 'help', 'block'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalPlaceBlock('local_actions_block');
    $this->drupalPlaceBlock('local_tasks_block');
    $this->drupalPlaceBlock('system_messages_block');
    $this->drupalLogin($this->drupalCreateUser([
      'administer business calendars',
      'access administration pages',
      'access help pages',
      'administer site configuration',
    ]));
  }

  /**
   * A calendar is created, validated, edited and deleted through the UI.
   */
  public function testCalendarForm(): void {
    $assert = $this->assertSession();
    $this->drupalGet('admin/config/regional/business-calendar');
    $assert->pageTextContains('There are no business calendars yet.');
    $assert->linkExists('Add business calendar');
    $assert->linkExists('Import a holiday preset');

    $this->clickLink('Add business calendar');
    // New calendars start with weekday hours.
    $assert->fieldValueEquals('hours[monday]', '09:00-17:00');
    $assert->fieldValueEquals('hours[saturday]', '');
    // Days are listed from the site's first day of the week.
    $first_field = fn (string $prefix): ?string => $this->getSession()->getPage()->find('xpath', '(//input[starts-with(@name, "' . $prefix . '")])[1]')?->getAttribute('name');
    $this->config('system.date')->set('first_day', 1)->save();
    $this->getSession()->reload();
    $this->assertSame('hours[monday]', $first_field('hours['));
    $this->assertSame('weekend[1]', $first_field('weekend['));
    $this->config('system.date')->set('first_day', 0)->save();
    $this->getSession()->reload();
    $this->assertSame('hours[sunday]', $first_field('hours['));
    $this->assertSame('weekend[7]', $first_field('weekend['));

    $edit = [
      'label' => 'Acme warehouse',
      'id' => 'acme_warehouse',
      'description' => 'Made up for tests.',
      'timezone' => 'America/Chicago',
      'hours[monday]' => '17:00-09:00',
      'hours[tuesday]' => '09:00-13:00, 12:00-17:00',
      'hours[wednesday]' => 'nine to five',
    ];
    $this->submitForm($edit, 'Save');
    $assert->pageTextContains('Each time range must end after it starts.');
    $assert->pageTextContains('Time ranges must be listed in order, with a gap between them.');
    $assert->pageTextContains('Times must use the 24-hour HH:MM format');
    $assert->elementAttributeContains('css', '[name="hours[monday]"]', 'aria-invalid', 'true');
    $this->assertNull(BusinessCalendar::load('acme_warehouse'));

    $edit['hours[monday]'] = '8:00-12:00, 13:00-17:00';
    $edit['hours[tuesday]'] = '09:00-17:00';
    $edit['hours[wednesday]'] = '09:00-17:00';
    $edit['hours[saturday]'] = '10:00-14:00';
    $edit['hours[sunday]'] = '';
    $edit['weekend[5]'] = TRUE;
    $edit['weekend[6]'] = TRUE;
    $edit['weekend[7]'] = FALSE;
    $this->submitForm($edit, 'Save');
    $assert->pageTextContains('Created the Acme warehouse business calendar.');
    $assert->addressEquals('admin/config/regional/business-calendar/manage/acme_warehouse');

    $calendar = $this->loadCalendar('acme_warehouse');
    $this->assertSame('America/Chicago', $calendar->getTimezoneId());
    $this->assertSame([['start' => '08:00', 'end' => '12:00'], ['start' => '13:00', 'end' => '17:00']], $calendar->get('hours')['monday']);
    $this->assertSame([['start' => '10:00', 'end' => '14:00']], $calendar->get('hours')['saturday']);
    $this->assertSame([], $calendar->get('hours')['sunday']);
    $this->assertSame([5, 6], $calendar->getWeekend());

    // The weekend policies are described for this calendar's weekend.
    $this->drupalGet('admin/config/regional/business-calendar/manage/acme_warehouse/holidays/add');
    $assert->pageTextContains('Nearest working day (Friday to Thursday, Saturday to Sunday)');
    $assert->pageTextContains('Next working day (Friday to Sunday, Saturday to Sunday)');
    $assert->pageTextContains('Only the last weekend day moves forward (Friday stays, Saturday to Sunday)');

    // The edit form lists rules and previews the coming year.
    $this->drupalGet('admin/config/regional/business-calendar/manage/acme_warehouse');
    $assert->pageTextContains('This calendar has no holidays yet.');
    $assert->pageTextContains('No holidays or closures in this period.');
    $assert->fieldDisabled('id');

    $this->drupalGet('admin/config/regional/business-calendar');
    $assert->pageTextContains('Acme warehouse');
    $assert->pageTextContains('America/Chicago');
    $assert->pageTextContains('None in the next year');

    $this->drupalGet('admin/config/regional/business-calendar/manage/acme_warehouse');
    $this->submitForm(['label' => 'Acme main warehouse'], 'Save');
    $assert->pageTextContains('Saved the Acme main warehouse business calendar.');
    $assert->addressEquals('admin/config/regional/business-calendar');

    $this->drupalGet('admin/config/regional/business-calendar/manage/acme_warehouse/delete');
    $this->submitForm([], 'Delete');
    $this->assertNull(BusinessCalendar::load('acme_warehouse'));
  }

  /**
   * Holiday rules are added, previewed, edited and deleted.
   */
  public function testHolidayRules(): void {
    $assert = $this->assertSession();
    BusinessCalendar::create(['id' => 'acme', 'label' => 'Acme', 'timezone' => 'America/Chicago'])->save();
    $this->drupalGet('admin/config/regional/business-calendar/manage/acme');
    $this->clickLink('Add a holiday rule');
    $assert->addressEquals('admin/config/regional/business-calendar/manage/acme/holidays/add');

    // Validation reports the setting at fault.
    $this->submitForm([
      'label' => 'Impossible day',
      'id' => 'impossible_day',
      'type' => 'fixed',
      'month' => '2',
      'day' => '30',
    ], 'Save holiday rule');
    $assert->pageTextContains('Month 2 has no day 30.');
    $assert->elementAttributeContains('css', '[name="day"]', 'aria-invalid', 'true');

    $this->submitForm([
      'label' => 'Stocktake',
      'id' => 'stocktake',
      'type' => 'date',
      'date' => '',
    ], 'Save holiday rule');
    $assert->pageTextContains('The date is required.');

    $this->submitForm([
      'label' => 'Short day',
      'id' => 'short_day',
      'type' => 'fixed',
      'month' => '12',
      'day' => '24',
      'effect' => 'hours',
      'special_hours' => '',
    ], 'Save holiday rule');
    $assert->pageTextContains('Enter the special opening hours');

    $this->submitForm([
      'label' => 'Founders Day',
      'id' => 'founders_day',
      'type' => 'fixed',
      'month' => '6',
      'day' => '1',
      'effect' => 'closed',
      'first_year' => '2030',
      'last_year' => '2020',
    ], 'Save holiday rule');
    $assert->pageTextContains('The last year must not be before the first year.');

    // A valid rule, previewed without JavaScript first.
    $edit = [
      'label' => 'Christmas Day',
      'id' => 'christmas_day',
      'type' => 'fixed',
      'month' => '12',
      'day' => '25',
      'observance' => 'nearest',
      'first_year' => '',
      'last_year' => '',
    ];
    $this->submitForm($edit, 'Update preview');
    $assert->pageTextContains('This rule from');
    // The preview covers this year and the next four; name a weekend
    // Christmas in that window, if there is one, as moved.
    $year = (int) (new \DateTimeImmutable('now', new \DateTimeZone('America/Chicago')))->format('Y');
    for ($y = $year; $y < $year + 5; $y++) {
      $christmas = new \DateTimeImmutable("$y-12-25");
      if ((int) $christmas->format('N') >= 6) {
        $assert->pageTextContains('Moved from ' . $christmas->format('D j M Y'));
        break;
      }
    }
    $this->submitForm($edit, 'Save holiday rule');
    $assert->pageTextContains('Saved the holiday rule Christmas Day.');
    $assert->addressEquals('admin/config/regional/business-calendar/manage/acme');
    $assert->pageTextContains('25 December');
    // The table names the policy; its moves are explained once beneath it.
    $assert->elementTextEquals('css', '[aria-label="Holiday rules"] tbody tr:first-child td:nth-child(3)', 'Nearest working day');
    $this->assertSame(1, substr_count($this->getSession()->getPage()->getText(), 'Nearest working day (Saturday to Friday, Sunday to Monday)'));

    // More rule types, one each.
    $rules = [
      [
        'label' => 'Thanksgiving Day',
        'id' => 'thanksgiving_day',
        'type' => 'nth_weekday',
        'nth' => '4',
        'weekday' => '4',
        'month' => '11',
      ],
      ['label' => 'Memorial Day', 'id' => 'memorial_day', 'type' => 'last_weekday', 'weekday' => '1', 'month' => '5'],
      [
        'label' => 'Victoria Day',
        'id' => 'victoria_day',
        'type' => 'relative_weekday',
        'weekday' => '1',
        'relation' => 'on_or_before',
        'day' => '24',
        'month' => '5',
      ],
      [
        'label' => 'Good Friday',
        'id' => 'good_friday',
        'type' => 'easter',
        'easter_method' => 'western',
        'offset' => '-2',
      ],
      [
        'label' => 'Stocktake',
        'id' => 'stocktake',
        'type' => 'date',
        'date' => '2027-01-04',
        'end_date' => '2027-01-05',
        'observance' => 'next',
      ],
      [
        'label' => 'Christmas Eve',
        'id' => 'christmas_eve',
        'type' => 'fixed',
        'month' => '12',
        'day' => '24',
        'effect' => 'hours',
        'special_hours' => '9:00-12:00',
      ],
      [
        'label' => 'Wellington Anniversary Day',
        'id' => 'wellington_anniversary',
        'type' => 'relative_weekday',
        'weekday' => '1',
        'relation' => 'nearest',
        'day' => '22',
        'month' => '1',
      ],
      [
        'label' => 'Saint Peter and Saint Paul',
        'id' => 'san_pedro_y_san_pablo',
        'type' => 'fixed',
        'month' => '6',
        'day' => '29',
        'weekday_shift[tuesday]' => '-1',
        'weekday_shift[wednesday]' => '-2',
        'weekday_shift[thursday]' => '-3',
        'weekday_shift[friday]' => '3',
      ],
    ];
    foreach ($rules as $rule) {
      $this->drupalGet('admin/config/regional/business-calendar/manage/acme/holidays/add');
      $this->submitForm($rule, 'Save holiday rule');
      $assert->pageTextContains('Saved the holiday rule ' . $rule['label'] . '.');
    }
    $assert->pageTextContains('Fourth Thursday of November');
    $assert->pageTextContains('Last Monday of May');
    $assert->pageTextContains('Monday on or before 24 May');
    $assert->pageTextContains('2 days before Easter Sunday');
    $assert->pageTextContains('Mon 4 Jan 2027 to Tue 5 Jan 2027');
    $assert->pageTextContains('Open 09:00-12:00');
    $assert->pageTextContains('Monday nearest 22 January');
    $assert->pageTextContains('29 June, then moved by weekday');

    $stored = $this->loadCalendar('acme')->get('holidays');
    $this->assertSame([
      'christmas_day',
      'thanksgiving_day',
      'memorial_day',
      'victoria_day',
      'good_friday',
      'stocktake',
      'christmas_eve',
      'wellington_anniversary',
      'san_pedro_y_san_pablo',
    ], array_keys($stored));
    $this->assertSame(['tuesday' => -1, 'wednesday' => -2, 'thursday' => -3, 'friday' => 3], $stored['san_pedro_y_san_pablo']['weekday_shift']);
    // A closure of several days is never moved at weekends, whatever was
    // chosen while the weekend settings were hidden.
    $this->assertSame('none', $stored['stocktake']['observance']);
    $this->assertSame([
      'label' => 'Good Friday',
      'type' => 'easter',
      'easter_method' => 'western',
      'offset' => -2,
      'observance' => 'none',
    ], $stored['good_friday']);
    $this->assertSame([['start' => '09:00', 'end' => '12:00']], $stored['christmas_eve']['hours']);

    // Previewing a new rule under a taken machine name does not hide the
    // rule that has it.
    $this->drupalGet('admin/config/regional/business-calendar/manage/acme/holidays/add');
    $this->submitForm(['label' => 'Again', 'id' => 'christmas_day', 'type' => 'fixed', 'month' => '1', 'day' => '2'], 'Update preview');
    $preview = $assert->elementExists('css', '#business-calendar-rule-preview')->getText();
    $this->assertStringContainsString('Christmas Day', $preview);
    $this->assertStringContainsString('Again', $preview);

    // A duplicate machine name is refused.
    $this->drupalGet('admin/config/regional/business-calendar/manage/acme/holidays/add');
    $this->submitForm(['label' => 'Again', 'id' => 'christmas_day', 'type' => 'fixed', 'month' => '1', 'day' => '1'], 'Save holiday rule');
    $assert->pageTextContains('The machine-readable name is already in use.');

    // Editing keeps the rule's position and machine name.
    $this->drupalGet('admin/config/regional/business-calendar/manage/acme/holidays/christmas_day/edit');
    $assert->fieldDisabled('id');
    // The preview shows the edited rule in place of the saved one, never a
    // second copy beside it.
    $tables = $this->getSession()->getPage()->findAll('css', '#business-calendar-rule-preview table');
    $this->assertCount(2, $tables);
    $rows = [];
    foreach ($tables[1]->findAll('css', 'tbody tr') as $row) {
      $cells = $row->findAll('css', 'td');
      $rows[] = $cells[0]->getText() . ' ' . $cells[1]->getText();
    }
    $this->assertNotSame([], $rows);
    $this->assertSame(array_values(array_unique($rows)), $rows);
    $assert->fieldValueEquals('observance', 'nearest');
    $this->submitForm(['observance' => 'next'], 'Save holiday rule');
    $stored = $this->loadCalendar('acme')->get('holidays');
    $this->assertSame('christmas_day', array_key_first($stored));
    $this->assertSame('next', $stored['christmas_day']['observance']);

    // The calendar preview names holidays and explains moves.
    $this->drupalGet('admin/config/regional/business-calendar/manage/acme');
    $assert->elementExists('css', 'table caption');
    $assert->pageTextContains('Holidays and closures from');

    // Deleting asks first.
    $this->drupalGet('admin/config/regional/business-calendar/manage/acme/holidays/stocktake/delete');
    $assert->pageTextContains('Delete the holiday rule Stocktake from Acme?');
    $this->submitForm([], 'Delete');
    $assert->pageTextContains('Deleted the holiday rule Stocktake.');
    $this->assertFalse($this->loadCalendar('acme')->hasRule('stocktake'));
  }

  /**
   * Labels with markup are shown as text everywhere.
   */
  public function testEscaping(): void {
    BusinessCalendar::create([
      'id' => 'acme',
      'label' => '<em>Acme</em> & Sons',
      'timezone' => 'UTC',
      'holidays' => [
        [
          'id' => 'xss',
          'label' => '<script>alert("x")</script> Day',
          'type' => 'date',
          'date' => date('Y-m-d', strtotime('+10 days')),
          'observance' => 'none',
        ],
      ],
    ])->save();
    foreach ([
      'admin/config/regional/business-calendar',
      'admin/config/regional/business-calendar/manage/acme',
      'admin/config/regional/business-calendar/manage/acme/holidays/xss/delete',
    ] as $path) {
      $this->drupalGet($path);
      $this->assertSession()->responseNotContains('<script>alert("x")</script>');
      $this->assertSession()->responseNotContains('<em>Acme</em>');
    }
    $this->assertSession()->responseContains('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt; Day');
  }

  /**
   * Configuration imported with bad values can still be fixed in the forms.
   *
   * Configuration import does not run the constraints, so a hand-edited
   * file can store a weekend day 8 or a rule key that is not a machine name.
   * The status report sends the administrator to the calendar's form, which
   * must open.
   */
  public function testInvalidStoredConfiguration(): void {
    BusinessCalendar::create([
      'id' => 'acme',
      'label' => 'Acme',
      'timezone' => 'UTC',
      'holidays' => [
        [
          'id' => 'new_year',
          'label' => 'New Year',
          'type' => 'fixed',
          'month' => 1,
          'day' => 1,
          'observance' => 'nearest',
        ],
      ],
    ])->save();
    $config = $this->config('business_calendar.business_calendar.acme');
    $config->set('weekend', [6, 8])->save();

    $this->drupalGet('admin/reports/status');
    $this->assertSession()->pageTextContains('Acme cannot be used');
    $this->drupalGet('admin/config/regional/business-calendar/manage/acme');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldExists('weekend[6]');
    $this->drupalGet('admin/config/regional/business-calendar/manage/acme/holidays/new_year/edit');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldExists('observance');

    // Fix the weekend in the form.
    $this->drupalGet('admin/config/regional/business-calendar/manage/acme');
    $this->submitForm(['weekend[6]' => TRUE, 'weekend[7]' => TRUE], 'Save');
    $this->assertSame([6, 7], $this->loadCalendar('acme')->getWeekend());

    // A rule stored under a key that is not a machine name is listed as
    // invalid, without links its routes cannot take.
    $holidays = $config->get('holidays');
    $holidays['New-Year'] = $holidays['new_year'];
    $config->set('holidays', $holidays)->save();
    $this->drupalGet('admin/config/regional/business-calendar/manage/acme');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Invalid settings');
  }

  /**
   * The help page and the status report entry.
   */
  public function testHelpAndStatus(): void {
    $this->drupalGet('admin/help/business_calendar');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Weekend observance');
    $this->assertSession()->linkByHrefExists('admin/config/regional/business-calendar');

    BusinessCalendar::create([
      'id' => 'closed',
      'label' => 'Always closed',
      'timezone' => 'UTC',
      'hours' => array_fill_keys(['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'], []),
    ])->save();
    $this->drupalGet('admin/reports/status');
    $this->assertSession()->pageTextContains('Business calendars');
    $this->assertSession()->pageTextContains('Always closed has no opening hours');
  }

  /**
   * The list page carries each calendar's cache tag and expires at midnight.
   */
  public function testListCacheability(): void {
    $this->setContainerParameter('http.response.debug_cacheability_headers', TRUE);
    $this->rebuildContainer();
    $this->resetAll();
    BusinessCalendar::create(['id' => 'acme', 'label' => 'Acme', 'timezone' => 'UTC'])->save();
    // "Next closure" changes at midnight in the calendar's zone, UTC here,
    // so the page expires then, counted from when it was built.
    $midnight = (new \DateTimeImmutable('tomorrow', new \DateTimeZone('UTC')))->getTimestamp();
    $before = \Drupal::time()->getCurrentTime();
    $this->drupalGet('admin/config/regional/business-calendar');
    $after = \Drupal::time()->getCurrentTime();
    $tags = explode(' ', (string) $this->getSession()->getResponseHeader('X-Drupal-Cache-Tags'));
    $this->assertContains('config:business_calendar.business_calendar.acme', $tags);
    $this->assertContains('config:business_calendar_list', $tags);
    $max_age = (int) $this->getSession()->getResponseHeader('X-Drupal-Cache-Max-Age');
    $this->assertGreaterThanOrEqual($midnight - $after, $max_age);
    $this->assertLessThanOrEqual($midnight - $before, $max_age);
  }

}
