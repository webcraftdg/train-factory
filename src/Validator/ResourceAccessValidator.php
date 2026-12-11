<?php

namespace App\Validator;

use App\Interface\OrganizationRessourceInterface;
use App\Security\Voter\ResourceVoter;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class ResourceAccessValidator
{
    public function __construct(
        private readonly AuthorizationCheckerInterface $authorizationChecker
    ) {}

    public function validate(
        OrganizationRessourceInterface $entity,
        string $permission,
        string $path
    ): array
    {
        $error = [];
        $message = match ($permission) {
            ResourceVoter::VIEW => 'Vous ne disposez pas des droits nécessaires pour consulter cette ressource.',
            ResourceVoter::EDIT => 'Vous pouvez utiliser cette ressource si elle est accessible, mais vous ne pouvez pas la modifier.',
            ResourceVoter::DELETE => 'Vous ne disposez pas des droits nécessaires pour supprimer cette ressource.',
            ResourceVoter::DUPLICATE => 'Vous ne disposez pas des droits nécessaires pour dupliquer cette ressource.',
            ResourceVoter::SHARE => 'Vous ne disposez pas des droits nécessaires pour partager cette ressource.',
            default => 'Vous ne disposez pas des droits nécessaires pour cette opération.'
        };
        if ($this->authorizationChecker->isGranted($permission, $entity) === false) {
            $error[] = [
                'path' => $path,
                'message' => $message,
                'code' => 403
            ];
        }

        return $error;
    }

    public function isGranted(
        OrganizationRessourceInterface $entity,
        string $permission
    ): bool
    {
        return $this->authorizationChecker->isGranted(
            $permission,
            $entity
        );
    }
}
