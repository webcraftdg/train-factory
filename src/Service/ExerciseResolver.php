<?php

namespace App\Service;

use App\Entity\Activity;
use App\Entity\Exercise;
use App\Entity\User;
use App\Enum\Visibility;
use App\Repository\ExerciseRepository;
use App\Security\Voter\ResourceVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class ExerciseResolver
{
    public function __construct(
        private readonly ExerciseRepository $exerciseRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly ValidatorInterface $validator,
        private readonly AuthorizationCheckerInterface $authorizationChecker
    ) {
    }

    /**
     * resolve
     *
     * @param  array                $data
     * @param  \App\Entity\Activity $entity
     * @param  int                  $activityIndex
     *
     * @return ErrorResolver
     */
    public function resolve(array $data, Activity $entity, int $activityIndex = 0): ErrorResolver
    {
        $errors = [];
        foreach($data as $index => $item) {

            $id = ($item['id']) ?? null;
            $group = 'exercise:create';
            if ($id === null) {
                $exercise = new Exercise();
                $this->entityManager->persist($exercise);
            } else {
                $group = 'exercise:update';
                $exercise = $this->exerciseRepository->find($id);
                if (!$this->authorizationChecker->isGranted(ResourceVoter::EDIT, $exercise)) {
                    throw new AccessDeniedException();
                }
                if ($exercise === null) {
                    $errors[] = [
                        'path' => 'activities['.$activityIndex.'].exercises['.$index.']',
                        'message' => 'Exercise not found => '.$id
                    ];
                }
            }
            /** @var Exercise $exercise */
            $exercise->setName($item['name'] ?? '');
            $content = $item['visibility'] ?? 'private';
            $value = Visibility::tryFrom($content) ?? Visibility::PRIVATE;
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
                $entity->addExercise($exercise);
            }
        }
        return new ErrorResolver($entity, $errors);
    }
}
