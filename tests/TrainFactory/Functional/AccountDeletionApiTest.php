<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Functional;

use App\Entity\{Notification, User};
use App\Enum\{NotificationActionStatus, NotificationStatus};
use App\Repository\NotificationRepository;
use App\Tests\TrainFactory\Support\{DatabaseTestCase, Fixtures};
use PHPUnit\Framework\Attributes\Group;

final class AccountDeletionApiTest extends DatabaseTestCase
{
    #[Group('regression')]
    public function testConfirmedRequestCreatesNotificationAndDisablesUser(): void
    {
        $org = $this->organization();
        $this->user(User::ROLE_ADMIN, $org);
        $user = $this->user(User::ROLE_CREATOR, $org);
        $id = $user->getId();
        $this->api('POST', '/api/users/'.$id.'/request-deletion', $this->token($user), ['confirmed' => true]);
        self::assertResponseStatusCodeSame(201);
        $data = $this->json();
        self::assertNotEmpty($data['id']);
        self::assertArrayNotHasKey('cancellationTokenHash', $data['payload']);
        self::assertFalse($this->reload(User::class, $id)->isActive());
        self::assertTrue(self::getContainer()->get(NotificationRepository::class)->hasPendingAccountDeletionRequest($id));
    }

    #[Group('regression')]
    public function testUnconfirmedRequestMustNotDisableAccount(): void
    {
        $org = $this->organization();
        $this->user(User::ROLE_ADMIN, $org);
        $user = $this->user(User::ROLE_CREATOR, $org);
        $id = $user->getId();
        $this->api('POST', '/api/users/'.$id.'/request-deletion', $this->token($user), ['confirmed' => false]);
        self::assertResponseStatusCodeSame(400);
        self::assertTrue($this->reload(User::class, $id)->isActive());
        self::assertFalse(self::getContainer()->get(NotificationRepository::class)->hasPendingAccountDeletionRequest($id));
    }

    #[Group('regression')]
    public function testAdminCannotRequestDeletionInPlaceOfAnotherUser(): void
    {
        $org = $this->organization();
        $admin = $this->user(User::ROLE_ADMIN, $org);
        $user = $this->user(User::ROLE_CREATOR, $org);
        $id = $user->getId();
        $this->api('POST', '/api/users/'.$id.'/request-deletion', $this->token($admin), ['confirmed' => true]);
        self::assertResponseStatusCodeSame(403);
        self::assertTrue($this->reload(User::class, $id)->isActive());
    }

    public function testUnknownPublicCancellationTokenReturns404(): void
    {
        $this->client->request('GET', '/notification/cancel/'.str_repeat('f', 64));
        self::assertResponseStatusCodeSame(404);
    }

    public function testGetDoesNotCancelAndPostRequiresCsrfThenConsumesToken(): void
    {
        $user = $this->user(User::ROLE_CREATOR, $this->organization(), false);
        $id = $user->getId();
        $token = bin2hex(random_bytes(32));
        $notification = Fixtures::notification($user, $token)->setStatus(NotificationStatus::COMPLETED);
        $this->persist($notification);
        $nid = $notification->getId();
        $url = '/notification/cancel/'.$token;

        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertFalse($this->reload(User::class, $id)->isActive());
        self::assertSame(NotificationActionStatus::PENDING, $this->em()->find(Notification::class, $nid)->getActionStatus());
        $csrf = $crawler->filter('input[name="_token"]')->attr('value');
        self::assertNotEmpty($csrf);

        $this->client->request('POST', $url, ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->reload(User::class, $id)->isActive());

        $this->client->request('POST', $url, ['_token' => $csrf]);
        self::assertResponseIsSuccessful();
        self::assertTrue($this->reload(User::class, $id)->isActive());
        self::assertSame(NotificationActionStatus::CANCELLED, $this->em()->find(Notification::class, $nid)->getActionStatus());
        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(404);
    }

    public function testOrganizationDeletionOptionsAreRejected(): void
    {
        $organization = $this->organization();
        $this->user(User::ROLE_SUPER_ADMIN, null);
        $admin = $this->user(User::ROLE_ADMIN, $organization);
        $member = $this->user(User::ROLE_CREATOR, $organization);

        $adminId = $admin->getId();
        $memberId = $member->getId();

        $this->api('POST', '/api/users/'.$adminId.'/request-deletion', $this->token($admin), [
            'confirmed' => true,
            'deleteOrganization' => true,
            'deleteOrganizationUsers' => true,
        ]);

        self::assertResponseStatusCodeSame(400);
        self::assertTrue($this->reload(User::class, $adminId)->isActive());
        self::assertNotNull($this->reload(User::class, $memberId));
        self::assertFalse(
            self::getContainer()->get(NotificationRepository::class)
                ->hasPendingAccountDeletionRequest($adminId)
        );
    }
}
