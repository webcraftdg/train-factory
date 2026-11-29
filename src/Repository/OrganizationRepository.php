<?php

namespace App\Repository;

use App\Entity\Organization;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Organization>
 */
class OrganizationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Organization::class);
    }

       /**
     * create query
     *
     * @param  \App\Entity\User           $user
     * @param  array                      $params
     * @param  array                      $orderBy
     *
     * @return \Doctrine\ORM\QueryBuilder
     */
    public function createQueryFindWithConditions(User $user, array $params = [], array $orderBy = ['o.name' => 'ASC']) : QueryBuilder
    {
        $displayAll = (in_array(User::ROLE_SUPER_ADMIN, $user->getRoles()) === true) ?? null;
        $querybuilder = $this->prepareQueryBuilder(displayAll:$displayAll);
        $organization = $user->getOrganization();
        foreach($params as $field => $value) {
            $conditionalAttribute = ':'.$field;
            $querybuilder->andWhere($field.'='.$conditionalAttribute)
            ->setParameter($field, $value);
        }
        foreach($orderBy as $field => $order) {
            $querybuilder->addOrderBy($field, $order);
        }
        if ($organization !== null) {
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
