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
    $this->assertNotNull($session->waitForText('This rule from'), 'Choosing a month refreshes the preview.');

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

    // A date input's typed format depends on the browser's locale, so set
    // the value directly and fire the change event a user's edit would.
    $this->getSession()->executeScript("var e = document.querySelector('[name=\"date\"]'); e.value = '2027-01-04'; jQuery(e).trigger('change');");
    $session->assertWaitOnAjaxRequest();
    $this->assertTrue($this->getSession()->wait(10000, "document.querySelector('#business-calendar-rule-preview').textContent.includes('Mon 4 Jan 2027')"));

    // The preview button works from the keyboard: Enter refreshes it.
    $this->getSession()->executeScript("document.querySelector('#business-calendar-rule-preview').setAttribute('data-stale', '1');");
    $button = $page->findButton('Update preview');
    $this->assertNotNull($button);
    $button->focus();
    $button->keyPress(13);
    $session->assertWaitOnAjaxRequest();
    $this->assertTrue($this->getSession()->wait(10000, "!document.querySelector('#business-calendar-rule-preview').hasAttribute('data-stale')"), 'Enter on the button replaced the preview.');
    $this->assertTrue($this->getSession()->wait(10000, "document.querySelector('#business-calendar-rule-preview').textContent.includes('Mon 4 Jan 2027')"));

    // Saving still works after the AJAX round trips.
    $page->pressButton('Save holiday rule');
    $session->waitForText('Saved the holiday rule Boxing Day.');
    $session->pageTextContains('Saved the holiday rule Boxing Day.');
    $stored = BusinessCalendar::load('acme')?->get('holidays');
    $this->assertSame([
      'label' => 'Boxing Day',
      'type' => 'date',
      'date' => '2027-01-04',
      'observance' => 'next',
    ], $stored['boxing_day'] ?? NULL);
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
