<?php

namespace App\Service;

final class ErrorResolver
{
    public function __construct(
        public readonly ?object $entity = null,
        public readonly array $errors = [],
    ) {}

    public function isValid(): bool
    {
        return $this->errors === [];
    }

    public function getStatusCode(): int
    {
        $statusCode = 400;

        foreach ($this->errors as $error) {
            if (($error['code'] ?? 400) === 403) {
                $statusCode = 403;
                break;
            }
        }

        return $statusCode;
    }
}
