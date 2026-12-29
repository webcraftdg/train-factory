<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Functional;

use App\Entity\{Exercise, Session, User};
use App\Enum\Visibility;
use App\Tests\TrainFactory\Support\{DatabaseTestCase, Fixtures};

final class SessionApiTest extends DatabaseTestCase
{
    public function testFullCreationPatchOrderAndClone(): void
    {
        $org = $this->organization();
        $owner = $this->user(User::ROLE_CREATOR, $org);
        $ownerId = $owner->getId();
        $colleague = $this->user(User::ROLE_CREATOR, $org);
        $colleagueId = $colleague->getId();
        $jwt = $this->token($owner);
        $colleagueJwt = $this->token($colleague);

        $this->api('POST', '/api/sessions', $jwt, Fixtures::sessionData());
        self::assertResponseStatusCodeSame(201);
        $created = $this->json();
        $id = $created['id'];
        self::assertSame(480, $created['duration']);
        self::assertTrue($created['canEdit']);
        self::assertTrue(array_is_list($created['blocks']));
        self::assertTrue(array_is_list($created['blocks'][0]['activities']));
        $exerciseIds = array_column($created['blocks'][0]['activities'][0]['exercises'], 'id');
        self::assertCount(2, $exerciseIds);
        self::assertSame($ownerId, $this->reload(Session::class, $id)->getUser()->getId());

        // PATCH d'un seul attribut : les sous-objets restent liés.
        $this->api('PATCH', '/api/sessions/'.$id, $jwt, ['name' => 'Séance renommée']);
        $this->assertSuccessCode(200, 201, 202);
        $this->api('GET', '/api/sessions/'.$id, $jwt);
        self::assertResponseIsSuccessful();
        $data = $this->json();
        self::assertSame('Séance renommée', $data['name']);
        self::assertSame($exerciseIds, array_column($data['blocks'][0]['activities'][0]['exercises'], 'id'));

        // Payload de la séance sans les attributs de lecture.
        $entity = $this->reload(Session::class, $id);
        $payload = (new \App\Service\SessionNormalizer())->normalize($entity);
        unset($payload['id']);
        $payload['blocks'][0]['activities'][0]['exercises'] = array_reverse($payload['blocks'][0]['activities'][0]['exercises']);
        $this->api('PATCH', '/api/sessions/'.$id, $jwt, $payload);
        $this->assertSuccessCode(200, 201, 202);
        $this->em()->clear();
        $this->api('GET', '/api/sessions/'.$id, $jwt);
        self::assertResponseIsSuccessful();
        $after = $this->json();
        self::assertSame(array_reverse($exerciseIds), array_column($after['blocks'][0]['activities'][0]['exercises'], 'id'));

        // Le collègue peut lire et cloner la séance partagée mais ses exercices restent ceux de l'auteur.
        $this->api('GET', '/api/sessions/'.$id, $colleagueJwt);
        self::assertResponseIsSuccessful();
        self::assertFalse($this->json()['canEdit']);
        self::assertFalse($this->json()['blocks'][0]['activities'][0]['exercises'][0]['canEdit']);
        $this->api('POST', '/api/sessions/'.$id.'/clone', $colleagueJwt);
        $this->assertSuccessCode(201, 202);
        $copy = $this->json();
        self::assertNotSame($id, $copy['id']);
        self::assertNotSame($after['blocks'][0]['id'], $copy['blocks'][0]['id']);
        self::assertNotSame($after['blocks'][0]['activities'][0]['id'], $copy['blocks'][0]['activities'][0]['id']);
        self::assertSame(array_reverse($exerciseIds), array_column($copy['blocks'][0]['activities'][0]['exercises'], 'id'));
        self::assertSame($colleagueId, $this->reload(Session::class, $copy['id'])->getUser()->getId());
        self::assertSame($ownerId, $this->em()->find(Exercise::class, $exerciseIds[0])->getUser()->getId());
    }

    public function testVisibilityListsAndDirectAccess(): void
    {
        $org = $this->organization();
        $owner = $this->user(User::ROLE_CREATOR, $org);
        $peer = $this->user(User::ROLE_CREATOR, $org);
        $other = $this->user(User::ROLE_CREATOR, $this->organization());
        $admin = $this->user(User::ROLE_ADMIN, $org);
        $super = $this->user(User::ROLE_SUPER_ADMIN, null);
        $private = Fixtures::session($owner);
        $shared = Fixtures::session($owner, Visibility::ORGANIZATION);
        $outside = Fixtures::session($other, Visibility::ORGANIZATION);
        $global = Fixtures::session($super, Visibility::GLOBAL);
        $this->persist($private, $shared, $outside, $global);
        $ids = [$private->getId(), $shared->getId(), $outside->getId(), $global->getId()];
        $peerJwt = $this->token($peer);
        $adminJwt = $this->token($admin);
        $superJwt = $this->token($super);

        $this->api('GET', '/api/sessions', $peerJwt);
        self::assertResponseIsSuccessful();
        $actual = array_column($this->json(), 'id');
        self::assertNotContains($ids[0], $actual);
        self::assertContains($ids[1], $actual);
        self::assertNotContains($ids[2], $actual);
        self::assertContains($ids[3], $actual);

        foreach ([$ids[0], $ids[2]] as $forbidden) {
            $this->api('GET', '/api/sessions/'.$forbidden, $peerJwt);
            self::assertResponseStatusCodeSame(403);
        }
        $this->api('PATCH', '/api/sessions/'.$ids[1], $peerJwt, ['name' => 'Interdit']);
        self::assertResponseStatusCodeSame(403);
        $this->api('POST', '/api/sessions/'.$ids[3].'/clone', $peerJwt);
        self::assertResponseStatusCodeSame(403);
        $this->api('GET', '/api/sessions/'.$ids[0], $adminJwt);
        self::assertResponseIsSuccessful();
        $this->api('GET', '/api/sessions/'.$ids[2], $superJwt);
        self::assertResponseIsSuccessful();
    }

    public function testInvalidNestedUpdateDoesNotChangeDatabase(): void
    {
        $owner = $this->user(User::ROLE_CREATOR, $this->organization());
        $jwt = $this->token($owner);
        $this->api('POST', '/api/sessions', $jwt, Fixtures::sessionData());
        self::assertResponseStatusCodeSame(201);
        $id = $this->json()['id'];
        $entity = $this->reload(Session::class, $id);
        $before = (new \App\Service\SessionNormalizer())->normalize($entity);
        $payload = $before;
        unset($payload['id']);
        $payload['name'] = 'Ne doit pas être enregistré';
        $payload['blocks'][0]['activities'][0]['exercises'][0]['name'] = '';
        $this->api('PATCH', '/api/sessions/'.$id, $jwt, $payload);
        self::assertResponseStatusCodeSame(400);
        $fresh = $this->reload(Session::class, $id);
        self::assertSame($before, (new \App\Service\SessionNormalizer())->normalize($fresh));
    }

    public function testUnauthenticatedCannotSeeSessions(): void
    {
        $this->api('GET', '/api/sessions');
        self::assertResponseStatusCodeSame(401);
    }
}
