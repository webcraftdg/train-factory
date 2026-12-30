<?php

declare(strict_types=1);

namespace App\Tests\TrainFactory\Functional;

use App\Entity\User;
use App\Tests\TrainFactory\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class BoUserTest extends DatabaseTestCase
{
    private function loginBo(): void
    {
        $super = $this->user(User::ROLE_SUPER_ADMIN, null);
        $config = self::getContainer()->get('security.firewall.map')
            ->getFirewallConfig(Request::create('/bo/users'));

        self::assertNotNull($config);
        self::assertFalse($config->isStateless());

        $this->client->loginUser(
            $super,
            $config->getContext() ?? $config->getName()
        );
    }

    private function submitBoForm(string $url, array $data): void
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        $field = $crawler->filter('input[name="registration_form[_token]"]');
        self::assertCount(1, $field, 'Le formulaire utilisateur doit exposer son jeton CSRF.');

        $token = $field->attr('value');
        self::assertNotEmpty($token);

        $data['_token'] = $token;

        // POST direct pour tester la validation serveur, indépendamment
        // des attributs HTML required ou des contrôles JavaScript.
        $this->client->request('POST', $url, ['registration_form' => $data]);
    }

    private function newUserData(string $role, ?int $organizationId): array
    {
        return [
            'email' => 'bo-user-'.bin2hex(random_bytes(8)).'@example.test',
            'firstname' => 'Jean',
            'lastname' => 'Test',
            'role' => $role,
            'organization' => $organizationId === null ? '' : (string) $organizationId,
            'active' => '1',
            'plainPassword' => [
                'first' => self::PASSWORD,
                'second' => self::PASSWORD,
            ],
        ];
    }

    private function editUserData(User $user): array
    {
        $orgId = $user->getOrganization()?->getId();

        return [
            'email' => $user->getEmail(),
            'firstname' => $user->getFirstname(),
            'lastname' => $user->getLastname(),
            'role' => $user->getRole(),
            'organization' => $orgId === null ? '' : (string) $orgId,
            'active' => $user->isActive() ? '1' : '0',
            'plainPassword' => ['first' => '', 'second' => ''],
        ];
    }

    private function findUserByEmail(string $email): ?User
    {
        // Relire la base, et non l'objet éventuellement modifié par un
        // formulaire invalide dans l'identity map de Doctrine.
        $this->em()->clear();

        return $this->em()->getRepository(User::class)
            ->findOneBy(['email' => $email]);
    }

    private function assertInvalidBoForm(): void
    {
        self::assertContains(
            $this->client->getResponse()->getStatusCode(),
            [200, 422],
            'Un formulaire invalide doit être réaffiché sans redirection.'
        );
    }

    public static function roleOrganizationCases(): iterable
    {
        yield 'super-admin sans organisation' => [User::ROLE_SUPER_ADMIN, false, true];
        yield 'super-admin avec organisation' => [User::ROLE_SUPER_ADMIN, true, false];
        yield 'admin sans organisation' => [User::ROLE_ADMIN, false, false];
        yield 'admin avec organisation' => [User::ROLE_ADMIN, true, true];
        yield 'créateur sans organisation' => [User::ROLE_CREATOR, false, false];
        yield 'créateur avec organisation' => [User::ROLE_CREATOR, true, true];
        yield 'moniteur sans organisation' => [User::ROLE_COACH, false, false];
        yield 'moniteur avec organisation' => [User::ROLE_COACH, true, true];
        yield 'pratiquant sans organisation' => [User::ROLE_TRAINEE, false, false];
        yield 'pratiquant avec organisation' => [User::ROLE_TRAINEE, true, true];
    }

    #[DataProvider('roleOrganizationCases')]
    public function testCreateUserRespectsRoleAndOrganization(
        string $role,
        bool $withOrganization,
        bool $expectedValid
    ): void {
        $this->loginBo();
        $organizationId = $withOrganization ? $this->organization()->getId() : null;
        $data = $this->newUserData($role, $organizationId);

        $this->submitBoForm('/bo/users/creer', $data);

        if ($expectedValid) {
            self::assertResponseRedirects('/bo/users', 303);
            $fresh = $this->findUserByEmail($data['email']);

            self::assertNotNull($fresh);
            self::assertSame($role, $fresh->getRole());
            self::assertSame($organizationId, $fresh->getOrganization()?->getId());
            self::assertTrue($fresh->isActive());
            self::assertTrue(
                self::getContainer()->get(UserPasswordHasherInterface::class)
                    ->isPasswordValid($fresh, self::PASSWORD)
            );
        } else {
            $this->assertInvalidBoForm();
            self::assertNull($this->findUserByEmail($data['email']));
        }
    }

    public static function asyncRoleOrganizationCases(): iterable
    {
        yield 'super-admin sans organisation' => [User::ROLE_SUPER_ADMIN, false, true];
        yield 'super-admin avec organisation' => [User::ROLE_SUPER_ADMIN, true, false];
        yield 'admin sans organisation' => [User::ROLE_ADMIN, false, false];
        yield 'admin avec organisation' => [User::ROLE_ADMIN, true, true];
    }

    #[DataProvider('asyncRoleOrganizationCases')]
    public function testAsyncCreationUsesTheSameOrganizationRule(
        string $role,
        bool $withOrganization,
        bool $expectedValid
    ): void {
        $this->loginBo();
        $organizationId = $withOrganization ? $this->organization()->getId() : null;
        $data = $this->newUserData($role, $organizationId);

        $this->submitBoForm('/bo/users/async-creer', $data);

        if ($expectedValid) {
            self::assertResponseStatusCodeSame(201);
            $fresh = $this->findUserByEmail($data['email']);

            self::assertNotNull($fresh);
            self::assertSame($role, $fresh->getRole());
            self::assertSame($organizationId, $fresh->getOrganization()?->getId());
            self::assertTrue(
                self::getContainer()->get(UserPasswordHasherInterface::class)
                    ->isPasswordValid($fresh, self::PASSWORD)
            );
        } else {
            $this->assertInvalidBoForm();
            self::assertNull($this->findUserByEmail($data['email']));
        }
    }

    public static function invalidCreationPasswords(): iterable
    {
        yield 'mot de passe vide' => ['', ''];
        yield 'trop court' => ['abc', 'abc'];
        yield 'confirmation différente' => ['New-Password-123!', 'Different-Password-456!'];
    }

    #[DataProvider('invalidCreationPasswords')]
    public function testCreationRejectsInvalidPassword(string $first, string $second): void
    {
        $this->loginBo();
        $data = $this->newUserData(User::ROLE_ADMIN, $this->organization()->getId());
        $data['plainPassword'] = ['first' => $first, 'second' => $second];

        $this->submitBoForm('/bo/users/creer', $data);

        $this->assertInvalidBoForm();
        self::assertNull($this->findUserByEmail($data['email']));
    }

    public static function editableRoles(): iterable
    {
        yield 'admin' => [User::ROLE_ADMIN];
        yield 'super-admin' => [User::ROLE_SUPER_ADMIN];
    }

    #[DataProvider('editableRoles')]
    public function testDeactivateUserWithoutChangingPassword(string $role): void
    {
        $this->loginBo();
        $organization = $role === User::ROLE_SUPER_ADMIN ? null : $this->organization();
        $target = $this->user($role, $organization);
        $id = $target->getId();
        $oldHash = $target->getPassword();
        $data = $this->editUserData($target);

        // Une case HTML décochée n'est pas envoyée.
        unset($data['active']);

        $this->submitBoForm('/bo/users/'.$id.'/editer', $data);

        self::assertResponseRedirects('/bo/users', 303);
        $fresh = $this->reload(User::class, $id);

        self::assertNotNull($fresh);
        self::assertFalse($fresh->isActive());
        self::assertSame($oldHash, $fresh->getPassword());
        self::assertSame($role, $fresh->getRole());
    }

    public function testEditCanChangePassword(): void
    {
        $this->loginBo();
        $target = $this->user(User::ROLE_ADMIN, $this->organization());
        $id = $target->getId();
        $oldHash = $target->getPassword();
        $newPassword = 'New-Password-987!';
        $data = $this->editUserData($target);
        $data['plainPassword'] = ['first' => $newPassword, 'second' => $newPassword];

        $this->submitBoForm('/bo/users/'.$id.'/editer', $data);

        self::assertResponseRedirects('/bo/users', 303);
        $fresh = $this->reload(User::class, $id);

        self::assertNotNull($fresh);
        self::assertNotSame($oldHash, $fresh->getPassword());

        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertTrue($hasher->isPasswordValid($fresh, $newPassword));
        self::assertFalse($hasher->isPasswordValid($fresh, self::PASSWORD));
    }

    public static function invalidEditPasswords(): iterable
    {
        yield 'trop court' => ['abc', 'abc'];
        yield 'confirmation différente' => ['New-Password-123!', 'Different-Password-456!'];
    }

    #[DataProvider('invalidEditPasswords')]
    public function testEditRejectsInvalidPassword(string $first, string $second): void
    {
        $this->loginBo();
        $target = $this->user(User::ROLE_ADMIN, $this->organization());
        $id = $target->getId();
        $oldHash = $target->getPassword();
        $data = $this->editUserData($target);
        $data['plainPassword'] = ['first' => $first, 'second' => $second];
        unset($data['active']);

        $this->submitBoForm('/bo/users/'.$id.'/editer', $data);

        $this->assertInvalidBoForm();
        $fresh = $this->reload(User::class, $id);

        self::assertNotNull($fresh);
        self::assertSame($oldHash, $fresh->getPassword());
        self::assertTrue($fresh->isActive(), 'Un formulaire invalide ne doit pas désactiver le compte.');
    }

    #[DataProvider('editableRoles')]
    public function testEditRejectsInconsistentOrganization(string $role): void
    {
        $this->loginBo();
        $organization = $this->organization();
        $target = $this->user(
            $role,
            $role === User::ROLE_SUPER_ADMIN ? null : $organization
        );
        $id = $target->getId();
        $oldOrganizationId = $target->getOrganization()?->getId();
        $data = $this->editUserData($target);

        // Retirer l'organisation d'un admin ou en ajouter une à un super-admin.
        $data['organization'] = $role === User::ROLE_SUPER_ADMIN
            ? (string) $organization->getId()
            : '';

        $this->submitBoForm('/bo/users/'.$id.'/editer', $data);

        $this->assertInvalidBoForm();
        $fresh = $this->reload(User::class, $id);

        self::assertNotNull($fresh);
        self::assertSame($oldOrganizationId, $fresh->getOrganization()?->getId());
        self::assertSame($role, $fresh->getRole());
    }
}
