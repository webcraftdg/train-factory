<?php

namespace App\Service;

use App\Entity\Notification;
use App\Entity\User;
use App\Enum\NotificationActionStatus;
use App\Enum\NotificationStatus;
use App\Enum\NotificationType;
use App\Enum\Visibility;
use App\Exception\HttpException;
use App\Model\Notification\AccountDeletionRequestPayload;
use App\Repository\NotificationRepository;
use App\Repository\UserRepository;
use App\Security\Voter\UserVoter;
use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

class AccountDeletionService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly NotificationRepository $notificationRepository,
        private readonly NotificationService $notificationService,
        private readonly UserRepository $userRepository,
        private readonly RefreshTokenService $refreshTokenService,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
    ) {
    }

    public function delete(User $user, User $currentUser): void
    {
        $notification = $this->notificationRepository
            ->findPendingAccountDeletionRequest($user->getId());

        $this->entityManager->wrapInTransaction(
            function () use ($user, $currentUser, $notification): void {

                if ($notification !== null) {
                    $this->entityManager->refresh(
                        $notification,
                        LockMode::PESSIMISTIC_WRITE
                    );
                }

                $this->entityManager->refresh(
                    $user,
                    LockMode::PESSIMISTIC_WRITE
                );

                $organization = $user->getOrganization();

                if ($organization !== null) {
                    $this->entityManager->lock(
                        $organization,
                        LockMode::PESSIMISTIC_WRITE
                    );
                }

                if (!$this->authorizationChecker->isGranted(
                    UserVoter::DELETE,
                    $user
                )) {
                    throw new HttpException(
                        'Suppression non autorisée.',
                        Response::HTTP_FORBIDDEN
                    );
                }

                $currentRequest = $this->notificationRepository
                    ->findPendingAccountDeletionRequest($user->getId());

                if ($currentRequest?->getId() !== $notification?->getId()) {
                    throw new HttpException(
                        'La demande de suppression a changé. Veuillez réessayer.',
                        Response::HTTP_CONFLICT
                    );
                }

                if ($notification !== null) {
                    $this->completeRequest($notification);
                }

                $this->transferResources($user, $currentUser);

                $this->refreshTokenService->revokeAll($user);

                $this->notificationService->create(
                    $user->getEmail(),
                    NotificationType::ACCOUNT_DELETED,
                    [
                        'firstname' => $user->getFirstname(),
                        'lastname' => $user->getLastname(),
                    ]
                )->setActionStatus(NotificationActionStatus::COMPLETED);

                $this->notifyEmptyOrganization($user, $currentUser);
                $this->entityManager->remove($user);
            }
        );
    }

    private function completeRequest(Notification $notification): void
    {
        $payload = AccountDeletionRequestPayload::fromArray(
            $notification->getPayload()
        );

        if (
            $notification->getActionStatus() !== NotificationActionStatus::PENDING
            || $notification->getStatus() === NotificationStatus::PROCESSING
        ) {
            throw new HttpException(
                'Cette demande ne peut pas être traitée actuellement.',
                Response::HTTP_CONFLICT
            );
        }

        if ($payload->getDateEligible() > new DateTimeImmutable()) {
            throw new HttpException(
                'Le délai de réflexion n’est pas terminé.',
                Response::HTTP_CONFLICT
            );
        }

        $payload->setCancellationTokenHash(null);

        $notification
            ->setPayload($payload->toArray())
            ->setActionStatus(NotificationActionStatus::COMPLETED);

        if (in_array(
            $notification->getStatus(),
            [NotificationStatus::PENDING, NotificationStatus::ERROR],
            true
        )) {
            $this->notificationService->cancel($notification);
        }
    }

    private function transferResources(
        User $user,
        User $currentUser
    ): void {
        $collections = [
            $user->getSessions(),
            $user->getBlocks(),
            $user->getActivities(),
            $user->getExercises(),
            $user->getSessionPlannings(),
        ];

        $newOwner = null;

        foreach ($collections as $collection) {
            foreach ($collection as $resource) {
                $newOwner ??= $this->resolveNewOwner($user, $currentUser);

                $resource->setUser($newOwner);

                if ($newOwner->getOrganization() === null) {
                    $resource->setVisibility(Visibility::PRIVATE);
                } elseif ($resource->getVisibility() === Visibility::PRIVATE) {
                    $resource->setVisibility(Visibility::ORGANIZATION);
                }
            }
        }
    }

    private function resolveNewOwner(
        User $user,
        User $currentUser
    ): User {
        $organization = $user->getOrganization();
        if ($organization === null) {
            throw new HttpException(
                'Organisation introuvable.',
                Response::HTTP_CONFLICT
            );
        }
        $newOwner = $currentUser;
        if ($currentUser->getOrganization()?->getId() !== $organization->getId()) {
            $newOwner = $this->userRepository->findActiveByRole(
                User::ROLE_ADMIN,
                $organization,
                $user->getId()
            );

            if ($newOwner === null && $this->authorizationChecker->isGranted(User::ROLE_SUPER_ADMIN)) {
                $newOwner = $currentUser;
            }
        }
        if ($newOwner === null) {
            throw new HttpException(
                'Aucun responsable disponible pour récupérer les ressources.',
                Response::HTTP_CONFLICT
            );
        }
        return $newOwner;
    }

    private function notifyEmptyOrganization(
        User $user,
        User $currentUser
    ): void {
        $organization = $user->getOrganization();

        if (
            $organization !== null
            && $this->userRepository->count([
                'organization' => $organization
            ]) === 1
        ) {
            $this->notificationService->create(
                $currentUser->getEmail(),
                NotificationType::ORGANIZATION_EMPTY,
                [
                    'organizationId' => $organization->getId(),
                    'organizationName' => $organization->getName(),
                ]
            )->setActionStatus(NotificationActionStatus::COMPLETED);
        }
    }
}
