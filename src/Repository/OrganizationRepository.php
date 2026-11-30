<?php

namespace App\Repository;

use App\Entity\Organization;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * @extends ServiceEntityRepository<Organization>
 */
class OrganizationRepository extends ServiceEntityRepository
{
    public function __construct(
        private Security $security,
        ManagerRegistry $registry
        )
    {
        parent::__construct($registry, Organization::class);
    }

     /**
      * create query
      *
      * @param  \App\Entity\User|null      $userContext
      * @param  array                      $params
      * @param  array                      $orderBy
      *
      * @return \Doctrine\ORM\QueryBuilder
      */
    public function createQueryFindWithConditions(?User $userContext = null, array $params = [], array $orderBy = ['o.name' => 'ASC']) : QueryBuilder
    {
        /** @var User $user */
        $user = $this->security->getUser();
        $displayAll = $user instanceof User && in_array(User::ROLE_SUPER_ADMIN, $user->getRoles()) === true;
        $querybuilder = $this->prepareQueryBuilder(displayAll:$displayAll);
        $organization = ($userContext instanceof User) ? $userContext->getOrganization() : null;
        foreach($params as $field => $value) {
            $conditionalAttribute = ':'.$field;
            $querybuilder->andWhere($field.'='.$conditionalAttribute)
            ->setParameter($field, $value);
        }
        foreach($orderBy as $field => $order) {
            $querybuilder->addOrderBy($field, $order);
        }
        if ($organization instanceof Organization) {
            $querybuilder->andWhere('o.id=:oganizationId')->setParameter('oganizationId', $organization->getId());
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
        $querybuilder = $this->createQueryBuilder('o');
        if ($displayAll === false) {
            $querybuilder->andWhere('o.active = 1');
        }
        return $querybuilder;
    }
}
