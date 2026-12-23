<?php

namespace App\Service;

use App\Entity\RefreshToken;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Gesdinet\JWTRefreshTokenBundle\Model\RefreshTokenManagerInterface;

class RefreshTokenService
{
    public function __construct(
        private readonly RefreshTokenManagerInterface $refreshTokenManager,
        private readonly EntityManagerInterface $entityManager
    ) {
    }

    public function revoke(?string $token): void
    {
        $refreshToken = ($token !== null)
            ? $this->refreshTokenManager->get($token)
            : null;

        if ($refreshToken !== null) {
            $this->refreshTokenManager->delete($refreshToken);
        }
    }

    public function revokeAll(User $user): void
    {
        $this->entityManager->createQueryBuilder()
            ->delete(RefreshToken::class, 'rt')
            ->where('rt.username = :username')
            ->setParameter('username', $user->getUserIdentifier())
            ->getQuery()
            ->execute();
    }
}
