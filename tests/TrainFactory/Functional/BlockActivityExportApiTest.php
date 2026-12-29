<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Functional;

use App\Entity\{Activity, Block, Exercise, Session, User};
use App\Tests\TrainFactory\Support\{DatabaseTestCase, Fixtures};
use PHPUnit\Framework\Attributes\Group;

final class BlockActivityExportApiTest extends DatabaseTestCase
{
    #[Group('regression')]
    public function testActivityCreateReadUpdateDeleteAndKeepExercises(): void
    {
        $user = $this->user(User::ROLE_CREATOR, $this->organization());
        $jwt = $this->token($user);
        $data = Fixtures::sessionData()['blocks'][0]['activities'][0];
        $this->api('POST', '/api/activities', $jwt, $data);
        self::assertResponseStatusCodeSame(201);
        $id = $this->json()['id'];
        $exerciseIds = array_column($this->json()['exercises'], 'id');
        self::assertCount(2, $exerciseIds);
        $this->api('PATCH', '/api/activities/'.$id, $jwt, ['name' => 'Renamed']);
        $this->assertSuccessCode(200, 201, 202);
        $activity = $this->reload(Activity::class, $id);
        self::assertSame('Renamed', $activity->getName());
        self::assertSame($exerciseIds, array_map(static fn(Exercise $e) => $e->getId(), $activity->getOrderedExercises()));
        $this->api('GET', '/api/activities', $jwt);
        self::assertResponseIsSuccessful();
        self::assertContains($id, array_column($this->json(), 'id'));
        $this->api('DELETE', '/api/activities/'.$id, $jwt);
        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->reload(Activity::class, $id));
        self::assertNotNull($this->em()->find(Exercise::class, $exerciseIds[0]));
    }

    public function testBlockCreatePatchAndDelete(): void
    {
        $user = $this->user(User::ROLE_CREATOR, $this->organization());
        $jwt = $this->token($user);
        $data = Fixtures::sessionData()['blocks'][0];
        $this->api('POST', '/api/blocs', $jwt, $data);
        self::assertResponseStatusCodeSame(201);
        $id = $this->json()['id'];
        $activityId = $this->json()['activities'][0]['id'];
        $this->api('PATCH', '/api/blocs/'.$id, $jwt, ['name' => 'Changed']);
        $this->assertSuccessCode(200, 201, 202);
        $block = $this->reload(Block::class, $id);
        self::assertSame('Changed', $block->getName());
        self::assertSame($activityId, $block->getSerializedActivities()[0]->getId());
        $this->api('GET', '/api/blocs', $jwt);
        self::assertResponseIsSuccessful();
        self::assertContains($id, array_column($this->json(), 'id'));
        $this->api('DELETE', '/api/blocs/'.$id, $jwt);
        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->reload(Block::class, $id));
        self::assertNotNull($this->em()->find(Activity::class, $activityId));
    }

    public function testStatsReturnExpectedCounters(): void
    {
        $user = $this->user(User::ROLE_CREATOR, $this->organization());
        $this->persist(Fixtures::session($user), Fixtures::exercise('A', $user));
        $this->api('GET', '/api/stats', $this->token($user));
        self::assertResponseIsSuccessful();
        $json = $this->json();
        self::assertGreaterThanOrEqual(1, (int) $json['nbSessions']);
        self::assertGreaterThanOrEqual(1, (int) $json['nbExercises']);
        self::assertArrayHasKey('nbBlocks', $json);
    }

    public function testExportXlsxForOwner(): void
    {
        $user = $this->user(User::ROLE_CREATOR, $this->organization());
        $jwt = $this->token($user);
        $this->api('POST', '/api/sessions', $jwt, Fixtures::sessionData());
        self::assertResponseStatusCodeSame(201);
        $id = $this->json()['id'];
        $this->api('GET', '/api/exports/sessions/'.$id.'/excel', $jwt);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('.xlsx', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
    }

    #[Group('regression')]
    public function testExportMustRespectResourceViewPermission(): void
    {
        $owner = $this->user(User::ROLE_CREATOR, $this->organization());
        $other = $this->user(User::ROLE_CREATOR, $this->organization());
        $ownerJwt = $this->token($owner);
        $otherJwt = $this->token($other);
        $this->api('POST', '/api/sessions', $ownerJwt, Fixtures::sessionData());
        self::assertResponseStatusCodeSame(201);
        $id = $this->json()['id'];
        $this->api('GET', '/api/exports/sessions/'.$id.'/excel', $otherJwt);
        self::assertContains(
            $this->client->getResponse()->getStatusCode(),
            [403, 404],
            'Une séance non accessible en lecture ne doit pas être exportable.'
        );
    }
}
