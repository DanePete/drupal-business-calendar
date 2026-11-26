<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\FunctionalJavascript;

use Drupal\business_calendar\Entity\BusinessCalendar;
use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\Tests\business_calendar\Traits\CoreAdminThemesTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Checks every admin screen at desktop and phone widths in each admin theme.
 *
 * Each screen must fit a 375-pixel-wide viewport without the page itself
 * scrolling sideways (tables may scroll inside their own container), and
 * keyboard focus must be visible. The checks run under each administration
 * theme core ships (Claro and Default Admin on Drupal 11, Default Admin on
 * Drupal 12), and once more right to left. Screenshots of each screen are
 * written to the browser output directory for the design review.
 */
#[Group('business_calendar')]
#[RunTestsInSeparateProcesses]
final class ResponsiveScreensTest extends WebDriverTestBase {

  use CoreAdminThemesTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['business_calendar', 'block'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The admin screens, keyed by a short name for screenshots.
   */
  private const SCREENS = [
    'list' => 'admin/config/regional/business-calendar',
    'edit' => 'admin/config/regional/business-calendar/manage/acme',
    'rule' => 'admin/config/regional/business-calendar/manage/acme/holidays/christmas_day/edit',
    'add-rule' => 'admin/config/regional/business-calendar/manage/acme/holidays/add',
    'delete-rule' => 'admin/config/regional/business-calendar/manage/acme/holidays/boxing_day/delete',
    'import' => 'admin/config/regional/business-calendar/import',
    'add' => 'admin/config/regional/business-calendar/add',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $calendar = $this->container->get('business_calendar.preset_repository')->createCalendar('uk_england_wales', 'acme', ['label' => 'Acme warehouse']);
    $calendar->save();
    BusinessCalendar::create(['id' => 'northwind', 'label' => 'Northwind office', 'timezone' => 'America/Chicago'])->save();
    $this->drupalLogin($this->drupalCreateUser([
      'administer business calendars',
      'view the administration theme',
      'access administration pages',
    ]));
  }

  /**
   * Every screen fits a phone and shows keyboard focus, in each theme.
   */
  public function testScreens(): void {
    $overflowing = [];
    $unfocused = [];
    foreach ($this->coreAdminThemes() as $theme) {
      $this->useAdminTheme($theme);
      $overflowing = array_merge($overflowing, $this->overflowingScreens($theme, $theme));

      // Keyboard focus is visible on the form's first field.
      $this->getSession()->resizeWindow(1280, 900);
      $this->drupalGet('admin/config/regional/business-calendar/manage/acme/holidays/add');
      $this->getSession()->getPage()->findField('label')?->focus();
      $outline = (string) $this->getSession()->evaluateScript("(function () { var s = getComputedStyle(document.activeElement); return s.outlineStyle + ' ' + s.boxShadow; })()");
      if ($outline === 'none none') {
        $unfocused[] = $theme;
      }
    }
    $this->assertSame([], $overflowing, 'No screen scrolls sideways.');
    $this->assertSame([], $unfocused, 'The focused field has a visible focus style.');
  }

  /**
   * Every screen also fits a phone when the site is right to left.
   */
  public function testRightToLeft(): void {
    $this->container->get('module_installer')->install(['language']);
    $this->rebuildContainer();
    ConfigurableLanguage::createFromLangcode('ar')->save();
    $this->config('system.site')->set('default_langcode', 'ar')->save();
    // Default Admin is on both majors; it is the one Drupal 12 ships.
    $theme = 'default_admin';
    $this->assertContains($theme, $this->coreAdminThemes());
    $this->useAdminTheme($theme);

    $this->drupalGet(self::SCREENS['list']);
    $this->assertSame('rtl', $this->getSession()->evaluateScript('document.documentElement.dir'));
    $this->assertSame([], $this->overflowingScreens($theme, "$theme-rtl"), 'No screen scrolls sideways right to left.');
  }

  /**
   * Visits every screen at desktop and phone widths.
   *
   * @param string $theme
   *   The administration theme the screens must be shown in.
   * @param string $prefix
   *   A prefix for the screenshot names.
   *
   * @return list<string>
   *   The screens that scroll sideways, with by how much.
   */
  private function overflowingScreens(string $theme, string $prefix): array {
    $directory = getenv('BROWSERTEST_OUTPUT_DIRECTORY') ?: NULL;
    $overflowing = [];
    foreach ([[1280, 900, 'desktop'], [375, 812, 'phone']] as [$width, $height, $label]) {
      $this->getSession()->resizeWindow($width, $height);
      foreach (self::SCREENS as $name => $path) {
        $this->drupalGet($path);
        $this->assertSession()->elementExists('css', 'main');
        $this->assertSession()->pageTextNotContains('The website encountered an unexpected error');
        $this->assertPageTheme($theme, "$path is shown in $theme.");
        if ($directory !== NULL && is_dir($directory)) {
          // Capture the whole page, not only what fits on screen.
          $full = (int) $this->getSession()->evaluateScript('document.documentElement.scrollHeight');
          $this->getSession()->resizeWindow($width, max($height, $full));
          $this->createScreenshot("$directory/business_calendar-$prefix-$name-$label.png");
          $this->getSession()->resizeWindow($width, $height);
        }
        $overflow = (int) $this->getSession()->evaluateScript('document.documentElement.scrollWidth - document.documentElement.clientWidth');
        if ($overflow > 1) {
          $overflowing[] = "$name in $prefix at {$width}px: {$overflow}px";
        }
      }
    }
    return $overflowing;
  }

}
