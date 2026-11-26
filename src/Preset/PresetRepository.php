<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Preset;

use Drupal\business_calendar\BusinessCalendarInterface;
use Drupal\Core\Discovery\YamlDiscovery;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Discovers holiday presets in MODULE.business_calendar_presets.yml files.
 *
 * Presets are read only on the admin import form and by Drush, so they are
 * parsed on demand and kept for the rest of the request, not cached.
 */
class PresetRepository implements PresetRepositoryInterface {

  /**
   * The presets found in this request.
   *
   * @var array<string, \Drupal\business_calendar\Preset\Preset>|null
   */
  protected ?array $presets = NULL;

  /**
   * Constructs the repository.
   *
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   Lists the installed modules' directories.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Creates calendar entities.
   * @param \Psr\Log\LoggerInterface $logger
   *   Reports presets that collide.
   */
  public function __construct(
    protected ModuleHandlerInterface $moduleHandler,
    protected EntityTypeManagerInterface $entityTypeManager,
    #[Autowire(service: 'logger.channel.business_calendar')]
    protected LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getPresets(): array {
    if ($this->presets !== NULL) {
      return $this->presets;
    }
    $presets = [];
    $discovery = new YamlDiscovery('business_calendar_presets', $this->moduleHandler->getModuleDirectories());
    foreach ($discovery->findAll() as $provider => $definitions) {
      foreach ($definitions as $id => $definition) {
        if (!is_array($definition) || !is_array($definition['calendar'] ?? NULL)) {
          continue;
        }
        $sources = [];
        foreach ($definition['sources'] ?? [] as $source) {
          if (is_array($source) && is_string($source['title'] ?? NULL) && is_string($source['url'] ?? NULL)) {
            $sources[] = ['title' => $source['title'], 'url' => $source['url']];
          }
        }
        if (isset($presets[(string) $id])) {
          // The first module to define a preset ID keeps it.
          $this->logger->warning('Holiday preset @id from @provider is ignored: @other already defines it.', [
            '@id' => $id,
            '@provider' => $provider,
            '@other' => $presets[(string) $id]->provider,
          ]);
          continue;
        }
        $presets[(string) $id] = new Preset(
          (string) $id,
          (string) $provider,
          (string) ($definition['label'] ?? $id),
          (string) ($definition['description'] ?? ''),
          $sources,
          $definition['calendar'],
          is_string($definition['langcode'] ?? NULL) ? $definition['langcode'] : 'en',
        );
      }
    }
    uasort($presets, static fn (Preset $a, Preset $b): int => strnatcasecmp($a->label, $b->label));
    return $this->presets = $presets;
  }

  /**
   * {@inheritdoc}
   */
  public function getPreset(string $id): ?Preset {
    return $this->getPresets()[$id] ?? NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function createCalendar(string $presetId, string $calendarId, array $overrides = []): BusinessCalendarInterface {
    $preset = $this->getPreset($presetId);
    if ($preset === NULL) {
      throw new \InvalidArgumentException(sprintf('There is no business calendar preset "%s".', $presetId));
    }
    // The texts are in the preset's language, whatever the interface
    // language is, so that configuration translation starts from the right
    // source.
    $values = ['id' => $calendarId] + $overrides + $preset->values + ['langcode' => $preset->langcode];
    unset($values['uuid']);
    $calendar = $this->entityTypeManager->getStorage('business_calendar')->create($values);
    assert($calendar instanceof BusinessCalendarInterface);
    $violations = $calendar->getTypedData()->validate();
    if ($violations->count() > 0) {
      $messages = [];
      foreach ($violations as $violation) {
        $messages[] = $violation->getPropertyPath() . ': ' . strip_tags((string) $violation->getMessage());
      }
      throw new \InvalidArgumentException(sprintf('Preset "%s" does not make a valid calendar: %s', $presetId, implode('; ', $messages)));
    }
    return $calendar;
  }

}
