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
use App\Security\Voter\UserVoter;
use Symfony\Bundle\SecurityBundle\Security;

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
        private readonly Security $security,
    ) {
    }

   public function create(User $user): Notification
    {
        return $this->entityManager->wrapInTransaction(
            function () use ($user): Notification {
                $this->entityManager->refresh(
                    $user,
                    LockMode::PESSIMISTIC_WRITE
                );

                $this->validateRequest($user);
                $this->checkExistingRequest($user);

                if (!$user->isActive()) {
                    throw new HttpException(
                        'Ce compte est désactivé.',
                        Response::HTTP_FORBIDDEN
                    );
                }

                $recipient = $this->resolveRecipient($user);
                $payload = $this->buildPayload($user);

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
                $this->cancelRequest(
                    $notification,
                    $payload,
                    $user,
                    'token'
                );
            }
        );
    }

    public function cancelByAdministrator(
        User $user,
        int $notificationId
    ): void {
        $administrator = $this->security->getUser();

        if (
            !$administrator instanceof User
            || $administrator->getId() === null
            || $user->getId() === null
            || !$this->security->isGranted(UserVoter::CANCEL_DELETION, $user)
        ) {
            throw new HttpException(
                'Vous ne pouvez pas annuler cette demande.',
                Response::HTTP_FORBIDDEN
            );
        }

        $this->entityManager->wrapInTransaction(
            function () use ($user, $notificationId, $administrator): void {
                $notification = $this->notificationRepository
                    ->findPendingAccountDeletionRequest($user->getId());

                if (
                    $notification === null
                    || $notification->getId() !== $notificationId
                ) {
                    throw new HttpException(
                        'Cette demande n’est plus en cours.',
                        Response::HTTP_CONFLICT
                    );
                }

                $this->entityManager->refresh(
                    $notification,
                    LockMode::PESSIMISTIC_WRITE
                );

                $payload = AccountDeletionRequestPayload::fromArray(
                    $notification->getPayload()
                );

                $this->entityManager->refresh(
                    $user,
                    LockMode::PESSIMISTIC_WRITE
                );

                if (
                    !$this->security->isGranted(UserVoter::CANCEL_DELETION, $user)
                    || (
                        !$this->security->isGranted(User::ROLE_SUPER_ADMIN)
                        && $payload->getOrganizationId() !== $user->getOrganization()?->getId()
                    )
                ) {
                    throw new HttpException(
                        'Vous ne pouvez pas annuler cette demande.',
                        Response::HTTP_FORBIDDEN
                    );
                }

                if (
                    $notification->getType() !== NotificationType::ACCOUNT_DELETION_REQUEST
                    || $payload->getUserId() !== $user->getId()
                ) {
                    throw new HttpException(
                        'Cette demande ne correspond pas à cet utilisateur.',
                        Response::HTTP_CONFLICT
                    );
                }

                $this->cancelRequest(
                    $notification,
                    $payload,
                    $user,
                    'admin',
                    $administrator->getId()
                );
            }
        );
    }

    public function resolveRecipient(User $user): User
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

    private function cancelRequest(
        Notification $notification,
        AccountDeletionRequestPayload $payload,
        User $user,
        string $source,
        ?int $cancelledBy = null
    ): void {
        if ($notification->getActionStatus() !== NotificationActionStatus::PENDING) {
            throw new HttpException(
                'Cette demande ne peut plus être annulée.',
                Response::HTTP_CONFLICT
            );
        }

        $payload
            ->setCancellationTokenHash(null)
            ->setDateCancelled(new DateTimeImmutable())
            ->setCancelledBy($cancelledBy)
            ->setCancellationSource($source);

        $notification
            ->setActionStatus(NotificationActionStatus::CANCELLED)
            ->setPayload($payload->toArray());

        $user->setActive(true);

        $this->notificationService->create(
            $payload->getEmail(),
            NotificationType::ACCOUNT_DELETION_CANCELLATION_ACKNOWLEDGED,
            [
                'firstname' => $payload->getFirstname(),
                'lastname' => $payload->getLastname(),
            ]
        )->setActionStatus(NotificationActionStatus::COMPLETED);

        if ($notification->getStatus() !== NotificationStatus::COMPLETED) {
            $notification->setStatus(NotificationStatus::CANCELLED);
        }
    }

   private function validateRequest(User $user): void
    {
        if (in_array(User::ROLE_SUPER_ADMIN, $user->getRoles(), true)) {
            throw new HttpException(
                'Le compte super administrateur ne peut pas être supprimé par cette procédure.',
                Response::HTTP_FORBIDDEN
            );
        }
    }

    private function buildPayload(
        User $user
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
}
