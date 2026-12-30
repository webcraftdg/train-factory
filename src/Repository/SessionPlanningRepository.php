<?php

namespace App\Repository;

use App\Entity\SessionPlanning;
use App\Entity\User;
use App\Service\ParamsQueryResolver;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<SessionPlanning>
 */
class SessionPlanningRepository extends OrganizationResourceRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private ParamsQueryResolver $paramsQueryResolver
        )
    {
        parent::__construct($registry, SessionPlanning::class);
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
    public function createQueryFindWithConditions(User $user, array $params = [], array $orderBy = ['sp.date' => SortDirection::Ascending]) : QueryBuilder
    {
        $querybuilder = $this->prepareQueryBuilder();
        $querybuilder = $this->paramsQueryResolver->resolve($querybuilder, 'sp', $params);
        foreach($params as $field => $value) {
            $conditionalAttribute = ':'.$field;
            $querybuilder->andWhere($field.'='.$conditionalAttribute)
            ->setParameter($field, $value);
        }
        foreach($orderBy as $field => $order) {
            $querybuilder->addOrderBy($field, $order);
        }
        $querybuilder = $this->applyVisibility(
            queryBuilder: $querybuilder,
            user:$user,
            alias:'sp'
        );
        return $querybuilder;
    }

    /**
     * prepareQueryBuilder
     *
     * @return \Doctrine\ORM\QueryBuilder
     */
    private function prepareQueryBuilder() : QueryBuilder
    {
        return $this->createQueryBuilder('sp');
    }

}
