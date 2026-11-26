<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Checks that a holiday rule's settings form a valid rule.
 *
 * The messages come from HolidayRule::validate(), which every other entry
 * point (forms, preset import, the API) also uses.
 *
 * @see \Drupal\business_calendar\Model\HolidayRule::validate()
 */
#[Constraint(
  id: 'BusinessCalendarHolidayRule',
  label: new TranslatableMarkup('Valid holiday rule', [], ['context' => 'Validation']),
)]
class HolidayRuleConstraint extends SymfonyConstraint {
}
