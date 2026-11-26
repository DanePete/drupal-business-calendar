<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\FunctionalJavascript;

use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use Drupal\Tests\business_calendar\Traits\CoreAdminThemesTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Runs axe-core's WCAG 2.2 A and AA rules on every admin screen.
 *
 * The screens are checked under each administration theme core ships
 * (Claro and Default Admin on Drupal 11, Default Admin on Drupal 12).
 *
 * The axe-core library ships with core's JavaScript development dependencies
 * (core/node_modules). Where those are not installed the test is skipped with
 * a message, because there is nothing to run the checks with.
 */
#[Group('business_calendar')]
#[RunTestsInSeparateProcesses]
final class AccessibilityTest extends WebDriverTestBase {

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
   * No screen has an axe violation within the page content.
   */
  public function testNoViolations(): void {
    $axe = DRUPAL_ROOT . '/core/node_modules/axe-core/axe.min.js';
    if (!is_file($axe)) {
      $this->markTestSkipped('axe-core is not installed in core/node_modules; run yarn install in core to enable this test.');
    }
    $source = (string) file_get_contents($axe);

    $repository = $this->container->get('business_calendar.preset_repository');
    $repository->createCalendar('uk_england_wales', 'acme', ['label' => 'Acme warehouse'])->save();
    $this->drupalLogin($this->drupalCreateUser([
      'administer business calendars',
      'view the administration theme',
      'access administration pages',
    ]));

    $screens = [
      'admin/config/regional/business-calendar',
      'admin/config/regional/business-calendar/add',
      'admin/config/regional/business-calendar/import',
      'admin/config/regional/business-calendar/manage/acme',
      'admin/config/regional/business-calendar/manage/acme/holidays/add',
      'admin/config/regional/business-calendar/manage/acme/holidays/christmas_day/edit',
      'admin/config/regional/business-calendar/manage/acme/holidays/boxing_day/delete',
    ];
    $found = [];
    foreach ($this->coreAdminThemes() as $theme) {
      $this->useAdminTheme($theme);
      foreach ($screens as $path) {
        $this->drupalGet($path);
        $this->assertPageTheme($theme, "$path is shown in $theme.");
        foreach ($this->violations($source) as $violation) {
          $found[] = "$theme $path: $violation";
        }
      }
    }
    $this->assertSame([], $found);

    // The harness itself works: an image without alternative text fails.
    $this->getSession()->executeScript("document.querySelector('main').insertAdjacentHTML('beforeend', '<img src=\"logo.png\">');");
    $this->assertStringStartsWith('image-alt:', implode("\n", $this->violations($source)));
  }

  /**
   * Runs axe on the page's main content and returns its violations.
   *
   * @return list<string>
   *   One line per violated rule, with the offending elements.
   */
  private function violations(string $source): array {
    $this->getSession()->executeScript($source);
    // The module's output is the main content; the theme's chrome is core's
    // to test.
    $this->getSession()->executeScript(<<<'JS'
      window.businessCalendarAxe = null;
      axe.run(document.querySelector('main') || document, {
        runOnly: {type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']}
      }).then(function (results) {
        window.businessCalendarAxe = results.violations.map(function (v) {
          return v.id + ': ' + v.nodes.map(function (n) { return n.target.join(' '); }).join(', ');
        });
      });
      JS);
    $this->assertTrue($this->getSession()->wait(20000, 'window.businessCalendarAxe !== null'), 'axe finished.');
    return array_values(array_map('strval', (array) $this->getSession()->evaluateScript('window.businessCalendarAxe')));
  }

}
