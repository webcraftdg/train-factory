<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Functional;

use App\Entity\{Notification, Organization, User};
use App\Enum\{NotificationActionStatus, NotificationStatus, NotificationType};
use App\Tests\TrainFactory\Support\DatabaseTestCase;
use Symfony\Component\HttpFoundation\Request;

final class OrganizationLifecycleTest extends DatabaseTestCase
{
    private function loginBo(User $user): void
    {
        $map = self::getContainer()->get('security.firewall.map');
        $config = $map->getFirewallConfig(Request::create('/bo/organisations'));
        self::assertNotNull($config);
        self::assertFalse($config->isStateless());
        $this->client->loginUser(
            $user,
            $config->getContext() ?? $config->getName()
        );
    }

    private function deletionCsrf(int $organizationId): string
    {
        $crawler = $this->client->request('GET', '/bo/organisations');
        self::assertResponseIsSuccessful();

        $field = $crawler->filter(
            'form[action$="/'.$organizationId.'/supprimer"] input[name="_token"]'
        );

        self::assertCount(1, $field);
        $token = $field->attr('value');
        self::assertNotEmpty($token);

        return $token;
    }

    public function testLastAccountCreatesNotificationAndOrganizationCanBeDeletedManually(): void
    {
        $organization = $this->organization();
        $organizationId = $organization->getId();
        $organizationName = $organization->getName();

        $lastAdmin = $this->user(User::ROLE_ADMIN, $organization, false);
        $userId = $lastAdmin->getId();
        $super = $this->user(User::ROLE_SUPER_ADMIN, null);
        $superId = $super->getId();
        $superEmail = $super->getEmail();

        $this->api('DELETE', '/api/users/'.$userId, $this->token($super));
        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->reload(User::class, $userId));

        // Le départ du dernier utilisateur ne supprime pas l'organisation.
        self::assertNotNull($this->em()->find(Organization::class, $organizationId));

        $notifications = $this->em()->getRepository(Notification::class)->findBy([
            'email' => $superEmail,
            'type' => NotificationType::ORGANIZATION_EMPTY->value,
        ]);

        self::assertCount(1, $notifications);
        $notification = $notifications[0];
        self::assertSame(NotificationStatus::PENDING, $notification->getStatus());
        self::assertSame(NotificationActionStatus::COMPLETED, $notification->getActionStatus());
        self::assertSame($organizationId, $notification->getPayload()['organizationId']);
        self::assertSame($organizationName, $notification->getPayload()['organizationName']);

        // Suppression explicite par le super-administrateur depuis le BO.
        $this->loginBo($this->em()->find(User::class, $superId));
        $csrf = $this->deletionCsrf($organizationId);

        $this->client->request(
            'POST',
            '/bo/organisations/'.$organizationId.'/supprimer',
            ['_token' => $csrf]
        );

        self::assertResponseStatusCodeSame(303);
        self::assertNull($this->reload(Organization::class, $organizationId));
    }

    public function testOrganizationWithInactiveUserCannotBeDeletedEvenWithValidCsrf(): void
    {
        $organization = $this->organization();
        $id = $organization->getId();
        $super = $this->user(User::ROLE_SUPER_ADMIN, null);

        $this->loginBo($super);
        $csrf = $this->deletionCsrf($id);

        // Un utilisateur inactif a rejoint l'organisation depuis l'affichage.
        // On vérifie que l'action contrôle à nouveau les données côté serveur.
        $organization = $this->reload(Organization::class, $id);
        $member = $this->user(User::ROLE_COACH, $organization, false);
        $memberId = $member->getId();
        $connection = $this->em()->getConnection();

        $this->client->request(
            'POST',
            '/bo/organisations/'.$id.'/supprimer',
            ['_token' => $csrf]
        );
        self::assertResponseStatusCodeSame(409);

        // L'EntityManager peut être fermé après le rollback.
        self::assertSame($id, (int) $connection->fetchOne(
            'SELECT id FROM organization WHERE id = ?',
            [$id]
        ));
        self::assertSame($id, (int) $connection->fetchOne(
            'SELECT organization_id FROM `user` WHERE id = ?',
            [$memberId]
        ));
    }

    public function testOrganizationDeletionRequiresCsrf(): void
    {
        $organization = $this->organization();
        $id = $organization->getId();
        $super = $this->user(User::ROLE_SUPER_ADMIN, null);

        $this->loginBo($super);
        $this->client->request(
            'POST',
            '/bo/organisations/'.$id.'/supprimer',
            ['_token' => 'invalid']
        );

        self::assertResponseStatusCodeSame(403);
        self::assertNotNull($this->reload(Organization::class, $id));
    }

    public function testOrganizationAdminCannotDeleteOrganization(): void
    {
        $organization = $this->organization();
        $id = $organization->getId();
        $admin = $this->user(User::ROLE_ADMIN, $organization);

        $this->loginBo($admin);
        $this->client->request(
            'POST',
            '/bo/organisations/'.$id.'/supprimer',
            ['_token' => 'invalid']
        );

        self::assertResponseStatusCodeSame(403);
        self::assertNotNull($this->reload(Organization::class, $id));
    }

    public function testDeletingAccountDoesNotNotifyEmptyOrganizationIfMembersRemain(): void
    {
        $organization = $this->organization();
        $orgId = $organization->getId();
        $admin = $this->user(User::ROLE_ADMIN, $organization);
        $adminId = $admin->getId();
        $email = $admin->getEmail();
        $creator = $this->user(User::ROLE_CREATOR, $organization, false);
        $id = $creator->getId();

        $this->api('DELETE', '/api/users/'.$id, $this->token($admin));
        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->reload(User::class, $id));

        self::assertNotNull($this->em()->find(Organization::class, $orgId));
        self::assertNotNull($this->em()->find(User::class, $adminId));
        self::assertCount(0, $this->em()->getRepository(Notification::class)->findBy([
            'email' => $email,
            'type' => NotificationType::ORGANIZATION_EMPTY->value,
        ]));
    }
}
