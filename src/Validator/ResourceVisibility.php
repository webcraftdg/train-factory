<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

#[\Attribute]
class ResourceVisibility extends Constraint
{
    public string $message =
        'You are not allowed to assign global visibility to this resource.';

    public function __construct(
        public string $entityClass,
        ?array $groups = null,
        mixed $payload = null
    ) {
        parent::__construct(null, $groups, $payload);
    }
}
