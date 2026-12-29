<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Unit;

use App\Entity\RefreshToken;
use App\Service\RefreshTokenService;
use Doctrine\ORM\EntityManagerInterface;
use Gesdinet\JWTRefreshTokenBundle\Model\RefreshTokenManagerInterface;
use PHPUnit\Framework\TestCase;

final class RefreshTokenServiceTest extends TestCase
{
    public function testExistingCookieTokenIsDeleted(): void
    {
        $token = new RefreshToken();
        $manager = $this->createMock(RefreshTokenManagerInterface::class);
        $manager->expects(self::once())->method('get')->with('token')->willReturn($token);
        $manager->expects(self::once())->method('delete')->with($token);
        (new RefreshTokenService($manager, $this->createStub(EntityManagerInterface::class)))->revoke('token');
    }
    public function testMissingCookieDoesNothing(): void
    {
        $manager = $this->createMock(RefreshTokenManagerInterface::class);
        $manager->expects(self::never())->method('get');
        $manager->expects(self::never())->method('delete');
        (new RefreshTokenService($manager, $this->createStub(EntityManagerInterface::class)))->revoke(null);
    }
}
