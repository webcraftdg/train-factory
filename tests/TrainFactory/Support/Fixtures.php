<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Support;

use App\Entity\{Activity, Block, Exercise, Notification, Organization, Session, User};
use App\Enum\{NotificationActionStatus, NotificationType, Visibility};
use App\Model\Notification\AccountDeletionRequestPayload;
use DateTimeImmutable;
use ReflectionProperty;

final class Fixtures
{
    // Attribue des identifiants seulement aux objets non persistés des tests unitaires.
    public static function id(object $entity, int $id): object
    {
        (new ReflectionProperty($entity, 'id'))->setValue($entity, $id);
        return $entity;
    }

    public static function organization(?int $id = null, bool $active = true): Organization
    {
        $organization = (new Organization())->setName('Club test '.bin2hex(random_bytes(6)))
            ->setDescription('Organisation de test')->setActive($active);
        if ($id !== null) {
            self::id($organization, $id);
        }
        return $organization;
    }

    public static function user(string $role = User::ROLE_CREATOR, ?Organization $org = null, ?int $id = null, bool $active = true): User
    {
        $user = (new User())->setEmail('test-'.bin2hex(random_bytes(8)).'@example.test')
            ->setFirstname('Jean')->setLastname('Test')->setRole($role)
            ->setOrganization($org)->setActive($active);
        if ($id !== null) {
            self::id($user, $id);
        }
        return $user;
    }

    public static function payload(?User $user = null, ?string $token = null): AccountDeletionRequestPayload
    {
        return (new AccountDeletionRequestPayload())
            ->setUserId($user?->getId() ?? 42)
            ->setFirstname($user?->getFirstname() ?? 'Jean')
            ->setLastname($user?->getLastname() ?? 'Test')
            ->setEmail($user?->getEmail() ?? 'requester@example.test')
            ->setOrganizationId($user?->getOrganization()?->getId())
            ->setOrganizationName($user?->getOrganization()?->getName())
            ->setDateRequest(new DateTimeImmutable('2026-01-10T10:00:00+00:00'))
            ->setDateEligible(new DateTimeImmutable('2026-01-17T10:00:00+00:00'))
            ->setCancellationTokenHash($token === null ? null : hash('sha256', $token));
    }

    public static function notification(?User $user = null, ?string $token = null): Notification
    {
        return (new Notification())->setEmail('admin@example.test')
            ->setType(NotificationType::ACCOUNT_DELETION_REQUEST)
            ->setActionStatus(NotificationActionStatus::PENDING)
            ->setPayload(self::payload($user, $token)->toArray());
    }

    public static function exercise(string $name = 'Direct', ?User $owner = null): Exercise
    {
        return (new Exercise())->setName($name)->setDescription('Consigne '.$name)->setUser($owner);
    }

    public static function session(?User $owner = null, Visibility $visibility = Visibility::PRIVATE): Session
    {
        return (new Session())->setName('Séance '.bin2hex(random_bytes(5)))
            ->setDescription('Description séance')->setTarget('Adultes')->setDuration(0)
            ->setVisibility($visibility)->setUser($owner);
    }

    public static function sessionData(): array
    {
        return [
            'name' => 'Séance test '.bin2hex(random_bytes(5)),
            'description' => 'Travail technique',
            'target' => 'Adultes',
            'visibility' => 'organization',
            'blocks' => [[
                'name' => 'Corps', 'description' => 'Technique', 'visibility' => 'organization',
                'activities' => [[
                    'name' => 'Situation', 'description' => 'Duo', 'duration' => '2[2+1]',
                    'visibility' => 'organization', 'hydration' => true, 'separatorAfter' => false,
                    'exercises' => [
                        ['name' => 'A', 'description' => 'Attaque', 'visibility' => 'private'],
                        ['name' => 'B', 'description' => 'Défense', 'visibility' => 'private'],
                    ],
                ]],
            ]],
        ];
    }
}
