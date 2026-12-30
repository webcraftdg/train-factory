<?php

namespace App\Repository;

use App\Entity\Organization;
use App\Entity\User;
use App\Service\ParamsQueryResolver;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(
        private Security $security,
        private ParamsQueryResolver $paramsQueryResolver,
        ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * Used to upgrade (rehash) the user's password automatically over time.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

       /**
     * create query
     *
     * @param  array                      $params
     * @param  array                      $orderBy
     *
     * @return \Doctrine\ORM\QueryBuilder
     */
    public function createQueryFindWithConditions(array $params = [], array $orderBy = ['u.email' => SortDirection::Ascending]) : QueryBuilder
    {
        /** @var User $user */
        $user = $this->security->getUser();
        $roles = $user instanceof User ? $user->getRoles() : [];
        $isSuperAdmin = in_array(User::ROLE_SUPER_ADMIN, $roles, true);
        $isAdmin = in_array(User::ROLE_ADMIN, $roles, true);
        $canManageUsers = $isSuperAdmin || $isAdmin;
        $querybuilder = $this->prepareQueryBuilder(displayAll:$canManageUsers);
        $organization = ($user instanceof User) ? $user->getOrganization() : null;
        $querybuilder = $this->paramsQueryResolver->resolve($querybuilder, 'u', $params);
        foreach($orderBy as $field => $order) {
            $querybuilder->addOrderBy($field, $order);
        }
        if ($organization instanceof Organization) {
            $querybuilder->join('u.organization', 'o')
                ->andWhere('o.id=:oganizationId')
                ->setParameter('oganizationId', $organization->getId());
        }
        if ($isSuperAdmin === false) {
            $querybuilder->andWhere('u.roles NOT LIKE :role')
            ->setParameter('role', '%'.User::ROLE_SUPER_ADMIN.'%')
            ->orderBy('u.lastname', SortDirection::Ascending);
        }

        return $querybuilder;
    }

    public function findActiveByRole(
        string $role,
        ?Organization $organization = null,
        ?int $excludedUserId = null
    ): ?User {
        $queryBuilder = $this->prepareQueryBuilder()
            ->andWhere('u.roles LIKE :role')
            ->setParameter('role', '%"'.$role.'"%')
            ->orderBy('u.id', SortDirection::Ascending)
            ->setMaxResults(1);

        if ($organization instanceof Organization) {
            $queryBuilder
                ->andWhere('u.organization = :organization')
                ->setParameter('organization', $organization);
        }

        if ($excludedUserId !== null) {
            $queryBuilder
                ->andWhere('u.id != :excludedUserId')
                ->setParameter('excludedUserId', $excludedUserId);
        }

        return $queryBuilder->getQuery()->getOneOrNullResult();
    }

    /**
     * prepare quesry builder
     *
     * @param  bool                       $displayAll
     *
     * @return \Doctrine\ORM\QueryBuilder
     */
    private function prepareQueryBuilder(bool $displayAll = false) : QueryBuilder
    {
        $querybuilder = $this->createQueryBuilder('u');
        if ($displayAll === false) {
            $querybuilder->andWhere('u.active = 1');
        }
        return $querybuilder;
    }
}
