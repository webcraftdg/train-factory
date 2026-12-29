<?php

namespace App\Validator;

use App\Entity\User;
use App\Enum\Visibility;
use App\Interface\OrganizationRessourceInterface;
use App\Security\Voter\ResourceVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

class ResourceVisibilityValidator extends ConstraintValidator
{
    public function __construct(
        private readonly Security $security,
        private readonly EntityManagerInterface $entityManager
    ) {}

    public function validate(
        mixed $value,
        Constraint $constraint
    ): void {

        if ($this->security->isGranted(User::ROLE_SUPER_ADMIN)) {
            return;
        }

        if ($value instanceof OrganizationRessourceInterface) {
            if ($value->getVisibility() === Visibility::GLOBAL) {
                $this->context
                    ->buildViolation($constraint->message)
                    ->atPath('visibility')
                    ->addViolation();
            }

            return;
        }

        if (!is_array($value)) {
            return;
        }

        $visibility = $value['visibility'] ?? null;
        $id = $value['id'] ?? null;

        if ($visibility !== Visibility::GLOBAL) {
            return;
        }

        $resource = $id !== null
            ? $this->entityManager->find(
                $constraint->entityClass,
                $id
            )
            : null;

        if (
            !$resource instanceof OrganizationRessourceInterface
            || $resource->getVisibility() !== Visibility::GLOBAL
            || !$this->security->isGranted(
                ResourceVoter::VIEW,
                $resource
            )
        ) {
            $this->context
                ->buildViolation($constraint->message)
                ->atPath('[visibility]')
                ->addViolation();
        }
    }
}
