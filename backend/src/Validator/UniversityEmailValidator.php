<?php

namespace App\Validator;

use App\Repository\UniversityDomainRepository;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

class UniversityEmailValidator extends ConstraintValidator
{
    public function __construct(private readonly UniversityDomainRepository $domains)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof UniversityEmail) {
            throw new UnexpectedTypeException($constraint, UniversityEmail::class);
        }

        if (null === $value || '' === $value) {
            return;
        }

        if (!\is_string($value)) {
            throw new UnexpectedValueException($value, 'string');
        }

        // Depende solo del dominio, nunca de si ese correo tiene cuenta: si no,
        // el registro diría quién está dado de alta.
        $domain = $this->domains->findOneByEmail($value);

        if (null === $domain) {
            $this->context->buildViolation($constraint->message)->addViolation();
        } elseif (!$domain->getKind()->canRegister()) {
            $this->context->buildViolation($constraint->staffMessage)->addViolation();
        }
    }
}
