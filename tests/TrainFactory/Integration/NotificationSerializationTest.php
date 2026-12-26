<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Integration;

use App\Tests\TrainFactory\Support\Fixtures;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Serializer\SerializerInterface;

final class NotificationSerializationTest extends KernelTestCase
{
    public function testDetailSerializationDoesNotLeakTokenHash(): void
    {
        self::bootKernel();
        $token = str_repeat('d', 64);
        $notification = Fixtures::notification(null, $token);
        $json = self::getContainer()->get(SerializerInterface::class)->serialize($notification, 'json', ['groups' => ['notification:detail']]);
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('account_deletion_request', $data['type']);
        self::assertSame('pending', $data['actionStatus']);
        self::assertSame(42, $data['payload']['userId']);
        self::assertArrayNotHasKey('cancellationTokenHash', $data['payload']);
        self::assertStringNotContainsString(hash('sha256', $token), $json);
    }
    #[\PHPUnit\Framework\Attributes\Group('regression')]
    public function testDeletionConfirmationMustBeExplicitlyTrue(): void
    {
        self::bootKernel();
        $factory = self::getContainer()->get(\Symfony\Component\Form\FormFactoryInterface::class);
        $type = \App\Form\Api\ApiAccountDeletionRequestFormType::class;
        foreach ([['confirmed' => false], []] as $data) {
            $form = $factory->create($type);
            $form->submit($data);
            self::assertFalse($form->isValid(), 'Une confirmation absente ou fausse ne doit pas valider la demande.');
        }
    }
}
