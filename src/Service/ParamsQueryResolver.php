<?php

namespace App\Service;

use Doctrine\ORM\QueryBuilder;

final class ParamsQueryResolver
{
    /**
     * resolve
     *
     * ['operator' => [$field => $value]] => ['like' => ['name' => 'pierre']]
     * 'name like %pierre%
     * [$field => $value] => ['name' => 'pierre']
     * 'name = "pierre"'
     *
     * @param  \Doctrine\ORM\QueryBuilder $queryBuilder
     * @param  string                     $prefix
     * @param  array                      $params
     *
     * @return \Doctrine\ORM\QueryBuilder
     */
    public function resolve(QueryBuilder $queryBuilder, string $prefix, array $params = []) : QueryBuilder
    {
        return $this->parseParams($queryBuilder, $prefix, $params);
    }

    private function parseParams(QueryBuilder $queryBuilder, string $prefix, array $params = []) : QueryBuilder
    {
        foreach($params as $key => $values) {
            $expr = $queryBuilder->expr();
            if (is_array($values) === true) {
                $groupOrX = $expr->orX();
                foreach($values as $field => $value) {
                    $conditionalAttribute = $prefix.'.'.$field;
                    $conditionalParams = ':'.$field;
                    if (strtolower($key) === 'like') {
                        $value = '%'.$value.'%';
                        $expression = $expr->like($conditionalAttribute, $conditionalParams);
                    } else {
                        $expression = $expr->eq($conditionalAttribute, $conditionalParams);
                    }
                    $groupOrX->add(
                        $expression
                    );
                    $queryBuilder->setParameter($field, $value);
                }
                $queryBuilder->andWhere($groupOrX);
            } else {
                $conditionalAttribute = $prefix.'.'.$key;
                $conditionalParams = ':'.$key;
                $expression = $expr->eq($conditionalAttribute, $conditionalParams);
                $queryBuilder->setParameter($key, $values);
                $queryBuilder->andWhere($expression);
            }
        }
        return $queryBuilder;
    }
}
