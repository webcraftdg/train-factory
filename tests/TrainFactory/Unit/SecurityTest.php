<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Unit;

use App\Entity\{Exercise, User};
use App\Enum\Visibility;
use App\Security\UserChecker;
use App\Security\Voter\{ResourceVoter, UserVoter};
use App\Tests\TrainFactory\Support\Fixtures;
use App\Validator\ResourceAccessValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;

final class SecurityTest extends TestCase
{
    public static function resources(): iterable
    {
        $all = [ResourceVoter::VIEW, ResourceVoter::EDIT, ResourceVoter::DELETE, ResourceVoter::SHARE, ResourceVoter::DUPLICATE];
        $rules = [
            'owner private' => [User::ROLE_CREATOR, 'owner', Visibility::PRIVATE, $all],
            'owner organization' => [User::ROLE_CREATOR, 'owner', Visibility::ORGANIZATION, $all],
            'colleague private' => [User::ROLE_CREATOR, 'same', Visibility::PRIVATE, []],
            'colleague organization' => [User::ROLE_CREATOR, 'same', Visibility::ORGANIZATION, [ResourceVoter::VIEW, ResourceVoter::DUPLICATE]],
            'other club private' => [User::ROLE_CREATOR, 'other', Visibility::PRIVATE, []],
            'other club organization' => [User::ROLE_CREATOR, 'other', Visibility::ORGANIZATION, []],
            'global system' => [User::ROLE_CREATOR, 'system', Visibility::GLOBAL, [ResourceVoter::VIEW]],
            'global club' => [User::ROLE_CREATOR, 'same', Visibility::GLOBAL, []],
            'admin same club private' => [User::ROLE_ADMIN, 'same', Visibility::PRIVATE, $all],
            'admin other club' => [User::ROLE_ADMIN, 'other', Visibility::ORGANIZATION, []],
            'super admin' => [User::ROLE_SUPER_ADMIN, 'other', Visibility::PRIVATE, $all],
        ];
        foreach ($rules as $name => [$role, $relationship, $visibility, $allowed]) {
            foreach ($all as $permission) {
                yield $name.' '.$permission => [$role, $relationship, $visibility, $permission, in_array($permission, $allowed, true)];
            }
        }
    }

