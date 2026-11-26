<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Checks a day's opening hours: valid times, in order, with gaps.
 *
 * @see \Drupal\business_calendar\Model\HolidayRule::hoursProblems()
 */
#[Constraint(
  id: 'BusinessCalendarTimeRanges',
  label: new TranslatableMarkup('Valid opening hours', [], ['context' => 'Validation']),
)]
class TimeRangesConstraint extends SymfonyConstraint {
}
