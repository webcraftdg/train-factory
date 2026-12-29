<?php

namespace App\Service;

use App\Entity\Notification;
use App\Entity\User;
use App\Enum\NotificationActionStatus;
use App\Enum\NotificationStatus;
use App\Enum\NotificationType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use App\Repository\UserRepository;
use App\Exception\HttpException;
use Symfony\Component\HttpFoundation\Response;
use App\Repository\NotificationRepository;
use App\Model\Notification\AccountDeletionRequestPayload;
use Doctrine\DBAL\LockMode;
use DateTimeImmutable;
use DateTimeInterface;

class AccountDeletionRequestService
{
    public function __construct(
        private readonly NotificationService $notificationService,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire('%app.account_deletion.reflection_days%')]
        private readonly int $reflectionDays,
        private readonly NotificationRepository $notificationRepository,
        private readonly UserRepository $userRepository,
        private readonly RefreshTokenService $refreshTokenService,
    ) {
    }

    public function create(
        User $user,
        bool $deleteOrganization = false,
        bool $deleteOrganizationUsers = false
    ): Notification {
        return $this->entityManager->wrapInTransaction(
            function () use (
                $user,
                $deleteOrganization,
                $deleteOrganizationUsers
            ): Notification {
                $this->entityManager->refresh(
                    $user,
                    LockMode::PESSIMISTIC_WRITE
                );

                $this->validateRequest(
                    $user,
                    $deleteOrganization,
                    $deleteOrganizationUsers
                );

                $this->checkExistingRequest($user);

                if (!$user->isActive()) {
                    throw new HttpException(
                        'Ce compte est désactivé.',
                        Response::HTTP_FORBIDDEN
                    );
                }

                $recipient = $this->resolveRecipient($user);

                $payload = $this->buildPayload(
                    $user,
                    $deleteOrganization,
                    $deleteOrganizationUsers
                );

                $notification = $this->notificationService->create(
                    $recipient->getEmail(),
                    NotificationType::ACCOUNT_DELETION_REQUEST,
                    $payload->toArray()
                );

                $notification->setActionStatus(
                    NotificationActionStatus::PENDING
                );

                $user->setActive(false);
                $this->refreshTokenService->revokeAll($user);
                return $notification;
            }
        );
    }

    public function findByCancellationToken(
        string $token
    ): ?Notification {
        $notification = null;

        if (preg_match('/\A[a-f0-9]{64}\z/', $token) === 1) {
            $notification = $this->notificationRepository
                ->findAccountDeletionRequestByTokenHash(
                    hash('sha256', $token)
                );
        }

        return $notification;
    }

    public function cancel(string $token): void
    {
        $this->entityManager->wrapInTransaction(
            function () use ($token): void {
                $notification = $this->findByCancellationToken($token);

                if ($notification === null) {
                    throw new HttpException(
                        'Lien d’annulation invalide.',
                        Response::HTTP_NOT_FOUND
                    );
                }

                $this->entityManager->refresh(
                    $notification,
                    LockMode::PESSIMISTIC_WRITE
                );

                $payload = AccountDeletionRequestPayload::fromArray(
                    $notification->getPayload()
                );

                if (
                    $notification->getActionStatus()
                        !== NotificationActionStatus::PENDING
                    || !hash_equals(
                        $payload->getCancellationTokenHash() ?? '',
                        hash('sha256', $token)
                    )
                ) {
                    throw new HttpException(
                        'Cette demande ne peut plus être annulée.',
                        Response::HTTP_CONFLICT
                    );
                }

                $user = $this->userRepository->find(
                    $payload->getUserId()
                );

                if ($user === null) {
                    throw new HttpException(
                        'Utilisateur introuvable.',
                        Response::HTTP_NOT_FOUND
                    );
                }

                $this->entityManager->refresh(
                    $user,
                    LockMode::PESSIMISTIC_WRITE
                );

                $payload->setCancellationTokenHash(null);

                $notification
                    ->setActionStatus(NotificationActionStatus::CANCELLED)
                    ->setPayload($payload->toArray());

                $user->setActive(true);
                if ($notification->getStatus() !== NotificationStatus::COMPLETED) {
                    $notification->setStatus(NotificationStatus::CANCELLED);
                }
            }
        );
    }

    private function validateRequest(
        User $user,
        bool $deleteOrganization,
        bool $deleteOrganizationUsers
    ): void {
        $roles = $user->getRoles();

        if (in_array(User::ROLE_SUPER_ADMIN, $roles, true)) {
            throw new HttpException(
                'Le compte super administrateur ne peut pas être supprimé par cette procédure.',
                Response::HTTP_FORBIDDEN
            );
        }

        if (
            $deleteOrganization
            && (
                !in_array(User::ROLE_ADMIN, $roles, true)
                || $user->getOrganization() === null
            )
        ) {
            throw new HttpException(
                'Vous ne pouvez pas demander la suppression de cette organisation.',
                Response::HTTP_FORBIDDEN
            );
        }

        if ($deleteOrganizationUsers && !$deleteOrganization) {
            throw new HttpException(
                'La suppression des utilisateurs nécessite une demande de suppression de l’organisation.',
                Response::HTTP_BAD_REQUEST
            );
        }
    }

    private function buildPayload(
        User $user,
        bool $deleteOrganization,
        bool $deleteOrganizationUsers
    ): AccountDeletionRequestPayload {
        $now = new DateTimeImmutable();
        $organization = $user->getOrganization();

        return (new AccountDeletionRequestPayload())
            ->setUserId($user->getId())
            ->setFirstname($user->getFirstname())
            ->setLastname($user->getLastname())
            ->setEmail($user->getEmail())
            ->setOrganizationId($organization?->getId())
            ->setOrganizationName($organization?->getName())
            ->setDeleteOrganization($deleteOrganization)
            ->setDeleteOrganizationUsers($deleteOrganizationUsers)
            ->setDateRequest($now)
            ->setDateEligible(
                $now->modify('+'.$this->reflectionDays.' days')
            );
    }


    private function checkExistingRequest(User $user): void
    {
        if ($this->notificationRepository
            ->hasPendingAccountDeletionRequest($user->getId())
        ) {
            throw new HttpException(
                'Une demande de suppression de compte est déjà en cours.',
                Response::HTTP_CONFLICT
            );
        }
    }

    private function resolveRecipient(User $user): User
    {
        $recipient = null;

        if (
            !in_array(User::ROLE_ADMIN, $user->getRoles(), true)
            && $user->getOrganization() !== null
        ) {
            $recipient = $this->userRepository->findActiveByRole(
                User::ROLE_ADMIN,
                $user->getOrganization()
            );
        }

        if ($recipient === null) {
            $recipient = $this->userRepository->findActiveByRole(
                User::ROLE_SUPER_ADMIN
            );
        }

        if ($recipient === null) {
            throw new HttpException(
                'Aucun responsable disponible pour traiter cette demande.',
                Response::HTTP_SERVICE_UNAVAILABLE
            );
        }

        return $recipient;
    }
}
