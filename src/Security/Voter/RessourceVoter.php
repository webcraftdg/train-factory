<?php

namespace App\Security\Voter;

use App\Entity\Organization;
use App\Entity\User;
use App\Enum\Visibility;
use App\Interface\OrganizationRessourceInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\User\UserInterface;

final class RessourceVoter extends Voter
{
    public const VIEW = 'RESOURCE_VIEW';
    public const EDIT = 'RESOURCE_EDIT';
    public const DELETE = 'RESOURCE_DELETE';
    public const SHARE = 'RESOURCE_SHARE';
    public const DUPLICATE = 'RESOURCE_DUPLICATE';

    public function __construct(
        private readonly Security $security
    )
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [
            self::VIEW,
            self::EDIT,
            self::DELETE,
            self::SHARE,
            self::DUPLICATE,
        ]) && $subject instanceof OrganizationRessourceInterface;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        /** @var User $user */
        $user = $token->getUser();
        $success = false;
        // if the user is anonymous, do not grant access
        if ($user instanceof User && $user->isActive() === true) {
            /**@var Organization $organization */
            $organization = $user->getOrganization();
            if ($this->security->isGranted(User::ROLE_SUPER_ADMIN) === true) {
                $success = true;
            } elseif($organization instanceof Organization && $organization->isActive() === true) {
                $success = $this->checkOrganization(
                    attribute:$attribute,
                    subject: $subject,
                    user: $user,
                    organization: $organization
                );
            }
        }
        if ($success === false) {
            $vote?->addReason('Resource access denied');
        }

        return $success;
    }

    /**
     * chek organization
     *
     * @param  string                                        $attribute
     * @param  \App\Interface\OrganizationRessourceInterface $subject
     * @param  \App\Entity\User                              $user
     * @param  \App\Entity\Organization                      $organization
     *
     * @return bool
     */
    protected function checkOrganization(
        string $attribute,
        OrganizationRessourceInterface $subject,
        User $user,
        Organization $organization
    ) : bool
    {
        $success = false;
        $subjectUser = $subject->getUser();
        $subjetOrganization = $subject->getOrganization();
        $subjectVisibility = $subject->getVisibility();
        if ($subjetOrganization === null && $subjectVisibility === Visibility::GLOBAL && in_array($attribute, [self::VIEW, self::DUPLICATE]) === true) {
            $success = true;
        } elseif ($subjectVisibility !== Visibility::GLOBAL && $subjetOrganization instanceof Organization && $organization->getId() !== null && $subjetOrganization->getId() === $organization->getId()) {
            if ($this->security->isGranted(User::ROLE_ADMIN) === true || ($subjectUser instanceof User && $subjectUser->getId() !== null && $subjectUser->getId() === $user->getId())) {
                $success = true;
            } else {
                if ($subjectVisibility === Visibility::ORGANIZATION && in_array($attribute, [self::VIEW, self::DUPLICATE])) {
                    $success = true;
                }
            }
        }
        return $success;
    }
}
