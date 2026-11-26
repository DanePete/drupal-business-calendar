<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Checks a calendar's weekend: distinct ISO weekdays, at most six.
 *
 * Seven weekend days would leave observance no working day to move a holiday
 * to.
 */
#[Constraint(
  id: 'BusinessCalendarWeekend',
  label: new TranslatableMarkup('Valid weekend days', [], ['context' => 'Validation']),
)]
class WeekendConstraint extends SymfonyConstraint {

  #[HasNamedArguments]
  public function __construct(
    mixed $options = NULL,
    public string $invalidMessage = 'Weekend days must be numbers from 1 (Monday) to 7 (Sunday), each listed once.',
    public string $tooManyMessage = 'A weekend can have at most six days.',
    ?array $groups = NULL,
    mixed $payload = NULL,
  ) {
    parent::__construct($options, $groups, $payload);
  }

}
