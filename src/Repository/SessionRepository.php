<?php

namespace App\Repository;

use App\Entity\Session;
use App\Entity\User;
use App\Service\ParamsQueryResolver;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Session>
 */
class SessionRepository extends OrganizationResourceRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private ParamsQueryResolver $paramsQueryResolver
        )
    {
        parent::__construct($registry, Session::class);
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
    public function createQueryFindWithConditions(User $user, array $params = [], array $orderBy = ['s.name' => SortDirection::Ascending]) : QueryBuilder
    {
        $querybuilder = $this->prepareQueryBuilder();
        $querybuilder = $this->paramsQueryResolver->resolve($querybuilder, 's', $params);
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
            alias:'s'
        );
        return $querybuilder;
    }

    public function createQueryBuilderDataPipeline() : QueryBuilder
    {
        $queryBuilder = $this->prepareQueryBuilder();
        $queryBuilder->innerJoin('s.blocks', 'b');
        $queryBuilder->innerJoin('b.activities', 'a');
        $queryBuilder->innerJoin('a.activityExercises', 'ae');
        $queryBuilder->innerJoin('ae.exercise', 'e');
        $queryBuilder->addSelect('b', 'a', 'ae', 'e');
        return $queryBuilder;
    }

    /**
     * prepare query builder
     *
     * @param  bool                       $displayArchived
     *
     * @return \Doctrine\ORM\QueryBuilder
     */
    private function prepareQueryBuilder(bool $displayArchived = false) : QueryBuilder
    {
        $querybuilder = $this->createQueryBuilder('s');
        if ($displayArchived === false) {
            $querybuilder->andWhere('s.dateArchived IS NULL');
        }
        return $querybuilder;
    }
}
