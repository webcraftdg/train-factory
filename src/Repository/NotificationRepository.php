<?php

namespace App\Repository;

use App\Entity\Notification;
use App\Enum\NotificationActionStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use App\Enum\NotificationStatus;
use App\Enum\NotificationType;
use DateTimeImmutable;
use Doctrine\ORM\QueryBuilder;
use App\Entity\User;
use Doctrine\DBAL\Query\QueryBuilder as DbalQueryBuilder;
use SortDirection;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * @extends ServiceEntityRepository<Notification>
 */
class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly AuthorizationCheckerInterface $authorizationChecker
    )
    {
        parent::__construct($registry, Notification::class);
    }

    /**
     * @return Notification[]
     */
    public function findPending(int $limit = 50): array
    {
        $queryBuilder = $this->prepareQueryBuilder(
            status: NotificationStatus::PENDING,
            limit: $limit);
        return $queryBuilder->orderBy('n.dateCreate', SortDirection::Ascending)
            ->addOrderBy('n.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function findPendingAccountDeletionRequests(User $user): array
    {
        $qb = $this->preparePendingAccountDeletionQueryBuilder($user);

        return $qb === null ? [] : $qb
            ->select(
                'u.id AS userId',
                'n.id AS notificationId',
                "JSON_UNQUOTE(JSON_EXTRACT(n.payload, '$.dateEligible')) AS dateEligible"
            )
            ->executeQuery()
            ->fetchAllAssociativeIndexed();
    }

    /**
     * @return Notification[]
     */
    public function findRetryable(
        int $maxAttempts,
        DateTimeImmutable $dateLimit,
        int $limit = 50
    ): array {
        $queryBuilder = $this->prepareQueryBuilder(
            status: NotificationStatus::ERROR,
            limit: $limit);
        return $queryBuilder->andWhere('n.attempts < :maxAttempts')
            ->andWhere('n.dateUpdate <= :dateLimit')
            ->setParameter('maxAttempts', $maxAttempts)
            ->setParameter('dateLimit', $dateLimit)
            ->orderBy('n.dateUpdate', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Notification[]
     */
    public function findStalled(
        DateTimeImmutable $dateLimit,
        int $limit = 50
    ): array {
        $queryBuilder = $this->prepareQueryBuilder(
            status: NotificationStatus::PROCESSING,
            limit: $limit);
        return $queryBuilder->andWhere('n.dateUpdate <= :dateLimit')
            ->setParameter('dateLimit', $dateLimit)
            ->orderBy('n.dateUpdate', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Notification[]
     */
    public function findWithFilters(
        ?NotificationStatus $status = null,
        ?NotificationActionStatus $actionStatus = null,
        ?NotificationType $type = null,
        int $limit = 100
    ): array {
        $qb = $this->prepareQueryBuilder(
            status:$status,
            actionStatus: $actionStatus,
            type: $type,
            limit:$limit);

        return $qb
            ->orderBy('n.dateCreate', SortDirection::Descending)
            ->addOrderBy('n.id', SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }


    public function purge(
        NotificationStatus $status,
        DateTimeImmutable $dateLimit,
        ?int $minAttempts = null
    ): int {
        if (!in_array(
            $status,
            [
                NotificationStatus::COMPLETED,
                NotificationStatus::ERROR,
                NotificationStatus::CANCELLED
            ],
            true
        )) {
            throw new \LogicException(
                'This notification status cannot be purged.'
            );
        }

        $qb = $this->createQueryBuilder('n')
            ->delete()
            ->andWhere('n.status = :status')
            ->andWhere('n.dateUpdate <= :dateLimit')
            ->andWhere('n.actionStatus IN (:actionStatuses)')
            ->setParameter('actionStatuses', [
                NotificationActionStatus::COMPLETED->value,
                NotificationActionStatus::CANCELLED->value
            ])
            ->setParameter('status', $status->value)
            ->setParameter('dateLimit', $dateLimit);

        if ($status === NotificationStatus::ERROR) {
            if ($minAttempts === null) {
                throw new \LogicException(
                    'Minimum attempts must be specified.'
                );
            }

            $qb->andWhere('n.attempts >= :minAttempts')
                ->setParameter('minAttempts', $minAttempts);
        }

        return (int) $qb->getQuery()->execute();
    }

    public function hasPendingAccountDeletionRequest(int $userId): bool
    {
        return $this->findPendingAccountDeletionRequestId($userId) !== null;
    }

    public function findPendingAccountDeletionRequest(int $userId): ?Notification
    {
        $id = $this->findPendingAccountDeletionRequestId($userId);

        return $id !== null ? $this->find($id) : null;
    }

    public function findAccountDeletionRequestByTokenHash(
        string $tokenHash
    ): ?Notification {
        $id = $this->getEntityManager()
            ->getConnection()
            ->fetchOne(
                "SELECT n.id
                FROM notification n
                WHERE n.type = :type
                AND n.action_status = :actionStatus
                AND JSON_UNQUOTE(
                    JSON_EXTRACT(n.payload, '$.cancellationTokenHash')
                ) = :tokenHash",
                [
                    'type' => NotificationType::ACCOUNT_DELETION_REQUEST->value,
                    'actionStatus' => NotificationActionStatus::PENDING->value,
                    'tokenHash' => $tokenHash,
                ]
            );

        return $id !== false ? $this->find((int) $id) : null;
    }

   public function countPendingAccountDeletionRequests(User $user): int
    {
        $qb = $this->preparePendingAccountDeletionQueryBuilder($user);

        return $qb === null ? 0 : (int) $qb
            ->select('COUNT(n.id)')
            ->executeQuery()
            ->fetchOne();
    }


    protected function prepareQueryBuilder(
        ?NotificationStatus $status = null,
        ?NotificationActionStatus $actionStatus = null,
        ?NotificationType $type = null,
        int $limit = 50
    ) : QueryBuilder
    {
        $queryBuilder =  $this->createQueryBuilder('n');
        if ($status !== null) {
            $queryBuilder->andWhere('n.status = :status')->setParameter('status', $status->value);
        }
        if ($actionStatus !== null) {
            $queryBuilder->andWhere('n.actionStatus = :actionStatus')->setParameter('actionStatus', $actionStatus->value);
        }
        if ($type !== null) {
            $queryBuilder->andWhere('n.type = :type')->setParameter('type', $type->value);
        }
        return $queryBuilder->setMaxResults($limit);
    }


    private function findPendingAccountDeletionRequestId(int $userId): ?int
    {
        $id = $this->getEntityManager()
            ->getConnection()
            ->fetchOne(
                "SELECT n.id
                FROM notification n
                WHERE n.type = :type
                AND n.action_status IN (:pending, :processing, :error)
                AND JSON_UNQUOTE(
                    JSON_EXTRACT(n.payload, '$.userId')
                ) = :userId
                ORDER BY n.id DESC
                LIMIT 1",
                [
                    'type' => NotificationType::ACCOUNT_DELETION_REQUEST->value,
                    'pending' => NotificationActionStatus::PENDING->value,
                    'processing' => NotificationActionStatus::PROCESSING->value,
                    'error' => NotificationActionStatus::ERROR->value,
                    'userId' => (string) $userId,
                ]
            );

        return $id !== false ? (int) $id : null;
    }

    private function preparePendingAccountDeletionQueryBuilder(
        User $user
    ): ?DbalQueryBuilder
    {
        $isAdmin = $this->authorizationChecker
            ->isGranted(User::ROLE_ADMIN);

        $organizationId = $user->getOrganization()?->getId();

        $qb = null;

        if ($isAdmin) {
            $qb = $this->getEntityManager()
                ->getConnection()
                ->createQueryBuilder()
                ->from('notification', 'n')
                ->where('n.type = :type')
                ->andWhere('n.action_status = :actionStatus')
                ->innerJoin(
                    'n',
                    '`user`',
                    'u',
                    "u.id = JSON_UNQUOTE(JSON_EXTRACT(n.payload, '$.userId'))"
                )
                ->andWhere('JSON_CONTAINS(u.roles, :superAdminRole) = 0')
                ->setParameter('type', NotificationType::ACCOUNT_DELETION_REQUEST->value)
                ->setParameter('actionStatus', NotificationActionStatus::PENDING->value)
                ->setParameter('superAdminRole', json_encode(User::ROLE_SUPER_ADMIN));

            if ($organizationId !== null) {
                $qb->andWhere('u.organization_id = :organizationId')
                    ->andWhere(
                        "JSON_UNQUOTE(JSON_EXTRACT(n.payload, '$.organizationId'))
                            = CAST(u.organization_id AS CHAR)"
                    )
                    ->andWhere('JSON_CONTAINS(u.roles, :adminRole) = 0')
                    ->setParameter('organizationId', $organizationId)
                    ->setParameter('adminRole', json_encode(User::ROLE_ADMIN));
            }
        }

        return $qb;
    }

}
