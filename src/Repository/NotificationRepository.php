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

/**
 * @extends ServiceEntityRepository<Notification>
 */
class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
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
        return $queryBuilder->orderBy('n.dateCreate', 'ASC')
            ->addOrderBy('n.id', 'ASC')
            ->getQuery()
            ->getResult();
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
            ->orderBy('n.dateUpdate', 'ASC')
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
            ->orderBy('n.dateUpdate', 'ASC')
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
            ->orderBy('n.dateCreate', 'DESC')
            ->addOrderBy('n.id', 'DESC')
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
        $sql = "
            SELECT COUNT(n.id)
            FROM notification n
            WHERE n.type = :type
            AND n.action_status IN (:pending, :processing, :error)
            AND JSON_UNQUOTE(JSON_EXTRACT(n.payload, '$.userId')) = :userId
        ";

        $count = $this->getEntityManager()
            ->getConnection()
            ->fetchOne($sql, [
                'type' => NotificationType::ACCOUNT_DELETION_REQUEST->value,
                'pending' => NotificationActionStatus::PENDING->value,
                'processing' => NotificationActionStatus::PROCESSING->value,
                'error' => NotificationActionStatus::ERROR->value,
                'userId' => (string) $userId,
            ]);

        return (int) $count > 0;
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

}
