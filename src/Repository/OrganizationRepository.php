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

/**
 * @extends ServiceEntityRepository<Organization>
 */
class OrganizationRepository extends ServiceEntityRepository
{
    private string $prefix = 'o';
    public function __construct(
        ManagerRegistry $registry,
        private ParamsQueryResolver $paramsResolver
        )
    {
        parent::__construct($registry, Organization::class);
    }

     /**
      * create query
      *
      * @param  \App\Entity\User|null      $user
      * @param  array                      $params
      * @param  array                      $orderBy
      *
      * @return \Doctrine\ORM\QueryBuilder
      */
    public function createQueryFindWithConditions(User $user, array $params = [], array $orderBy = ['o.name' => SortDirection::Ascending]) : QueryBuilder
    {
        /** @var User $user */
        $displayAll = $user instanceof User && in_array(User::ROLE_SUPER_ADMIN, $user->getRoles()) === true;
        $querybuilder = $this->prepareQueryBuilder(displayAll:$displayAll);
        $organization = ($user instanceof User) ? $user->getOrganization() : null;
        $querybuilder = $this->paramsResolver->resolve($querybuilder, $this->prefix, $params);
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
        $querybuilder = $this->createQueryBuilder($this->prefix);
        if ($displayAll === false) {
            $querybuilder->andWhere($this->prefix.'.active = 1');
        }
        return $querybuilder;
    }
}
