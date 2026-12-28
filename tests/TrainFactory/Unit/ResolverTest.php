<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Unit;

use App\Entity\{Activity, Block, Exercise};
use App\Repository\{ActivityRepository, BlockRepository, ExerciseRepository};
use App\Security\Voter\ResourceVoter;
use App\Service\{ActivityResolver, BlockResolver, ExerciseResolver};
use App\Tests\TrainFactory\Support\Fixtures;
use App\Validator\ResourceAccessValidator;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ResolverTest extends TestCase
{
    private function exerciseResolver(array $existing = [], bool $view = true, bool $edit = true, ?ValidatorInterface $validator = null, ?EntityManagerInterface $em = null): ExerciseResolver
    {
        $repository = $this->createStub(ExerciseRepository::class);
        $repository->method('find')->willReturnCallback(static fn($id) => $existing[$id] ?? null);
        $auth = $this->createStub(AuthorizationCheckerInterface::class);
        $auth->method('isGranted')->willReturnCallback(static fn(string $attribute) => $attribute === ResourceVoter::VIEW ? $view : $edit);
        return new ExerciseResolver($repository, $em ?? $this->createStub(EntityManagerInterface::class),
            $validator ?? Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator(), new ResourceAccessValidator($auth));
    }

    public function testNewExerciseIsPersistedAndLinked(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('persist')->with(self::isInstanceOf(Exercise::class));
        $activity = new Activity();
        $result = $this->exerciseResolver(em: $em)->resolve([['name' => 'A', 'description' => 'Direct', 'visibility' => 'organization']], $activity);
        self::assertTrue($result->isValid());
        self::assertSame($activity, $result->entity);
        self::assertSame('A', $activity->getOrderedExercises()[0]->getName());
    }

    public function testReadOnlyExerciseCanBeLinkedWithoutModification(): void
    {
        $exercise = Fixtures::exercise('Original');
        $activity = new Activity();
        $resolver = $this->exerciseResolver([7 => $exercise], true, false);
        $result = $resolver->resolve([['id' => 7, 'name' => 'Changed', 'description' => 'Other']], $activity);
        self::assertTrue($result->isValid());
        self::assertSame([$exercise], $activity->getOrderedExercises());
        self::assertSame('Original', $exercise->getName());
    }

    public function testForbiddenAndMissingReportedWithoutRemovingRelations(): void
    {
        $exercise = Fixtures::exercise('Existing');
        $activity = (new Activity())->addExercise($exercise, 0);
        $result = $this->exerciseResolver([7 => $exercise], false, false)->resolve([['id' => 7], ['id' => 8]], $activity, 2, false, true);
        self::assertFalse($result->isValid());
        self::assertSame(403, $result->getStatusCode());
        self::assertSame('activities[2].exercises[0]', $result->errors[0]['path']);
        self::assertSame('activities[2].exercises[1]', $result->errors[1]['path']);
        self::assertSame([$exercise], $activity->getOrderedExercises());
    }

    public function testPatchWithoutSyncKeepsRelationsAndExplicitEmptyClears(): void
    {
        $exercise = Fixtures::exercise();
        $activity = (new Activity())->addExercise($exercise, 0);
        $resolver = $this->exerciseResolver();
        self::assertTrue($resolver->resolve([], $activity, syncRelations: false)->isValid());
        self::assertCount(1, $activity->getExercises());
        self::assertTrue($resolver->resolve([], $activity, syncRelations: true)->isValid());
        self::assertCount(0, $activity->getExercises());
    }

    public function testSyncReordersAndRemovesObsoleteLinks(): void
    {
        $a = Fixtures::exercise('A'); $b = Fixtures::exercise('B'); $c = Fixtures::exercise('C');
        $activity = (new Activity())->addExercise($a, 0)->addExercise($b, 1)->addExercise($c, 2);
        $resolver = $this->exerciseResolver([1 => $a, 2 => $b], true, false);
        $result = $resolver->resolve([['id' => 2], ['id' => 1]], $activity, syncRelations: true);
        self::assertTrue($result->isValid());
        self::assertSame([$b, $a], $activity->getOrderedExercises());
        self::assertCount(0, $c->getActivityExercises());
    }

    public function testEditableExerciseIsUpdated(): void
    {
        $exercise = Fixtures::exercise('Old');
        $result = $this->exerciseResolver([1 => $exercise])->resolve([['id' => 1, 'name' => 'New', 'description' => 'Changed']], new Activity());
        self::assertTrue($result->isValid());
        self::assertSame('New', $exercise->getName());
    }

    public function testValidationErrorsContainFullExercisePath(): void
    {
        $result = $this->exerciseResolver()->resolve([['name' => '', 'description' => '']], new Activity(), 3);
        self::assertFalse($result->isValid());
        self::assertContains('activities[3].exercises[0].name', array_column($result->errors, 'path'));
        self::assertContains('activities[3].exercises[0].description', array_column($result->errors, 'path'));
    }

    public function testCloneReusesExistingPrivateExerciseUnchanged(): void
    {
        $exercise = Fixtures::exercise('Private');
        $result = $this->exerciseResolver([1 => $exercise], false, false)->resolve([['id' => 1, 'name' => 'No change']], new Activity(), clone: true);
        self::assertTrue($result->isValid());
        self::assertSame([$exercise], $result->entity->getOrderedExercises());
        self::assertSame('Private', $exercise->getName());
    }

    private function treeResolver(): BlockResolver
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
        $auth = $this->createStub(AuthorizationCheckerInterface::class);
        $auth->method('isGranted')->willReturn(true);
        $access = new ResourceAccessValidator($auth);
        $exercise = new ExerciseResolver($this->createStub(ExerciseRepository::class), $em, $validator, $access);
        $activity = new ActivityResolver($this->createStub(ActivityRepository::class), $em, $validator, $exercise, $access);
        return new BlockResolver($this->createStub(BlockRepository::class), $em, $validator, $activity, $access);
    }

    public function testBuildSessionTreeAndCalculateDuration(): void
    {
        $data = Fixtures::sessionData();
        $session = Fixtures::session();
        $result = $this->treeResolver()->resolve($data['blocks'], $session);
        self::assertTrue($result->isValid(), json_encode($result->errors));
        self::assertSame(480, $session->getTotalDurationInSeconds());
        self::assertCount(2, $session->getSerializedBlocks()[0]->getSerializedActivities()[0]->getExercises());
    }

    public function testNestedActivityErrorPropagatesToRoot(): void
    {
        $data = Fixtures::sessionData()['blocks'];
        $data[0]['activities'][0]['duration'] = 'incorrect';
        $result = $this->treeResolver()->resolve($data, Fixtures::session());
        self::assertFalse($result->isValid());
        self::assertContains('blocks[0].activities[0].duration', array_column($result->errors, 'path'));
    }

    public function testExplicitEmptyBlocksClearsButPatchDoesNot(): void
    {
        $session = Fixtures::session()->addBlock((new Block()));
        $resolver = $this->treeResolver();
        self::assertTrue($resolver->resolve([], $session, syncRelations: false)->isValid());
        self::assertCount(1, $session->getBlocks());
        self::assertTrue($resolver->resolve([], $session, syncRelations: true)->isValid());
        self::assertCount(0, $session->getBlocks());
        self::assertSame(0, $session->getTotalDurationInSeconds());
    }
}
