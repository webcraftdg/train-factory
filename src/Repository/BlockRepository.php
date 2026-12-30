<?php

namespace App\Repository;

use App\Entity\Block;
use App\Entity\User;
use App\Service\ParamsQueryResolver;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Block>
 */
class BlockRepository extends OrganizationResourceRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private ParamsQueryResolver $paramsQueryResolver)
    {
        parent::__construct($registry, Block::class);
    }

    /**
     * create query builder
     *
     * @param  User                       $user
     * @param  array                      $params
     * @param  array                      $orderBy
     *
     * @return \Doctrine\ORM\QueryBuilder
     */
    public function createQueryFindWithConditions(User $user, array $params = [], array $orderBy = ['b.name' => SortDirection::Ascending]) : QueryBuilder
    {
        $querybuilder = $this->prepareQueryBuilder();
        $querybuilder = $this->paramsQueryResolver->resolve($querybuilder, 'b', $params);
        foreach($orderBy as $field => $order) {
            $querybuilder->addOrderBy($field, $order);
        }
        $querybuilder = $this->applyVisibility(
            queryBuilder: $querybuilder,
            user:$user,
            alias:'b'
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
        $querybuilder = $this->createQueryBuilder('b');
        if ($displayArchived === false) {
            $querybuilder->andWhere('b.dateArchived IS NULL');
        }
        return $querybuilder;
    }
}
