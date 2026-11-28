<?php

namespace App\Repository;

use App\Entity\Block;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Block>
 */
class BlockRepository extends OrganizationResourceRepository
{
    public function __construct(ManagerRegistry $registry)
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
    public function createQueryFindWithConditions(User $user, array $params = [], array $orderBy = ['b.name' => 'ASC']) : QueryBuilder
    {
        $querybuilder = $this->prepareQueryBuilder();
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
