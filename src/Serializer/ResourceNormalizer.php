<?php

namespace App\Serializer;

use App\Interface\OrganizationRessourceInterface;
use App\Security\Voter\ResourceVoter;
use ArrayObject;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use App\Entity\Session;
use App\Entity\Block;
use App\Enum\DurationUnit;
use App\Service\DurationFormatter;

final class ResourceNormalizer implements NormalizerInterface
{

    private const SESSION_DURATION_UNIT = 'session_duration_unit';

    public function __construct(
        #[Autowire(service:'serializer.normalizer.object')] private readonly NormalizerInterface $nomalizer,
        private readonly AuthorizationCheckerInterface $authorizationChecker
    )
    {
    }
    /**
     * support normalization
     *
     * @param  mixed       $data
     * @param  string|null $format
     * @param  array       $context
     *
     * @return bool
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof OrganizationRessourceInterface;
    }

    /**
     * get support types
     *
     * @param  string|null $format
     *
     * @return array
     */
    public function getSupportedTypes(?string $format): array
    {
        return [
            OrganizationRessourceInterface::class => true,
        ];
    }

    /**
     * nortmalize
     *
     * @param  mixed                                         $data
     * @param  string|null                                   $format
     * @param  array                                         $context
     *
     * @return array|string|int|float|bool|\ArrayObject|null
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array|string|int|float|bool|ArrayObject|null
    {
        if ($data instanceof Session) {
            $context[self::SESSION_DURATION_UNIT] = $data->getOptions()->getDurationUnit();
        }
        $normalizeData = $this->nomalizer->normalize($data, $format, $context);
        $normalizeData['canEdit'] = $this->authorizationChecker->isGranted(ResourceVoter::EDIT, $data);
        $normalizeData['createdBy'] = $data->getUser()?->getFullName();
        if ($data instanceof Block) {
            $unit = $context[self::SESSION_DURATION_UNIT] ?? null;

            $normalizeData['duration'] = $unit instanceof DurationUnit
                ? $data->getTotalDurationInSeconds($unit)
                : null;
        }

        if (
            ($data instanceof Session || $data instanceof Block)
            && array_key_exists('duration', $normalizeData)
        ) {
            $duration = $normalizeData['duration'];

            $normalizeData['durationLabel'] = $duration !== null
                ? DurationFormatter::format($duration)
                : null;
        }

        return $normalizeData;
    }
}
