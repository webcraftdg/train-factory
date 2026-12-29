<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Support;

use App\Entity\{Organization, User};
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

abstract class DatabaseTestCase extends WebTestCase
{
    protected KernelBrowser $client;
    private ?Connection $testConnection = null;
    protected const PASSWORD = 'Test-TrainFactory-123!';

    protected function setUp(): void
    {
        parent::setUp();
        if (($_SERVER['TRAINFACTORY_TEST_DB'] ?? $_ENV['TRAINFACTORY_TEST_DB'] ?? getenv('TRAINFACTORY_TEST_DB')) !== '1') {
            self::markTestSkipped('Activer TRAINFACTORY_TEST_DB=1 après avoir configuré une base dédiée.');
        }

        $this->client = self::createClient();
        $this->client->disableReboot();
        self::assertSame('test', self::$kernel->getEnvironment());
        $connection = $this->em()->getConnection();
        $params = $connection->getParams();
        $dbname = (string) ($params['dbname'] ?? '');
        if (!preg_match('/_test(?:_?[0-9]+)?$/i', $dbname)) {
            self::fail('Sécurité : le nom de la base doit se terminer par _test (éventuellement suivi du numéro de processus).');
        }
        // Vérification côté serveur, pas seulement dans DATABASE_URL.
        self::assertSame($dbname, $connection->fetchOne('SELECT DATABASE()'));
        $connection->beginTransaction();
        $this->testConnection = $connection;
    }

    protected function tearDown(): void
    {
        try {
            if ($this->testConnection !== null) {
                self::assertTrue($this->testConnection->isTransactionActive(), 'La transaction de test a disparu ; vérifier le reset du kernel / de Doctrine.');
                while ($this->testConnection->isTransactionActive()) {
                    $this->testConnection->rollBack();
                }
            }
        } finally {
            $this->testConnection = null;
            parent::tearDown();
        }
    }

    protected function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    protected function persist(object ...$entities): void
    {
        foreach ($entities as $entity) {
            $this->em()->persist($entity);
        }
        $this->em()->flush();
    }

    protected function organization(bool $active = true): Organization
    {
        $organization = Fixtures::organization(active: $active);
        $this->persist($organization);
        return $organization;
    }

    protected function user(string $role, ?Organization $org, bool $active = true): User
    {
        $user = Fixtures::user($role, $org, active: $active);
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        $user->setPassword($hasher->hashPassword($user, self::PASSWORD));
        $this->persist($user);
        return $user;
    }

    protected function token(User $user): string
    {
        return self::getContainer()->get(JWTTokenManagerInterface::class)->create($user);
    }

    protected function api(string $method, string $url, ?string $jwt = null, ?array $payload = null): void
    {
        // Ne pas utiliser loginUser() : le firewall API est stateless.
        $headers = ['HTTP_ACCEPT' => 'application/json'];
        if ($jwt !== null) {
            $headers['HTTP_AUTHORIZATION'] = 'Bearer '.$jwt;
        }
        if ($payload !== null) {
            $headers['CONTENT_TYPE'] = 'application/json';
        }
        $this->client->request($method, $url, [], [], $headers, $payload === null ? null : json_encode($payload, JSON_THROW_ON_ERROR));
    }

    protected function json(): array
    {
        $response = $this->client->getResponse();
        return json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    protected function reload(string $class, int $id): ?object
    {
        $this->em()->clear();
        return $this->em()->find($class, $id);
    }

    protected function assertSuccessCode(int ...$allowed): void
    {
        $response = $this->client->getResponse();
        self::assertContains($response->getStatusCode(), $allowed, substr((string) $response->getContent(), 0, 1000));
    }
}
