<?php

namespace App\Service;

use App\Entity\Activity;
use App\Entity\Block;
use App\Enum\Visibility;
use App\Repository\ActivityRepository;
use App\Security\Voter\ResourceVoter;
use App\Validator\ResourceAccessValidator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\Validator\ConstraintViolationInterface;

final class ActivityResolver
{
    public function __construct(
        private readonly ActivityRepository $activityRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly ValidatorInterface $validator,
        private readonly ExerciseResolver $exerciseResolver,
        private readonly ResourceAccessValidator $resourceAccessValidator
    ) {
    }

    /**
     * resolve
     *
     * @param  array             $data
     * @param  \App\Entity\Block $entity
     * @param  int               $entityIndex
     * @param  bool              $clone
     * @param  bool              $syncRelations
     *
     * @return ErrorResolver
     */
    public function resolve(array $data, Block $entity, int $entityIndex = 0, bool $clone = false, bool $syncRelations = false): ErrorResolver
    {
        $errors = [];
        if ($syncRelations === true) {
            $entity->removeAllActivities();
        }
        foreach($data as $index => $item) {
            $id = ($item['id']) ?? null;
            $group = 'activity:create';
            if ($id === null || $clone === true) {
                $activity = new Activity();
                $this->entityManager->persist($activity);
            } else {
                $group = 'activity:update';
                $path = sprintf(
                    'blocks[%d].activities[%d]',
                    $entityIndex,
                    $index
                );
                $activity = $this->activityRepository->find($id);
                if ($activity === null) {
                    $errors[] = [
                        'path' => $path,
                        'message' => 'Activity not found => '.$id
                    ];
                    continue;
                }
                $accessErrors = $this->resourceAccessValidator->validate(
                    entity: $activity,
                    permission: ResourceVoter::VIEW,
                    path: $path
                );
                if ($accessErrors !== []) {
                    $errors = array_merge($errors, $accessErrors);
                    continue;
                }
                //CHECK EDIT
                $permission = ($clone === true) ? ResourceVoter::DUPLICATE : ResourceVoter::EDIT;

                if ($this->resourceAccessValidator->isGranted(
                    entity: $activity,
                    permission: $permission
                ) === false) {
                    $entity->addActivity($activity);
                    continue;
                }
            }
            /**@var Activity $activity */
            $activity->setName($item['name'] ?? '');
            $activity->setDescription($item['description'] ?? null);
            $activity->setObjective($item['objective'] ?? null);
            $activity->setInstruction($item['instruction'] ?? null);
            $activity->setDuration($item['duration'] ?? null);
            $activity->setHydration($item['hydration'] ?? false);
            $content = $item['visibility'] ?? 'private';
            $value = match (true) {
                $content instanceof Visibility => $content,
                is_string($content) => Visibility::tryFrom($content) ?? Visibility::PRIVATE,
                default => Visibility::PRIVATE,
            };
            $activity->setVisibility($value);
            $activity->setSeparatorAfter($item['separatorAfter'] ?? false);
            $violations = $this->validator->validate($activity, groups:['Default', $group]);
            if (count($violations) > 0) {
                /** @var ConstraintViolationInterface $violation */
                foreach($violations as $violation) {
                    $errors[] = [
                        'path' => sprintf(
                            'blocks[%d].activities[%d].%s',
                            $entityIndex,
                            $index,
                            $violation->getPropertyPath()
                        ),
                        'message' => $violation->getMessage(),
                    ];
                }
            } else {
                $exercies = ($item['exercises']) ?? [];
                $syncRelations = ($item['exercises'] ?? null) !== null;

                /** @var ErrorResolver $errorResolver */
                $errorResolver = $this->exerciseResolver->resolve(
                    data: $exercies,
                    entity: $activity,
                    activityIndex: $index,
                    clone: $clone,
                    syncRelations:$syncRelations
                );
                if ($errorResolver->isValid() === false) {
                    $errors = array_merge($errors, $errorResolver->errors);
                } else {
                    $entity->addActivity($activity);
                }

            }
        }
        return new ErrorResolver($entity, $errors);
    }
}
