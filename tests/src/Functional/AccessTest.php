<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Functional;

use Drupal\business_calendar\Entity\BusinessCalendar;
use Drupal\Core\Url;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests access to every Business Calendar route.
 */
#[Group('business_calendar')]
#[RunTestsInSeparateProcesses]
final class AccessTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['business_calendar'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Every route is denied without the permission and allowed with it.
   */
  public function testRouteAccess(): void {
    BusinessCalendar::create([
      'id' => 'acme',
      'label' => 'Acme',
      'timezone' => 'UTC',
      'holidays' => [
        [
          'id' => 'christmas_day',
          'label' => 'Christmas Day',
          'type' => 'fixed',
          'month' => 12,
          'day' => 25,
          'observance' => 'none',
        ],
      ],
    ])->save();
    $calendar = ['business_calendar' => 'acme'];
    $rule = $calendar + ['rule_id' => 'christmas_day'];
    $urls = [
      Url::fromRoute('entity.business_calendar.collection'),
      Url::fromRoute('entity.business_calendar.add_form'),
      Url::fromRoute('entity.business_calendar.edit_form', $calendar),
      Url::fromRoute('entity.business_calendar.delete_form', $calendar),
      Url::fromRoute('business_calendar.preset_import'),
      Url::fromRoute('business_calendar.holiday_add', $calendar),
      Url::fromRoute('business_calendar.holiday_edit', $rule),
      Url::fromRoute('business_calendar.holiday_delete', $rule),
    ];

    foreach ($urls as $url) {
      $this->drupalGet($url);
      $this->assertSession()->statusCodeEquals(403);
    }

    $this->drupalLogin($this->drupalCreateUser(['access administration pages']));
    foreach ($urls as $url) {
      $this->drupalGet($url);
      $this->assertSession()->statusCodeEquals(403);
    }

    $this->drupalLogin($this->drupalCreateUser(['administer business calendars']));
    foreach ($urls as $url) {
      $this->drupalGet($url);
      $this->assertSession()->statusCodeEquals(200);
    }

    // Missing calendars and rules are not found, not errors.
    $this->drupalGet(Url::fromRoute('business_calendar.holiday_edit', $calendar + ['rule_id' => 'no_such_rule']));
    $this->assertSession()->statusCodeEquals(404);
    $this->drupalGet(Url::fromRoute('business_calendar.holiday_delete', $calendar + ['rule_id' => 'no_such_rule']));
    $this->assertSession()->statusCodeEquals(404);
    $this->drupalGet('admin/config/regional/business-calendar/manage/no_such_calendar/holidays/add');
    $this->assertSession()->statusCodeEquals(404);
    $this->drupalGet('admin/config/regional/business-calendar/manage/acme/holidays/Not-A-Machine-Name/edit');
    $this->assertSession()->statusCodeEquals(404);
  }

  /**
   * The permission is the only way in, and is marked as administrative.
   */
  public function testPermission(): void {
    $permissions = $this->container->get('user.permissions')->getPermissions();
    $this->assertArrayHasKey('administer business calendars', $permissions);
    $this->assertSame('business_calendar', $permissions['administer business calendars']['provider']);
  }

}
