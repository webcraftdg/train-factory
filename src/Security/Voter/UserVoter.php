<?php

namespace App\Security\Voter;

use App\Entity\Organization;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use App\Entity\User;

final class UserVoter extends Voter
{
    public const EDIT = 'USER_EDIT';
    public const VIEW = 'USER_VIEW';
    public const DELETE = 'USER_DELETE';
    public const REQUEST_DELETION = 'USER_REQUEST_DELETION';
    public const CANCEL_DELETION = 'USER_CANCEL_DELETION';



    public function __construct(
        private readonly Security $security
    )
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        // replace with your own logic
        // https://symfony.com/doc/current/security/voters.html
        return in_array($attribute, [self::EDIT, self::VIEW, self::DELETE, self::REQUEST_DELETION, self::CANCEL_DELETION], true) === true
            && $subject instanceof \App\Entity\User;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        /**@var User $user */
        $user = $token->getUser();
        $success = false;
        if ($user instanceof User && $user->isActive() === true) {
            $success = $this->manageAccess(attribute: $attribute, user: $user, subject: $subject);
        }
        if ($success === false) {
            $vote?->addReason('User management access denied');
        }
        return $success;
    }

    private function manageAccess(
        string $attribute,
        User $user,
        User $subject
    ) : bool
    {
        $success = false;
        $organization = $user->getOrganization();
        if (in_array($attribute, [self::DELETE, self::CANCEL_DELETION], true) && (
                $user->getId() === $subject->getId() || in_array(User::ROLE_SUPER_ADMIN, $subject->getRoles(), true)
            )
        ) {
            $success = false;
        } elseif ($attribute === self::REQUEST_DELETION) {
            $success = $user->getId() !== null && $user->getId() === $subject->getId() && !$this->security->isGranted(User::ROLE_SUPER_ADMIN);
        } elseif ($this->security->isGranted(User::ROLE_SUPER_ADMIN) === true) {
            $success = true;
        } elseif($this->security->isGranted(User::ROLE_ADMIN) === true &&
                in_array(User::ROLE_ADMIN, $subject->getRoles(), true) === false &&
                $user->getId() !== $subject->getId()) {
                $subjetOrganization = $subject->getOrganization();
                if ($subjetOrganization instanceof Organization &&
                    $organization instanceof Organization &&
                    $organization->getId() !== null &&
                    $organization->getId() === $subjetOrganization->getId()
                ) {
                    $success = true;
                }
        } elseif (
            in_array($attribute, [self::VIEW, self::EDIT], true) === true &&
            $user->getId() === $subject->getId()
        ) {
            $success = true;
        }

        if ($success === true && $attribute === self::DELETE) {
            $success = $this->canDelete($user, $subject);
        }
        return $success;
    }

    private function canDelete(User $user, User $subject): bool
    {
        $isSuperAdmin = $this->security->isGranted(User::ROLE_SUPER_ADMIN);

        return $user->getId() !== $subject->getId()
            && !in_array(User::ROLE_SUPER_ADMIN, $subject->getRoles(), true)
            && ($isSuperAdmin || $subject->isActive() === false);
    }
}
