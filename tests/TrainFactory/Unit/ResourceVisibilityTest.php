<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Unit;

use App\Entity\{Exercise, User};
use App\Enum\Visibility;
use App\Security\Voter\ResourceVoter;
use App\Validator\{ResourceVisibility, ResourceVisibilityValidator};
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

final class ResourceVisibilityTest extends ConstraintValidatorTestCase
{
    private Security $security;
    private EntityManagerInterface&MockObject $em;

    protected function createValidator(): ResourceVisibilityValidator
    {
        $this->security = $this->createStub(Security::class);
        $this->em = $this->createMock(EntityManagerInterface::class);
        return new ResourceVisibilityValidator($this->security, $this->em);
    }

    public function testNonGlobalDoesNotQueryDatabase(): void
    {
        $this->security->method('isGranted')->willReturn(false);
        $this->em->expects(self::never())->method('find');
        $this->validator->validate(['visibility' => Visibility::PRIVATE], new ResourceVisibility(Exercise::class));
        $this->assertNoViolation();
    }

    public function testCreateGlobalForbiddenForRegularUser(): void
    {
        $this->security->method('isGranted')->willReturn(false);
        $this->em->expects(self::never())->method('find');
        $constraint = new ResourceVisibility(Exercise::class);
        $this->validator->validate(['visibility' => Visibility::GLOBAL], $constraint);
        $this->buildViolation($constraint->message)->atPath('property.path[visibility]')->assertRaised();
    }

    public function testExistingGlobalReadableResourceCanBeReused(): void
    {
        $exercise = (new Exercise())->setVisibility(Visibility::GLOBAL);
        $this->security->method('isGranted')->willReturnCallback(static fn(string $p) => $p === ResourceVoter::VIEW);
        $this->em->expects(self::once())->method('find')->with(Exercise::class, 12)->willReturn($exercise);
        $this->validator->validate(['id' => 12, 'visibility' => Visibility::GLOBAL], new ResourceVisibility(Exercise::class));
        $this->assertNoViolation();
    }

    public function testExistingPrivateCannotBePromotedToGlobal(): void
    {
        $this->security->method('isGranted')->willReturnCallback(static fn(string $p) => $p !== User::ROLE_SUPER_ADMIN);
        $this->em->expects(self::once())->method('find')->with(Exercise::class, 12)->willReturn(new Exercise());
        $constraint = new ResourceVisibility(Exercise::class);
        $this->validator->validate(['id' => 12, 'visibility' => Visibility::GLOBAL], $constraint);
        $this->buildViolation($constraint->message)->atPath('property.path[visibility]')->assertRaised();
    }

    public function testSuperAdminMayPublishGlobal(): void
    {
        $this->security->method('isGranted')->willReturn(true);
        $this->em->expects(self::never())->method('find');
        $this->validator->validate(['visibility' => Visibility::GLOBAL], new ResourceVisibility(Exercise::class));
        $this->assertNoViolation();
    }
}
