<?php

declare(strict_types=1);

namespace Drupal\Tests\business_calendar\Kernel;

use Drupal\business_calendar\BusinessCalendarCalculator;
use Drupal\business_calendar\Entity\BusinessCalendar;
use Drupal\business_calendar\Model\Holiday;
use Drupal\Core\Config\Entity\ConfigEntityStorageInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\language\ConfigurableLanguageManagerInterface;
use Drupal\language\Entity\ConfigurableLanguage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that translated holiday names are computed and cached per language.
 */
#[CoversClass(BusinessCalendarCalculator::class)]
#[Group('business_calendar')]
#[RunTestsInSeparateProcesses]
final class TranslationTest extends BusinessCalendarKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'language', 'business_calendar'];

  /**
   * A French override of a rule's name reaches French results only.
   */
  public function testTranslatedLabels(): void {
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('fr')->save();
    $this->createCalendar('acme', [
      [
        'id' => 'christmas_day',
        'label' => 'Christmas Day',
        'type' => 'fixed',
        'month' => 12,
        'day' => 25,
        'observance' => 'none',
      ],
    ]);
    $language_manager = $this->container->get('language_manager');
    $this->assertInstanceOf(ConfigurableLanguageManagerInterface::class, $language_manager);
    $language_manager->getLanguageConfigOverride('fr', 'business_calendar.business_calendar.acme')
      ->set('holidays', ['christmas_day' => ['label' => 'Noël']])
      ->save();

    $labels = fn (): array => array_map(static fn (Holiday $holiday): string => $holiday->label, $this->calculator->holidaysForYear($this->loadCalendar('acme'), 2026));
    $this->assertSame(['Christmas Day'], $labels());

    $french = $language_manager->getLanguage('fr');
    $this->assertNotNull($french);
    $language_manager->setConfigOverrideLanguage($french);
    $this->container->get('language.default')->set($french);
    $language_manager->reset();
    $this->assertSame('fr', $language_manager->getCurrentLanguage(LanguageInterface::TYPE_INTERFACE)->getId());
    $this->assertSame(['Noël'], $labels());

    // The English results, cached first, are untouched.
    $english = $language_manager->getLanguage('en');
    $this->assertNotNull($english);
    $language_manager->setConfigOverrideLanguage($english);
    $this->container->get('language.default')->set($english);
    $language_manager->reset();
    $this->assertSame(['Christmas Day'], $labels());

    // Override-free loading, as the admin forms do, sees the original.
    $storage = $this->container->get('entity_type.manager')->getStorage('business_calendar');
    $this->assertInstanceOf(ConfigEntityStorageInterface::class, $storage);
    $original = $storage->loadOverrideFree('acme');
    $this->assertInstanceOf(BusinessCalendar::class, $original);
    $this->assertSame('Christmas Day', $original->getRule('christmas_day')?->label);
  }

  /**
   * Deleting a rule leaves every other rule's translation attached to it.
   *
   * Written against the stored structure, whatever it is: the French
   * override is a copy of the stored holidays with each label translated, as
   * the configuration translation UI would save it.
   */
  public function testTranslationsSurviveRuleDeletion(): void {
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('fr')->save();
    $calendar = $this->createCalendar('acme', [
      [
        'id' => 'new_years_day',
        'label' => "New Year's Day",
        'type' => 'fixed',
        'month' => 1,
        'day' => 1,
        'observance' => 'none',
      ],
      [
        'id' => 'christmas_day',
        'label' => 'Christmas Day',
        'type' => 'fixed',
        'month' => 12,
        'day' => 25,
        'observance' => 'none',
      ],
      [
        'id' => 'boxing_day',
        'label' => 'Boxing Day',
        'type' => 'fixed',
        'month' => 12,
        'day' => 26,
        'observance' => 'none',
      ],
    ]);
    $french = ["New Year's Day" => "Jour de l'an", 'Christmas Day' => 'Noël', 'Boxing Day' => 'Lendemain de Noël'];
    $override = [];
    foreach ($this->config('business_calendar.business_calendar.acme')->get('holidays') as $key => $rule) {
      $override[$key] = ['label' => $french[$rule['label']]];
    }
    $language_manager = $this->container->get('language_manager');
    $this->assertInstanceOf(ConfigurableLanguageManagerInterface::class, $language_manager);
    $language_manager->getLanguageConfigOverride('fr', 'business_calendar.business_calendar.acme')
      ->set('holidays', $override)
      ->save();

    // An administrator deletes the first rule, as the delete form does.
    $calendar->removeRule('new_years_day')->save();

    $french_language = $language_manager->getLanguage('fr');
    $this->assertNotNull($french_language);
    $language_manager->setConfigOverrideLanguage($french_language);
    $this->container->get('language.default')->set($french_language);
    $language_manager->reset();
    $labels = [];
    foreach ($this->calculator->holidaysForYear($this->loadCalendar('acme'), 2026) as $holiday) {
      $labels[$holiday->ruleId] = $holiday->label;
    }
    $this->assertSame(['christmas_day' => 'Noël', 'boxing_day' => 'Lendemain de Noël'], $labels);
  }

  /**
   * An imported preset is in its own language, whatever the interface's.
   */
  public function testPresetLanguage(): void {
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('fr')->save();
    $language_manager = $this->container->get('language_manager');
    $french = $language_manager->getLanguage('fr');
    $this->assertNotNull($french);
    $this->container->get('language.default')->set($french);
    $language_manager->reset();
    $this->assertSame('fr', $language_manager->getCurrentLanguage()->getId());
    $calendar = $this->container->get('business_calendar.preset_repository')->createCalendar('us_federal', 'acme');
    $this->assertSame('en', $calendar->language()->getId());
    $calendar->save();
    $this->assertSame('en', $this->config('business_calendar.business_calendar.acme')->get('langcode'));
  }

}
