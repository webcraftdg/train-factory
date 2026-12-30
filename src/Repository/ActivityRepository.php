<?php

namespace App\Repository;

use App\Entity\Activity;
use App\Entity\User;
use App\Service\ParamsQueryResolver;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Activity>
 */
class ActivityRepository extends OrganizationResourceRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private ParamsQueryResolver $paramsQueryResolver)
    {
        parent::__construct($registry, Activity::class);
    }

    /**
     * create query find with condition
     *
     * @param  User                       $user
     * @param  array                      $params
     * @param  array                      $orderBy
     *
     * @return \Doctrine\ORM\QueryBuilder
     */
    public function createQueryFindWithConditions(
        User $user,
        array $params = [],
        array $orderBy = ['a.name' => SortDirection::Ascending]) : QueryBuilder
    {
        $querybuilder = $this->prepareQueryBuilder();
        $querybuilder = $this->paramsQueryResolver->resolve($querybuilder, 'a', $params);

        foreach($orderBy as $field => $order) {
            $querybuilder->addOrderBy($field, $order);
        }
        $querybuilder = $this->applyVisibility(
            queryBuilder: $querybuilder,
            user:$user,
            alias:'a'
        );
        return $querybuilder;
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
        $querybuilder = $this->createQueryBuilder('a');
        if ($displayArchived === false) {
            $querybuilder->andWhere('a.dateArchived IS NULL');
        }
        return $querybuilder;
    }
}
