<?php

namespace App\Service;

use App\Entity\Activity;
use App\Entity\Exercise;
use App\Enum\Visibility;
use App\Repository\ExerciseRepository;
use App\Security\Voter\ResourceVoter;
use App\Validator\ResourceAccessValidator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\Validator\ConstraintViolationInterface;

final class ExerciseResolver
{
    public function __construct(
        private readonly ExerciseRepository $exerciseRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly ValidatorInterface $validator,
        private readonly ResourceAccessValidator $resourceAccessValidator
    ) {
    }

    /**
     * Resolve
     *
     * @param  array                $data
     * @param  \App\Entity\Activity $entity
     * @param  int                  $activityIndex
     * @param  bool                 $clone
     * @param  bool                 $syncRelations
     *
     * @return ErrorResolver
     */
    public function resolve(array $data, Activity $entity, int $activityIndex = 0, bool $clone = false, bool $syncRelations = false): ErrorResolver
    {
        $errors = [];
        $resolvedExercises = [];
        foreach($data as $index => $item) {

            $id = ($item['id']) ?? null;
            $group = 'exercise:create';
            if ($id === null) {
                $exercise = new Exercise();
                $this->entityManager->persist($exercise);
            } else {
                $group = 'exercise:update';
                $path = sprintf(
                    'activities[%d].exercises[%d]',
                    $activityIndex,
                    $index
                );
                $exercise = $this->exerciseRepository->find($id);
                if ($exercise === null) {
                    $errors[] = [
                        'path' => $path,
                        'message' => 'Exercise not found => '.$id
                    ];
                    continue;
                }
                if($clone === true) {
                    $entity->addExercise($exercise, $index);
                    $resolvedExercises[] = $exercise;
                    continue;
                }
                //Check VIEW
                $accessErrors = $this->resourceAccessValidator->validate(
                    entity: $exercise,
                    permission: ResourceVoter::VIEW,
                    path: $path
                );
                if ($accessErrors !== []) {
                    $errors = array_merge($errors, $accessErrors);
                    continue;
                }
                //CHECK EDIT
                if ($this->resourceAccessValidator->isGranted(
                    entity: $exercise,
                    permission: ResourceVoter::EDIT
                ) === false) {
                    $entity->addExercise($exercise, $index);
                    $resolvedExercises[] = $exercise;
                    continue;
                }

            }
            /** @var Exercise $exercise */
            $exercise->setName($item['name'] ?? '');
            $content = $item['visibility'] ?? Visibility::PRIVATE->value;
            $value = match (true) {
                $content instanceof Visibility => $content,
                is_string($content) => Visibility::tryFrom($content) ?? Visibility::PRIVATE,
                default => Visibility::PRIVATE,
            };
            $exercise->setVisibility($value);
            $exercise->setDescription($item['description'] ?? null);
            $violations = $this->validator->validate($exercise, groups:['Default', $group]);
            if (count($violations) > 0) {
                /** @var ConstraintViolationInterface $violation */
                foreach($violations as $violation) {
                    $errors[] = [
                        'path' => sprintf(
                            'activities[%d].exercises[%d].%s',
                            $activityIndex,
                            $index,
                            $violation->getPropertyPath()
                        ),
                        'message' => $violation->getMessage(),
                    ];
                }
            } else {
                $entity->addExercise($exercise, $index);
                $resolvedExercises[] = $exercise;
            }
        }
        //remove old Relation
        if ($syncRelations === true && $errors === []) {
            foreach ($entity->getExercises() as $exercise) {
                if (in_array($exercise, $resolvedExercises, true) === false) {
                    $entity->removeExercise($exercise);
                }
            }
        }
        return new ErrorResolver($entity, $errors);
    }
}
