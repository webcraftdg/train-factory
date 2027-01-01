<?php

namespace App\Serializer;

use App\Entity\User;
use App\Security\Voter\UserVoter;
use ArrayObject;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class UserNormalizer implements NormalizerInterface
{
    public function __construct(
        #[Autowire(service: 'serializer.normalizer.object')]
        private readonly NormalizerInterface $normalizer,
        private readonly AuthorizationCheckerInterface $authorizationChecker
    )
    {
    }

    public function supportsNormalization(
        mixed $data,
        ?string $format = null,
        array $context = []
    ): bool
    {
        return $data instanceof User;
    }

    public function getSupportedTypes(?string $format): array
    {
        return [
            User::class => true,
        ];
    }

    public function normalize(
        mixed $data,
        ?string $format = null,
        array $context = []
    ): array|string|int|float|bool|ArrayObject|null
    {
        $normalizeData = $this->normalizer->normalize(
            $data,
            $format,
            $context
        );

        if (in_array('user:list', (array) ($context['groups'] ?? []), true)) {
            $normalizeData['canDelete'] = $this->authorizationChecker
                ->isGranted(UserVoter::DELETE, $data);
            $normalizeData['accountDeletionRequest'] = $context['accountDeletionRequests'][$data->getId()] ?? null;
            $normalizeData['canCancelDeletion'] = $normalizeData['accountDeletionRequest'] !== null
                && $this->authorizationChecker->isGranted(UserVoter::CANCEL_DELETION, $data);
        }

        return $normalizeData;
    }
}
