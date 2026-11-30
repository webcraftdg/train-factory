<?php

namespace App\Repository;

use App\Entity\Organization;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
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
    public function createQueryFindWithConditions(array $params = [], array $orderBy = ['u.email' => 'ASC']) : QueryBuilder
    {
        /** @var User $user */
        $user = $this->security->getUser();
        $isSuperAdmin = $user instanceof User && in_array(User::ROLE_SUPER_ADMIN, $user->getRoles()) === true;
        $querybuilder = $this->prepareQueryBuilder(displayAll:$isSuperAdmin);
        $organization = ($user instanceof User) ? $user->getOrganization() : null;
        foreach($params as $field => $value) {
            $conditionalAttribute = ':'.$field;
            $querybuilder->andWhere($field.'='.$conditionalAttribute)
            ->setParameter($field, $value);
        }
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
            ->orderBy('u.lastname', 'ASC');
        }

        return $querybuilder;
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
