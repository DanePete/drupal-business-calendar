<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Preset;

use Drupal\business_calendar\BusinessCalendarInterface;

/**
 * Finds holiday presets and turns them into calendars.
 *
 * Presets live in MODULE.business_calendar_presets.yml files; see this
 * module's own file for the format. An imported preset becomes an ordinary
 * calendar that the administrator then edits; it keeps no link to the
 * preset, so a later module update never changes an imported calendar.
 */
interface PresetRepositoryInterface {

  /**
   * Returns every preset, keyed by ID and sorted by label.
   *
   * @return array<string, \Drupal\business_calendar\Preset\Preset>
   *   The presets.
   */
  public function getPresets(): array;

  /**
   * Returns one preset, or NULL when there is none with that ID.
   */
  public function getPreset(string $id): ?Preset;

  /**
   * Creates an unsaved calendar from a preset.
   *
   * @param string $presetId
   *   The preset ID.
   * @param string $calendarId
   *   The new calendar's machine name.
   * @param array<string, mixed> $overrides
   *   Entity values that replace the preset's, such as "label" or "timezone".
   *
   * @return \Drupal\business_calendar\BusinessCalendarInterface
   *   The calendar, validated but not saved.
   *
   * @throws \InvalidArgumentException
   *   When the preset does not exist or the resulting calendar is invalid; the
   *   message lists the validation errors.
   */
  public function createCalendar(string $presetId, string $calendarId, array $overrides = []): BusinessCalendarInterface;

}
