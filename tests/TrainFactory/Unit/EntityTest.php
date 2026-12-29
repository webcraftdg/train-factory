<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Unit;

use App\Entity\{Activity, Block, Exercise, Notification, Session, SessionPlanning, User};
use App\Enum\{ActiveState, DurationUnit, NotificationStatus, NotificationType, NotificationActionStatus, Visibility};
use App\Service\SessionNormalizer;
use App\Datapipeline\Provider\SessionRowProvider;
use App\Model\SessionOptions;
use App\Tests\TrainFactory\Support\Fixtures;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\{DataProvider, Group};
use PHPUnit\Framework\TestCase;

final class EntityTest extends TestCase
{
    public static function durations(): iterable
    {
        yield 'seconds' => ['30', false, 30];
        yield 'minutes' => ['480', false, 480];
        yield 'hydration' => ['480', true, 600];
        yield 'rounds' => ['2[120+60]', false, 360];
        yield 'rounds and hydration' => ['3[180+60]', true, 840];
        yield 'circuit training' => ['8[40+20]', false, 480];
        yield 'ten rounds' => ['10[40+20]', false, 600];
        yield 'zero' => ['0', false, 0];
        yield 'invalid' => ['abc', false, 0];
    }

    #[DataProvider('durations')]
    public function testActivityDuration(string $duration, bool $hydration, int $expected): void
    {
        self::assertSame($expected, (new Activity())->setDuration($duration)->setHydration($hydration)->getDurationInSeconds(DurationUnit::SECOND));
    }

    public function testExerciseOrderBelongsToRelationAndNoDuplicate(): void
    {
        $a = Fixtures::exercise('A'); $b = Fixtures::exercise('B');
        $first = new Activity(); $second = new Activity();
        $first->addExercise($a, 0)->addExercise($b, 1);
        $second->addExercise($b, 0)->addExercise($a, 1);
        self::assertSame([$a, $b], $first->getOrderedExercises());
        self::assertSame([$b, $a], $second->getOrderedExercises());
        $first->addExercise($a, 2);
        self::assertSame([$b, $a], $first->getSerializedExercises());
        self::assertCount(2, $first->getActivityExercises());
        self::assertCount(2, $a->getActivityExercises());
        $first->removeExercise($a);
        self::assertSame([$b], $first->getOrderedExercises());
        self::assertCount(1, $a->getActivityExercises());
        $first->removeAllExercises();
        self::assertCount(0, $first->getExercises());
        self::assertSame([$b, $a], $second->getOrderedExercises());
    }

    public function testDurationsAndSerializationOfNestedCollections(): void
    {
        $a = (new Activity())->setName('A')->setDuration('2[2+1]')->setHydration(true);
        $b = (new Activity())->setName('B')->setDuration('7');
        $block = (new Block())->setName('Corps')->addActivity($a)->addActivity($b);
        $session = Fixtures::session()->addBlock($block)->addBlock($block);
        self::assertCount(1, $session->getBlocks());
        $block->removeActivity($a);
        self::assertSame([$b], $block->getSerializedActivities());
        $session->removeAllBlocks();
        self::assertSame([], $session->getSerializedBlocks());
        $block->removeAllActivities();
        self::assertSame([], $block->getSerializedActivities());
    }

    public function testNormalizersKeepExercisesInOrder(): void
    {
        $a = Fixtures::exercise('A'); $b = Fixtures::exercise('B');
        $activity = (new Activity())->setName('Situation')->setDuration('5')->addExercise($a, 1)->addExercise($b, 0);
        $block = (new Block())->setName('Corps')->addActivity($activity);
        $session = Fixtures::session()->addBlock($block);
        $data = (new SessionNormalizer())->normalize($session);
        self::assertSame(['B', 'A'], array_column($data['blocks'][0]['activities'][0]['exercises'], 'name'));
        self::assertSame('private', $data['visibility']);
        $row = (new SessionRowProvider($session))->getRow();
        self::assertSame(['B', 'A'], array_column($row['blocks'][0]['activities'][0]['exercises'], 'name'));
    }

