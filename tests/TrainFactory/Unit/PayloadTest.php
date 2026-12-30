<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Unit;

use App\Model\Notification\AccountDeletionRequestPayload;
use App\Tests\TrainFactory\Support\Fixtures;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class PayloadTest extends TestCase
{
    public function testRoundTripWithAllProperties(): void
    {
        $payload = Fixtures::payload(null, str_repeat('a', 64))
            ->setOrganizationId(5)->setOrganizationName('Club')
            ->setDateRecipientSent(new DateTimeImmutable('2026-01-10T11:00:00+00:00'))
            ->setDateAcknowledgementSent(new DateTimeImmutable('2026-01-10T11:01:00+00:00'));
        $array = $payload->toArray();
        self::assertSame(42, $array['userId']);
        self::assertSame('2026-01-10T10:00:00+00:00', $array['dateRequest']);
        self::assertSame(hash('sha256', str_repeat('a', 64)), $array['cancellationTokenHash']);
        self::assertSame($array, AccountDeletionRequestPayload::fromArray(json_decode(json_encode($array, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR))->toArray());
    }

    public function testOptionalFieldsCanBeAbsent(): void
    {
        $array = Fixtures::payload()->toArray();
        foreach (['organizationId', 'organizationName', 'dateRecipientSent', 'dateAcknowledgementSent', 'cancellationTokenHash'] as $key) {
            unset($array[$key]);
        }
        $payload = AccountDeletionRequestPayload::fromArray($array);
        self::assertSame(Fixtures::payload()->toArray(), $payload->toArray());
    }
    public function testLegacyOrganizationOptionsAreIgnored(): void
    {
        $expected = Fixtures::payload()->toArray();
        $legacy = $expected;
        $legacy['deleteOrganization'] = true;
        $legacy['deleteOrganizationUsers'] = true;

        // Les anciennes notifications restent lisibles, sans effet métier.
        self::assertSame(
            $expected,
            AccountDeletionRequestPayload::fromArray($legacy)->toArray()
        );
    }
}
