<?php

namespace App\Repository;

use App\Entity\Exercise;
use App\Entity\User;
use App\Service\ParamsQueryResolver;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Exercise>
 */
class ExerciseRepository extends OrganizationResourceRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private ParamsQueryResolver $paramsQueryResolver)
    {
        parent::__construct($registry, Exercise::class);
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
    public function createQueryFindWithConditions(User $user, array $params = [], array $orderBy = ['e.name' => SortDirection::Ascending]) : QueryBuilder
    {
        $querybuilder = $this->prepareQueryBuilder();
        $querybuilder = $this->paramsQueryResolver->resolve($querybuilder, 'e', $params);
        foreach($orderBy as $field => $order) {
            $querybuilder->addOrderBy($field, $order);
        }
        $querybuilder = $this->applyVisibility(
            queryBuilder: $querybuilder,
            user:$user,
            alias:'e'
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
        $querybuilder = $this->createQueryBuilder('e');
        if ($displayArchived === false) {
            $querybuilder->andWhere('e.dateArchived IS NULL');
        }
        return $querybuilder;
    }
}
