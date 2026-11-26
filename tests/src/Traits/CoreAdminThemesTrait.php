<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Traits;

/**
 * Runs a browser check under each administration theme core ships.
 *
 * Drupal 11 ships Claro and, from 11.3, Default Admin; Drupal 12 ships only
 * Default Admin (Claro moved to contrib). Tests loop over whichever of the
 * two this core has, so they run unchanged on both majors.
 */
trait CoreAdminThemesTrait {

  /**
   * Returns the core administration themes present on this site.
   *
   * @return list<string>
   *   Theme machine names, Claro first where it exists.
   */
  protected function coreAdminThemes(): array {
    $available = $this->container->get('extension.list.theme')->reset()->getList();
    $themes = array_values(array_filter(['claro', 'default_admin'], static fn (string $theme): bool => isset($available[$theme])));
    $this->assertNotSame([], $themes, 'Core ships at least one administration theme.');
    return $themes;
  }

  /**
   * Asserts that the current page is shown in a theme.
   *
   * Checks for the theme's own stylesheets, which every page in it loads
   * (tests run with CSS aggregation off); pages without JavaScript have no
   * drupalSettings to ask.
   */
  protected function assertPageTheme(string $theme, string $message = ''): void {
    $script = "!!document.querySelector('link[rel=\"stylesheet\"][href*=\"/themes/$theme/\"]')";
    $this->assertTrue($this->getSession()->evaluateScript($script), $message);
  }

  /**
   * Installs a theme and makes it the administration theme.
   */
  protected function useAdminTheme(string $theme): void {
    $this->container->get('theme_installer')->install([$theme]);
    $this->config('system.theme')->set('admin', $theme)->save();
  }

}
