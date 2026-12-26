<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Functional;

use App\Entity\{Exercise, Session, SessionPlanning, User};
use App\Enum\Visibility;
use App\Tests\TrainFactory\Support\{DatabaseTestCase, Fixtures};
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;

final class ExerciseAndPlanningApiTest extends DatabaseTestCase
{
    public function testExerciseCrudAndVisibility(): void
    {
        $org = $this->organization();
        $creator = $this->user(User::ROLE_CREATOR, $org);
        $peer = $this->user(User::ROLE_CREATOR, $org);
        $jwt = $this->token($creator);
        $peerJwt = $this->token($peer);
        $this->api('POST', '/api/exercices', $jwt, ['name' => 'Direct', 'description' => 'Travail', 'visibility' => 'organization']);
        self::assertResponseStatusCodeSame(201);
        $id = $this->json()['id'];
        $this->api('GET', '/api/exercices', $peerJwt);
        self::assertResponseIsSuccessful();
        $rows = array_column($this->json(), null, 'id');
        self::assertArrayHasKey($id, $rows);
        self::assertFalse($rows[$id]['canEdit']);
        $this->api('PATCH', '/api/exercices/'.$id, $peerJwt, ['name' => 'Unauthorized']);
        self::assertResponseStatusCodeSame(403);
        $this->api('PATCH', '/api/exercices/'.$id, $jwt, ['name' => 'Updated']);
        self::assertResponseStatusCodeSame(202);
        self::assertSame('Updated', $this->reload(Exercise::class, $id)->getName());
        $this->api('DELETE', '/api/exercices/'.$id, $jwt);
        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->reload(Exercise::class, $id));
    }

    #[Group('regression')]
    public function testCreatorCannotCreateGlobalExercise(): void
    {
        $user = $this->user(User::ROLE_CREATOR, $this->organization());
        $this->api('POST', '/api/exercices', $this->token($user), ['name' => 'Forbidden global', 'description' => 'Test', 'visibility' => 'global']);
        self::assertResponseStatusCodeSame(400);
    }

    public function testSuperAdminCanPublishGlobalExercise(): void
    {
        $user = $this->user(User::ROLE_SUPER_ADMIN, null);
        $this->api('POST', '/api/exercices', $this->token($user), ['name' => 'Global', 'description' => 'Test', 'visibility' => 'global']);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('global', $this->json()['visibility']);
    }

    public function testPlanningDateAndDeletePlanningKeepsSession(): void
    {
        $creator = $this->user(User::ROLE_CREATOR, $this->organization());
        $session = Fixtures::session($creator, Visibility::ORGANIZATION);
        $this->persist($session);
        $sid = $session->getId();
        $jwt = $this->token($creator);
        $url = '/api/session/plannings';
        $this->api('POST', $url, $jwt, ['session' => (string) $sid, 'date' => '2026-02-01', 'comment' => 'Cours', 'visibility' => 'private']);
        self::assertResponseStatusCodeSame(201);
        $pid = $this->json()['id'];
        $planning = $this->reload(SessionPlanning::class, $pid);
        self::assertInstanceOf(DateTimeImmutable::class, $planning->getDate());
        self::assertSame('2026-02-01', $planning->getDate()->format('Y-m-d'));
        self::assertSame($sid, $planning->getSession()->getId());
        $this->api('PATCH', $url.'/'.$pid, $jwt, ['date' => '2026-02-03']);
        $this->assertSuccessCode(200, 201, 202);
        self::assertSame('2026-02-03', $this->reload(SessionPlanning::class, $pid)->getDate()->format('Y-m-d'));
        $this->api('DELETE', $url.'/'.$pid, $jwt);
        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->reload(SessionPlanning::class, $pid));
        self::assertNotNull($this->em()->find(Session::class, $sid));
    }

    public function testDeletingSessionAlsoDeletesPlannings(): void
    {
        $user = $this->user(User::ROLE_CREATOR, $this->organization());
        $session = Fixtures::session($user);
        $this->persist($session);
        $planning = (new SessionPlanning())->setSession($session)->setUser($user)->setDate(new DateTimeImmutable('2026-02-01'));
        $this->persist($planning);
        $pid = $planning->getId();
        $sid = $session->getId();
        $this->api('DELETE', '/api/sessions/'.$sid, $this->token($user));
        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->reload(SessionPlanning::class, $pid));
        self::assertNull($this->em()->find(Session::class, $sid));
    }

    public function testPrivatePlanningIsVisibleToOrganizationAdminOnly(): void
    {
        $org = $this->organization();
        $creator = $this->user(User::ROLE_CREATOR, $org);
        $peer = $this->user(User::ROLE_CREATOR, $org);
        $admin = $this->user(User::ROLE_ADMIN, $org);
        $outsider = $this->user(User::ROLE_ADMIN, $this->organization());
        $session = Fixtures::session($creator);
        $this->persist($session);
        $planning = (new SessionPlanning())->setSession($session)->setUser($creator)->setDate(new DateTimeImmutable('2026-02-01'));
        $this->persist($planning);
        $id = $planning->getId();
        $tokens = [$this->token($peer), $this->token($outsider), $this->token($admin)];
        foreach ([$tokens[0], $tokens[1]] as $jwt) {
            $this->api('GET', '/api/session/plannings/'.$id, $jwt);
            self::assertResponseStatusCodeSame(403);
            $this->api('GET', '/api/session/plannings', $jwt);
            self::assertResponseIsSuccessful();
            self::assertNotContains($id, array_column($this->json(), 'id'));
        }
        $this->api('GET', '/api/session/plannings', $tokens[2]);
        self::assertResponseIsSuccessful();
        self::assertContains($id, array_column($this->json(), 'id'));
    }

    #[Group('regression')]
    public function testCannotPlanPrivateSessionOfAnotherOrganization(): void
    {
        $owner = $this->user(User::ROLE_CREATOR, $this->organization());
        $other = $this->user(User::ROLE_CREATOR, $this->organization());
        $session = Fixtures::session($owner, Visibility::PRIVATE);
        $this->persist($session);
        $this->api('POST', '/api/session/plannings', $this->token($other), ['session' => (string) $session->getId(), 'date' => '2026-02-01', 'visibility' => 'private']);
        self::assertContains($this->client->getResponse()->getStatusCode(), [400, 403, 404]);
    }
}
