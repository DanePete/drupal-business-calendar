<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Preset;

/**
 * A holiday preset: a ready-made calendar an administrator can import.
 */
final class Preset {

  /**
   * Constructs a preset.
   *
   * @param string $id
   *   The preset ID, unique across modules.
   * @param string $provider
   *   The module that ships it.
   * @param string $label
   *   The human-readable name (untranslated, as written in the YAML file).
   * @param string $description
   *   What the preset covers and how it observes weekends.
   * @param list<array{title: string, url: string}> $sources
   *   The official sources its dates follow.
   * @param array<string, mixed> $values
   *   Business calendar entity values, without an ID.
   * @param string $langcode
   *   The language the preset's texts are written in.
   */
  public function __construct(
    public readonly string $id,
    public readonly string $provider,
    public readonly string $label,
    public readonly string $description,
    public readonly array $sources,
    public readonly array $values,
    public readonly string $langcode = 'en',
  ) {}

}
