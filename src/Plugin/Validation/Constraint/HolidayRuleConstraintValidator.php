<?php

declare(strict_types=1);

namespace Drupal\business_calendar\Plugin\Validation\Constraint;

use Drupal\business_calendar\Model\HolidayRule;
use Drupal\Core\TypedData\TypedDataInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * Validates the BusinessCalendarHolidayRule constraint.
 *
 * Rules are stored keyed by machine name, so the machine name is the key of
 * the mapping being validated.
 */
class HolidayRuleConstraintValidator extends ConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    assert($constraint instanceof HolidayRuleConstraint);
    if ($value === NULL) {
      return;
    }
    if (!is_array($value)) {
      throw new UnexpectedTypeException($value, 'array');
    }
    $object = $this->context->getObject();
    $id = $object instanceof TypedDataInterface ? (string) $object->getName() : '';
    foreach (HolidayRule::validate(['id' => $id] + $value) as $problem) {
      // The machine name is the mapping's key, so its problem belongs to the
      // mapping itself.
      $builder = $this->context->buildViolation($problem['message']->getUntranslatedString(), $problem['message']->getArguments());
      if ($problem['path'] !== 'id') {
        $builder->atPath($problem['path']);
      }
      $builder->addViolation();
    }
  }

}
