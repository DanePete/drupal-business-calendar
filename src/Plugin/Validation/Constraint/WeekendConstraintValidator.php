<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Plugin\Validation\Constraint;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the BusinessCalendarWeekend constraint.
 */
class WeekendConstraintValidator extends ConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    assert($constraint instanceof WeekendConstraint);
    if ($value === NULL) {
      return;
    }
    if (!is_array($value) || !array_is_list($value)) {
      $this->context->addViolation($constraint->invalidMessage);
      return;
    }
    foreach ($value as $weekday) {
      if (!is_int($weekday) || $weekday < 1 || $weekday > 7) {
        $this->context->addViolation($constraint->invalidMessage);
        return;
      }
    }
    if (count(array_unique($value)) !== count($value)) {
      $this->context->addViolation($constraint->invalidMessage);
    }
    elseif (count($value) > 6) {
      $this->context->addViolation($constraint->tooManyMessage);
    }
  }

}
