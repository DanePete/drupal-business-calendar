<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\FunctionalJavascript;

use Drupal\business_calendar\Entity\BusinessCalendar;
use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the holiday rule form's live preview and its field visibility.
 */
#[Group('business_calendar')]
#[RunTestsInSeparateProcesses]
final class HolidayRulePreviewTest extends WebDriverTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['business_calendar'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    BusinessCalendar::create([
      'id' => 'acme',
      'label' => 'Acme',
      'timezone' => 'America/Chicago',
      'holidays' => [
        [
          'id' => 'christmas_day',
          'label' => 'Christmas Day',
          'type' => 'fixed',
          'month' => 12,
          'day' => 25,
          'observance' => 'next',
        ],
      ],
    ])->save();
    $this->drupalLogin($this->drupalCreateUser(['administer business calendars', 'view the administration theme']));
  }

  /**
   * Changing a setting refreshes the preview and announces it politely.
   */
  public function testLivePreview(): void {
    $session = $this->assertSession();
    $page = $this->getSession()->getPage();
    $this->drupalGet('admin/config/regional/business-calendar/manage/acme/holidays/add');
    $session->pageTextContains('Fill in the settings to see when this holiday falls.');

    $page->fillField('label', 'Boxing Day');
    // The machine name is generated in the browser.
    $session->waitForElementVisible('css', '.machine-name-value');
    $page->selectFieldOption('month', '12');
    $session->assertWaitOnAjaxRequest();
    $this->assertTrue($session->waitForText('This rule from'), 'Choosing a month refreshes the preview.');

    $page->fillField('day', '26');
    $page->findField('label')?->focus();
    $session->assertWaitOnAjaxRequest();
    $this->assertTrue($this->getSession()->wait(10000, "document.querySelector('#business-calendar-rule-preview') && document.querySelector('#business-calendar-rule-preview').textContent.includes('Boxing Day')"));

    // Moving to "next weekday" shows the collision with Christmas Day: in
    // any year where 26 December is a Saturday or Sunday, Boxing Day moves.
    $page->selectFieldOption('observance', 'next');
    $session->assertWaitOnAjaxRequest();
    $this->assertTrue($this->getSession()->wait(10000, "document.querySelector('#business-calendar-rule-preview').textContent.includes('Moved from')"));
    $this->assertSame('', (string) $this->getSession()->evaluateScript("document.querySelector('#business-calendar-rule-preview table') ? '' : 'missing'"));

    // The change is announced through Drupal.announce's polite live region.
    $this->assertTrue($this->getSession()->wait(10000, "document.querySelector('#drupal-live-announce') && document.querySelector('#drupal-live-announce').textContent.includes('Preview updated')"));
    $this->assertSame('polite', $this->getSession()->evaluateScript("document.querySelector('#drupal-live-announce').getAttribute('aria-live')"));

    // An incomplete rule shows a message instead of a stale preview.
    $page->selectFieldOption('type', 'date');
    $session->assertWaitOnAjaxRequest();
    $this->assertTrue($this->getSession()->wait(10000, "document.querySelector('#business-calendar-rule-preview').textContent.includes('when the settings above are complete')"));

    // A one-off closure on a Monday next year. The preview lists this year
    // and the next four, counted from the calendar's today, so a fixed date
    // would drop out of it once its year had passed.
    $year = (int) (new \DateTimeImmutable('now', new \DateTimeZone('America/Chicago')))->format('Y') + 1;
    $monday = new \DateTimeImmutable("first monday of january $year");
    $date = $monday->format('Y-m-d');
    $shown = $monday->format('D j M Y');
    // A date input's typed format depends on the browser's locale, so set
    // the value directly and fire the change event a user's edit would.
    $this->getSession()->executeScript("var e = document.querySelector('[name=\"date\"]'); e.value = '$date'; jQuery(e).trigger('change');");
    $session->assertWaitOnAjaxRequest();
    $this->assertTrue($this->getSession()->wait(10000, "document.querySelector('#business-calendar-rule-preview').textContent.includes('$shown')"));

    // The preview button works from the keyboard: Enter refreshes it.
    $this->getSession()->executeScript("document.querySelector('#business-calendar-rule-preview').setAttribute('data-stale', '1');");
    $button = $page->findButton('Update preview');
    $this->assertNotNull($button);
    $button->focus();
    $button->keyPress(13);
    $session->assertWaitOnAjaxRequest();
    $this->assertTrue($this->getSession()->wait(10000, "!document.querySelector('#business-calendar-rule-preview').hasAttribute('data-stale')"), 'Enter on the button replaced the preview.');
    $this->assertTrue($this->getSession()->wait(10000, "document.querySelector('#business-calendar-rule-preview').textContent.includes('$shown')"));

    // Saving still works after the AJAX round trips.
    $page->pressButton('Save holiday rule');
    $session->waitForText('Saved the holiday rule Boxing Day.');
    $session->pageTextContains('Saved the holiday rule Boxing Day.');
    $stored = BusinessCalendar::load('acme')?->get('holidays');
    $this->assertSame([
      'label' => 'Boxing Day',
      'type' => 'date',
      'date' => $date,
      'observance' => 'next',
    ], $stored['boxing_day'] ?? NULL);
  }

  /**
   * A value typed just before pressing Save is saved.
   *
   * Core's AJAX disables the element that starts a request until the
   * response arrives, and a disabled input is left out of the submission.
   * Leaving a field by pressing Save fires its change event, so a field
   * carrying its own #ajax would lose the value typed last.
   */
  public function testSaveStraightAfterTyping(): void {
    $session = $this->assertSession();
    $page = $this->getSession()->getPage();

    // A new rule whose last edit is its special hours.
    $this->drupalGet('admin/config/regional/business-calendar/manage/acme/holidays/add');
    $page->fillField('label', 'Christmas Eve');
    $session->waitForElementVisible('css', '.machine-name-value');
    $page->selectFieldOption('month', '12');
    $session->assertWaitOnAjaxRequest();
    $page->fillField('day', '24');
    $page->findField('label')?->focus();
    $session->assertWaitOnAjaxRequest();
    $page->selectFieldOption('effect', 'hours');
    $session->assertWaitOnAjaxRequest();
    $this->assertNotNull($session->waitForElementVisible('named', ['field', 'special_hours']));
    $page->fillField('special_hours', '09:00-12:00');
    $page->pressButton('Save holiday rule');
    $this->assertTrue($session->waitForText('Saved the holiday rule Christmas Eve.'));
    $stored = BusinessCalendar::load('acme')?->get('holidays');
    $this->assertSame([['start' => '09:00', 'end' => '12:00']], $stored['christmas_eve']['hours'] ?? NULL);
    $this->assertSame(24, $stored['christmas_eve']['day'] ?? NULL);

    // An existing rule whose only edit is its day.
    $this->drupalGet('admin/config/regional/business-calendar/manage/acme/holidays/christmas_day/edit');
    $page->fillField('day', '26');
    $page->pressButton('Save holiday rule');
    $this->assertTrue($session->waitForText('Saved the holiday rule Christmas Day.'));
    // This process loaded the calendar above; read the saved copy afresh.
    $this->container->get('config.factory')->reset();
    $this->container->get('entity_type.manager')->getStorage('business_calendar')->resetCache();
    $stored = BusinessCalendar::load('acme')?->get('holidays');
    $this->assertSame(26, $stored['christmas_day']['day'] ?? NULL);
  }

  /**
   * A change made while the preview is refreshing is not lost.
   *
   * Core ignores a press of the preview button while its request runs, so
   * the second change below arrives during the first refresh and must be
   * applied once that refresh finishes.
   */
  public function testChangeDuringRefresh(): void {
    $session = $this->assertSession();
    $this->drupalGet('admin/config/regional/business-calendar/manage/acme/holidays/add');
    $this->getSession()->getPage()->fillField('label', 'Boxing Day');
    $session->waitForElementVisible('css', '.machine-name-value');
    $this->getSession()->executeScript("
      var month = document.querySelector('[name=\"month\"]');
      month.value = '12';
      jQuery(month).trigger('change');
      var day = document.querySelector('[name=\"day\"]');
      day.value = '26';
      jQuery(day).trigger('change');
    ");
    $this->assertTrue($this->getSession()->wait(10000, "document.querySelector('#business-calendar-rule-preview').textContent.includes('26 Dec')"), 'The preview shows the change made during the first refresh.');
    $session->assertWaitOnAjaxRequest();
    $this->assertStringContainsString('26 Dec', (string) $this->getSession()->evaluateScript("document.querySelector('#business-calendar-rule-preview').textContent"));
  }

  /**
   * Each rule type shows only the settings it uses.
   */
  public function testFieldsFollowTheRuleType(): void {
    $this->drupalGet('admin/config/regional/business-calendar/manage/acme/holidays/add');
    $page = $this->getSession()->getPage();
    $visible = static fn (string $name): string => "(function () { var e = document.querySelector('[name=\"$name\"]'); return !!e && e.offsetParent !== null; })()";

    // "Fixed date" is the default, so it comes last: choosing the selected
    // option fires no change event.
    $expectations = [
      'nth_weekday' => ['month' => TRUE, 'day' => FALSE, 'weekday' => TRUE, 'nth' => TRUE, 'relation' => FALSE],
      'last_weekday' => ['month' => TRUE, 'weekday' => TRUE, 'nth' => FALSE],
      'relative_weekday' => ['month' => TRUE, 'day' => TRUE, 'weekday' => TRUE, 'relation' => TRUE],
      'easter' => ['month' => FALSE, 'day' => FALSE, 'easter_method' => TRUE, 'offset' => TRUE],
      'date' => ['date' => TRUE, 'end_date' => TRUE, 'month' => FALSE, 'offset' => FALSE, 'first_year' => FALSE],
      'fixed' => [
        'month' => TRUE,
        'day' => TRUE,
        'weekday' => FALSE,
        'nth' => FALSE,
        'easter_method' => FALSE,
        'date' => FALSE,
        'offset' => TRUE,
      ],
    ];
    foreach ($expectations as $type => $fields) {
      $page->selectFieldOption('type', $type);
      // The type select refreshes the preview over AJAX and is disabled
      // until that finishes.
      $this->assertSession()->assertWaitOnAjaxRequest();
      foreach ($fields as $name => $shown) {
        $condition = $shown ? $visible($name) : '!' . $visible($name);
        $this->assertTrue($this->getSession()->wait(5000, $condition), "$name is " . ($shown ? 'shown' : 'hidden') . " for $type.");
      }
    }

    // A closure of several days is never moved, so its weekend settings
    // are hidden once it has an end date, and shown again without one.
    $page->selectFieldOption('type', 'date');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertTrue($this->getSession()->wait(5000, $visible('observance')), 'A single date can move at weekends.');
    $this->getSession()->executeScript("var e = document.querySelector('[name=\"end_date\"]'); e.value = '2027-01-08'; jQuery(e).trigger('change');");
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertTrue($this->getSession()->wait(5000, '!' . $visible('observance')), 'A range has no weekend settings.');
    $this->getSession()->executeScript("var e = document.querySelector('[name=\"end_date\"]'); e.value = ''; jQuery(e).trigger('change');");
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertTrue($this->getSession()->wait(5000, $visible('observance')), 'Clearing the end date brings them back.');

    // Special hours appear only when chosen.
    $this->assertTrue($this->getSession()->wait(5000, '!' . $visible('special_hours')));
    $page->selectFieldOption('effect', 'hours');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertTrue($this->getSession()->wait(5000, $visible('special_hours')));
  }

}
