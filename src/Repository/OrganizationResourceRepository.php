<?php

namespace App\Repository;

use App\Entity\User;
use App\Enum\Visibility;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query\Expr\Orx;
use Doctrine\ORM\QueryBuilder;

abstract class OrganizationResourceRepository extends ServiceEntityRepository
{
    protected function applyVisibility(
        QueryBuilder $queryBuilder,
        User $user,
        string $alias
    ) : QueryBuilder
    {
        $expr = $queryBuilder->expr();
        if (in_array(User::ROLE_SUPER_ADMIN, $user->getRoles()) === false) {

            $andExprGroup = $expr->andX(
                $expr->eq('u.organization', ':organization'),
                $expr->eq($alias.'.visibility', ':vPrivate')
            );
            $orExprGroupe =  $expr->orX(
                $expr->andX(
                    $expr->eq($alias.'.visibility', ':vGlobal'),
                    $expr->isNull('u.organization')
                ),
                $expr->andX(
                    $expr->eq('u.organization', ':organization'),
                    $expr->eq($alias.'.visibility', ':vOrganization')
                ),
                $andExprGroup
            );
            $addUserParams = false;
            if (in_array(User::ROLE_ADMIN, $user->getRoles()) === false) {
                $andExprGroup->add(
                    $expr->eq('u', ':user'),
                );
                $addUserParams = true;
            }
            $queryBuilder->join($alias.'.user', 'u');
            $queryBuilder->andWhere(
               $orExprGroupe
            )->setParameter('vGlobal', Visibility::GLOBAL)
            ->setParameter('vOrganization', Visibility::ORGANIZATION)
            ->setParameter('vPrivate', Visibility::PRIVATE)
            ->setParameter('organization', $user->getOrganization());
            if($addUserParams === true) {
                $queryBuilder->setParameter('user', $user);
            }

        }
        return $queryBuilder;
    }
}
