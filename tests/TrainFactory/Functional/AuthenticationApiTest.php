<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Functional;

use App\Entity\{RefreshToken, User};
use App\Service\AccountDeletionRequestService;
use App\Tests\TrainFactory\Support\DatabaseTestCase;
use Symfony\Component\BrowserKit\Cookie;
use DateTime;

final class AuthenticationApiTest extends DatabaseTestCase
{
    public function testLoginAndAuthenticatedProfile(): void
    {
        $user = $this->user(User::ROLE_COACH, $this->organization());
        $this->api('POST', '/api/login', null, ['email' => $user->getEmail(), 'password' => self::PASSWORD]);
        self::assertResponseIsSuccessful();
        $jwt = $this->json()['token'];
        self::assertNotEmpty($jwt);
        $this->api('GET', '/api/users/me', $jwt);
        self::assertResponseIsSuccessful();
        self::assertSame($user->getId(), $this->json()['id']);
    }

    public function testBadPasswordAndInactiveAccountCannotLogin(): void
    {
        $user = $this->user(User::ROLE_COACH, $this->organization());
        $inactive = $this->user(User::ROLE_COACH, $this->organization(), false);
        foreach ([[$user, 'wrong-password'], [$inactive, self::PASSWORD]] as [$account, $password]) {
            $this->api('POST', '/api/login', null, ['email' => $account->getEmail(), 'password' => $password]);
            self::assertContains($this->client->getResponse()->getStatusCode(), [401, 403]);
        }
    }

    public function testOldJwtIsRejectedAfterDeletionRequest(): void
    {
        $org = $this->organization();
        $this->user(User::ROLE_ADMIN, $org);
        $user = $this->user(User::ROLE_CREATOR, $org);
        $jwt = $this->token($user);
        $this->api('GET', '/api/users/me', $jwt);
        self::assertResponseIsSuccessful();
        $managed = $this->reload(User::class, $user->getId());
        self::getContainer()->get(AccountDeletionRequestService::class)->create($managed);
        $this->em()->clear();
        $this->api('GET', '/api/users/me', $jwt);
        self::assertContains($this->client->getResponse()->getStatusCode(), [401, 403], 'Le JWT déjà émis doit être refusé après désactivation.');
    }

    public function testLogoutRevokesRefreshToken(): void
    {
        $user = $this->user(User::ROLE_COACH, $this->organization());
        $raw = bin2hex(random_bytes(32));
        $refresh = new RefreshToken();
        $refresh->setRefreshToken($raw);
        $refresh->setUsername($user->getEmail());
        $refresh->setValid(new DateTime('+1 day'));
        $this->persist($refresh);
        // Le test du cookie ne dépend pas du réglage Secure du vrai cookie de login.
        $this->client->getCookieJar()->set(new Cookie('refresh_token', $raw, null, '/api', 'localhost'));
        $this->api('POST', '/api/logout', $this->token($user));
        self::assertResponseStatusCodeSame(204);
        $this->em()->clear();
        self::assertNull($this->em()->getRepository(RefreshToken::class)->findOneBy(['refreshToken' => $raw]));
    }
}