    public function testExplicitBlockAndActivityOrder(): void
    {
        $a = Fixtures::id(new Activity(), 1);
        $b = Fixtures::id(new Activity(), 2);
        $x = Fixtures::id(new Block(), 3);
        $y = Fixtures::id(new Block(), 4);
        $x->addActivity($a)->addActivity($b)->setActivityOrder([2, 1]);
        $s = Fixtures::session()->addBlock($x)->addBlock($y)->setBlockOrder([4, 3]);
        self::assertSame([$b, $a], $x->getOrderedActivities());
        self::assertSame([$y, $x], $s->getOrderedBlocks());
    }

    public function testUserAndPlanningOwnership(): void
    {
        $org = Fixtures::organization(1);
        $user = Fixtures::user(User::ROLE_CREATOR, $org);
        $session = Fixtures::session($user);
        $planning = (new SessionPlanning())->setUser($user)->setDate(new DateTimeImmutable('2026-01-20'));
        $session->addSessionPlanning($planning);
        self::assertSame($session, $planning->getSession());
        self::assertSame($org, $planning->getOrganization());
        self::assertSame('2026-01-20', $planning->getDate()->format('Y-m-d'));
        self::assertSame(ActiveState::ACTIVE, $user->getState());
        $user->setActive(false);
        self::assertSame(ActiveState::DESACTIVER, $user->getState());
        $session->removeSessionPlanning($planning);
        self::assertNull($planning->getSession());
    }

    public function testNotificationDefaultsAndPayload(): void
    {
        $n = new Notification();
        self::assertSame(NotificationStatus::PENDING, $n->getStatus());
        self::assertSame(0, $n->getAttempts());
        self::assertNull($n->getSerializedPayload());
        $n->incrementAttempts()->incrementAttempts();
        self::assertSame(2, $n->getAttempts());
        $n->setType(NotificationType::ACCOUNT_DELETED)->setPayload(['hello' => 'world']);
        self::assertSame('world', $n->getSerializedPayload()->hello);
        self::assertSame(Fixtures::payload()->toArray(), Fixtures::notification()->getSerializedPayload()->toArray());
    }

    #[Group('regression')]
    public function testNotificationDatesAreImmutable(): void
    {
        $n = new Notification();
        $n->onPrePersist();
        $n->onPreUpdate();
        $date = new DateTimeImmutable();
        $n->setDateSent($date);
        self::assertInstanceOf(DateTimeImmutable::class, $n->getDateCreate());
        self::assertInstanceOf(DateTimeImmutable::class, $n->getDateUpdate());
        self::assertSame($date, $n->getDateSent());
    }

    public function testEnumLabelsAndClasses(): void
    {
        foreach ([NotificationStatus::cases(), NotificationActionStatus::cases()] as $cases) {
            foreach ($cases as $case) {
                self::assertNotSame('', $case->getLabel());
                self::assertStringContainsString('bg-', $case->getCssClass());
                self::assertStringContainsString('text-', $case->getCssClass());
            }
        }
        foreach (NotificationType::cases() as $type) {
            self::assertNotSame('', $type->getLabel());
        }
        foreach (ActiveState::cases() as $state) {
            self::assertNotSame('', $state->label());
            self::assertNotSame('', $state->getColor());
            self::assertNotSame('', $state->getBorderClass());
            self::assertNotSame('', $state->getBadgeClass());
        }
    }

    public function testSharedBlockDurationDependsOnSessionUnit(): void
    {
        $activity = (new Activity())
            ->setDuration('8[40+20]');

        $block = (new Block())
            ->addActivity($activity);

        $first = (new Session())
            ->setOptions(
                (new SessionOptions())
                    ->setDurationUnit(DurationUnit::MINUTE)
            )
            ->addBlock($block);

        $second = (new Session())
            ->setOptions(
                (new SessionOptions())
                    ->setDurationUnit(DurationUnit::SECOND)
            )
            ->addBlock($block);

        self::assertSame(
            28800,
            $first->getTotalDurationInSeconds()
        );

        self::assertSame(
            480,
            $second->getTotalDurationInSeconds()
        );

        $activity->setDuration('10[40+20]');

        self::assertSame(
            36000,
            $first->getTotalDurationInSeconds()
        );

        self::assertSame(
            600,
            $second->getTotalDurationInSeconds()
        );
    }
}
