<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Functional;

use App\Entity\User;
use App\Tests\TrainFactory\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class UserApiTest extends DatabaseTestCase
{
    private function registrationData(): array
    {
        return [
            'email' => 'register-'.bin2hex(random_bytes(6)).'@example.test',
            'firstname' => 'Marie', 'lastname' => 'Test',
            'plainOrganization' => 'Nouveau club '.bin2hex(random_bytes(6)),
            'plainPassword' => ['first' => self::PASSWORD, 'second' => self::PASSWORD],
        ];
    }

    public function testRegistrationCreatesNewClubAndAdmin(): void
    {
        $payload = $this->registrationData();
        $this->api('POST', '/api/register', null, $payload);
        self::assertResponseStatusCodeSame(201);
        $data = $this->json();
        self::assertContains(User::ROLE_ADMIN, $data['roles']);
        self::assertSame($payload['email'], $data['email']);
        self::assertArrayNotHasKey('password', $data);
        self::assertArrayNotHasKey('plainPassword', $data);
        $user = $this->reload(User::class, $data['id']);
        self::assertSame($payload['plainOrganization'], $user->getOrganization()->getName());
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, self::PASSWORD));
    }

    public function testRegistrationRejectsExistingOrganization(): void
    {
        $org = $this->organization();
        $payload = $this->registrationData();
        $payload['plainOrganization'] = $org->getName();
        $this->api('POST', '/api/register', null, $payload);
        self::assertResponseStatusCodeSame(400);
        $this->em()->clear();
        self::assertNull($this->em()->getRepository(User::class)->findOneBy(['email' => $payload['email']]));
    }

    public function testRegistrationRejectsMismatchedPasswords(): void
    {
        $payload = $this->registrationData();
        $payload['plainPassword']['second'] = 'Different-password-123!';
        $this->api('POST', '/api/register', null, $payload);
        self::assertResponseStatusCodeSame(400);
    }

    public function testAdminCreatesUserInOwnOrganizationAndCannotCreateAdmin(): void
    {
        $org = $this->organization();
        $admin = $this->user(User::ROLE_ADMIN, $org);
        $jwt = $this->token($admin);
        $payload = $this->registrationData();
        unset($payload['plainOrganization']);
        $payload['role'] = User::ROLE_COACH;
        $this->api('POST', '/api/users', $jwt, $payload);
        self::assertResponseStatusCodeSame(201);
        $data = $this->json();
        self::assertSame($org->getId(), $this->reload(User::class, $data['id'])->getOrganization()->getId());
        self::assertContains(User::ROLE_COACH, $data['roles']);
        $payload['email'] = 'reject-'.bin2hex(random_bytes(6)).'@example.test';
        $payload['role'] = User::ROLE_ADMIN;
        $this->api('POST', '/api/users', $jwt, $payload);
        self::assertResponseStatusCodeSame(400);
    }

    public function testUserListAndProfileAreScoped(): void
    {
        $org = $this->organization();
        $admin = $this->user(User::ROLE_ADMIN, $org);
        $coach = $this->user(User::ROLE_COACH, $org);
        $outsider = $this->user(User::ROLE_CREATOR, $this->organization());
        $super = $this->user(User::ROLE_SUPER_ADMIN, null);
        $adminJwt = $this->token($admin);
        $coachJwt = $this->token($coach);
        $superJwt = $this->token($super);
        $this->api('GET', '/api/users/me', $coachJwt);
        self::assertResponseIsSuccessful();
        self::assertSame($coach->getId(), $this->json()['id']);
        self::assertArrayNotHasKey('password', $this->json());
        $this->api('GET', '/api/users', $coachJwt);
        self::assertResponseStatusCodeSame(403);
        $this->api('GET', '/api/users', $adminJwt);
        self::assertResponseIsSuccessful();
        self::assertContains($coach->getId(), array_column($this->json(), 'id'));
        self::assertNotContains($outsider->getId(), array_column($this->json(), 'id'));
        $this->api('GET', '/api/users/'.$outsider->getId(), $adminJwt);
        self::assertResponseStatusCodeSame(403);
        $this->api('GET', '/api/users', $superJwt);
        self::assertResponseIsSuccessful();
        self::assertContains($outsider->getId(), array_column($this->json(), 'id'));
    }

    public function testOrganizationSearchIsRestrictedToSuperAdmin(): void
    {
        $org = $this->organization();
        $admin = $this->user(User::ROLE_ADMIN, $org);
        $super = $this->user(User::ROLE_SUPER_ADMIN, null);
        $adminJwt = $this->token($admin);
        $superJwt = $this->token($super);
        $url = '/api/organizations?name='.urlencode($org->getName());
        $this->api('GET', $url, $adminJwt);
        self::assertResponseStatusCodeSame(403);
        $this->api('GET', $url, $superJwt);
        self::assertResponseIsSuccessful();
        self::assertContains($org->getId(), array_column($this->json(), 'id'));
    }

    #[Group('regression')]
    public function testSelfCannotElevateOwnRole(): void
    {
        $user = $this->user(User::ROLE_TRAINEE, $this->organization());
        $id = $user->getId();
        $this->api('PATCH', '/api/users/'.$id, $this->token($user), ['role' => User::ROLE_CREATOR]);
        self::assertContains($this->client->getResponse()->getStatusCode(), [400, 403]);
        self::assertSame(User::ROLE_TRAINEE, $this->reload(User::class, $id)->getRole());
    }

    #[Group('regression')]
    public function testChangingPlainPasswordChangesStoredHash(): void
    {
        $user = $this->user(User::ROLE_COACH, $this->organization());
        $id = $user->getId();
        $newPassword = 'New-Password-987!';
        $this->api('PATCH', '/api/users/'.$id, $this->token($user), ['plainPassword' => ['first' => $newPassword, 'second' => $newPassword]]);
        $this->assertSuccessCode(200, 202);
        $fresh = $this->reload(User::class, $id);
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertTrue($hasher->isPasswordValid($fresh, $newPassword));
        self::assertFalse($hasher->isPasswordValid($fresh, self::PASSWORD));
    }

    #[Group('regression')]
    public function testSuperAdminCannotBeDeletedViaDirectCrud(): void
    {
        $super = $this->user(User::ROLE_SUPER_ADMIN, null);
        $target = $this->user(User::ROLE_SUPER_ADMIN, null);
        $id = $target->getId();
        $this->api('DELETE', '/api/users/'.$id, $this->token($super));
        self::assertContains($this->client->getResponse()->getStatusCode(), [400, 403, 409]);
        self::assertNotNull($this->reload(User::class, $id));
    }
    #[Group('regression')]
    public function testRegistrationEnforcesEightCharacterMinimum(): void
    {
        $payload = $this->registrationData();
        $payload['plainPassword'] = ['first' => 'abc', 'second' => 'abc'];
        $this->api('POST', '/api/register', null, $payload);
        self::assertResponseStatusCodeSame(400);
    }
}