    #[DataProvider('resources')]
    public function testResourcePermissions(string $role, string $relationship, Visibility $visibility, string $permission, bool $allowed): void
    {
        $organization = Fixtures::organization(1);
        $user = Fixtures::user($role, $role === User::ROLE_SUPER_ADMIN ? null : $organization, 10);
        $owner = match ($relationship) {
            'owner' => $user,
            'same' => Fixtures::user(User::ROLE_CREATOR, $organization, 11),
            'other' => Fixtures::user(User::ROLE_CREATOR, Fixtures::organization(2), 12),
            'system' => Fixtures::user(User::ROLE_SUPER_ADMIN, null, 13),
        };
        $resource = Fixtures::exercise('A', $owner)->setVisibility($visibility);
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturnCallback(static fn(string $attribute) => $role === User::ROLE_SUPER_ADMIN || $attribute === $role);
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);
        $voter = new ResourceVoter($security);
        self::assertSame($allowed ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED, $voter->vote($token, $resource, [$permission]));
    }

    public function testResourceVoterDeniesAnonymousInactiveAndAbstainsForUnknownAttribute(): void
    {
        $org = Fixtures::organization(1);
        $user = Fixtures::user(User::ROLE_CREATOR, $org, 1, false);
        $resource = Fixtures::exercise('A', $user);
        $security = $this->createStub(Security::class);
        $voter = new ResourceVoter($security);
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $resource, [ResourceVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, $resource, ['UNKNOWN']));
        $anonymous = $this->createStub(TokenInterface::class);
        $anonymous->method('getUser')->willReturn(null);
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($anonymous, $resource, [ResourceVoter::VIEW]));
        $user->setActive(true);
        $org->setActive(false);
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $resource, [ResourceVoter::VIEW]));
    }

    public static function users(): iterable
    {
        yield 'self edit' => [User::ROLE_CREATOR, 'self', UserVoter::EDIT, true];
        yield 'self view' => [User::ROLE_CREATOR, 'self', UserVoter::VIEW, true];
        yield 'self delete not allowed' => [User::ROLE_CREATOR, 'self', UserVoter::DELETE, false];
        yield 'colleague denied' => [User::ROLE_CREATOR, 'same', UserVoter::EDIT, false];
        yield 'admin manages same club' => [User::ROLE_ADMIN, 'same', UserVoter::EDIT, true];
        yield 'admin cannot edit peer admin' => [User::ROLE_ADMIN, 'admin', UserVoter::EDIT, false];
        yield 'admin cannot edit other club' => [User::ROLE_ADMIN, 'other', UserVoter::EDIT, false];
        yield 'super admin all clubs' => [User::ROLE_SUPER_ADMIN, 'other', UserVoter::EDIT, true];
    }

    #[DataProvider('users')]
    public function testUserVoter(string $role, string $relationship, string $permission, bool $allowed): void
    {
        $org = Fixtures::organization(1);
        $user = Fixtures::user($role, $role === User::ROLE_SUPER_ADMIN ? null : $org, 1);
        $subject = match ($relationship) {
            'self' => $user,
            'same' => Fixtures::user(User::ROLE_CREATOR, $org, 2),
            'admin' => Fixtures::user(User::ROLE_ADMIN, $org, 3),
            'other' => Fixtures::user(User::ROLE_CREATOR, Fixtures::organization(2), 4),
        };
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturnCallback(static fn(string $attribute) => $role === User::ROLE_SUPER_ADMIN || $attribute === $role);
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);
        self::assertSame($allowed ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED, (new UserVoter($security))->vote($token, $subject, [$permission]));
    }

    public static function accounts(): iterable
    {
        yield 'active club' => [User::ROLE_CREATOR, true, true, true, true];
        yield 'inactive user' => [User::ROLE_CREATOR, false, true, true, false];
        yield 'inactive club' => [User::ROLE_CREATOR, true, true, false, false];
        yield 'no club' => [User::ROLE_CREATOR, true, false, false, false];
        yield 'super admin' => [User::ROLE_SUPER_ADMIN, true, false, false, true];
        yield 'inactive super admin' => [User::ROLE_SUPER_ADMIN, false, false, false, false];
    }

    #[DataProvider('accounts')]
    public function testUserChecker(string $role, bool $active, bool $hasOrg, bool $orgActive, bool $allowed): void
    {
        $user = Fixtures::user($role, $hasOrg ? Fixtures::organization(1, $orgActive) : null, 1, $active);
        $checker = new UserChecker();
        if (!$allowed) {
            $this->expectException(CustomUserMessageAccountStatusException::class);
        }
        $checker->checkPreAuth($user);
        $checker->checkPostAuth($user);
        if ($allowed) {
            $this->addToAssertionCount(1);
        }
    }

    public function testAccessValidatorReturnsStructuredErrors(): void
    {
        $auth = $this->createStub(AuthorizationCheckerInterface::class);
        $auth->method('isGranted')->willReturn(false);
        $validator = new ResourceAccessValidator($auth);
        $exercise = Fixtures::exercise();
        foreach ([ResourceVoter::VIEW, ResourceVoter::EDIT, ResourceVoter::DELETE, ResourceVoter::DUPLICATE, ResourceVoter::SHARE, 'UNKNOWN'] as $permission) {
            $errors = $validator->validate($exercise, $permission, 'activities[0].exercises[1]');
            self::assertSame(403, $errors[0]['code']);
            self::assertSame('activities[0].exercises[1]', $errors[0]['path']);
            self::assertNotEmpty($errors[0]['message']);
        }
        self::assertFalse($validator->isGranted($exercise, ResourceVoter::EDIT));
    }
}
