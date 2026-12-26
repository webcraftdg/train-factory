<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Functional;

use App\Entity\User;
use App\Enum\{NotificationActionStatus, NotificationStatus};
use App\Tests\TrainFactory\Support\{DatabaseTestCase, Fixtures};
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\Request;

final class BoNotificationTest extends DatabaseTestCase
{
    private function loginBo(User $user): void
    {
        // Le contexte du firewall peut avoir un nom différent de "main".
        $map = self::getContainer()->get('security.firewall.map');
        $config = $map->getFirewallConfig(Request::create('/bo/notification'));
        self::assertNotNull($config, 'Vérifier le firewall du back-office dans security.yaml.');
        self::assertFalse($config->isStateless());
        $this->client->loginUser($user, $config->getContext() ?? $config->getName());
    }

    public function testSuperAdminCanAccessListAndCsrfIsRequired(): void
    {
        $super = $this->user(User::ROLE_SUPER_ADMIN, null);
        $notification = Fixtures::notification()->setStatus(NotificationStatus::ERROR);
        $this->persist($notification);
        $id = $notification->getId();
        $this->loginBo($super);
        $this->client->request('GET', '/bo/notification');
        self::assertResponseIsSuccessful();
        $this->client->request('POST', '/bo/notification/'.$id.'/relancer', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/bo/notification/'.$id.'/annuler', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testOrganizationAdminCannotAccessBoNotifications(): void
    {
        $admin = $this->user(User::ROLE_ADMIN, $this->organization());
        $this->loginBo($admin);
        $this->client->request('GET', '/bo/notification');
        self::assertResponseStatusCodeSame(403);
    }

    #[Group('regression')]
    public function testTechnicalAndBusinessFiltersAreIndependent(): void
    {
        $super = $this->user(User::ROLE_SUPER_ADMIN, null);
        $email = 'filter-'.bin2hex(random_bytes(6)).'@example.test';
        $n = Fixtures::notification()->setEmail($email)
            ->setStatus(NotificationStatus::COMPLETED)
            ->setActionStatus(NotificationActionStatus::PENDING);
        $this->persist($n);
        $this->loginBo($super);
        $this->client->request('GET', '/bo/notification?status=completed&actionStatus=pending');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString($email, (string) $this->client->getResponse()->getContent());
    }
}
