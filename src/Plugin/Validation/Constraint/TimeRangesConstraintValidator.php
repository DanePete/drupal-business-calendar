<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Plugin\Validation\Constraint;

use Drupal\business_calendar\Model\HolidayRule;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the BusinessCalendarTimeRanges constraint.
 */
class TimeRangesConstraintValidator extends ConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    assert($constraint instanceof TimeRangesConstraint);
    if ($value === NULL) {
      return;
    }
    foreach (HolidayRule::hoursProblems($value) as $message) {
      $this->context->buildViolation($message->getUntranslatedString(), $message->getArguments())->addViolation();
    }
  }

}
