<?php

namespace App\Validator;

use App\Repository\UniversityRepository;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

class UniversityEmailValidator extends ConstraintValidator
{
    public function __construct(private readonly UniversityRepository $universityRepo)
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

        // El dominio debe pertenecer a una universidad registrada
        $domain = substr((string) strrchr($value, '@'), 1);
        $exists = '' !== $domain && null !== $this->universityRepo->findOneByEmailDomain($domain);

        if (!$exists) {
            $this->context->buildViolation($constraint->message)
                ->addViolation();
        }
    }
}
