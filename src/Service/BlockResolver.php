<?php

namespace App\Service;

use App\Entity\Block;
use App\Entity\Session;
use App\Entity\User;
use App\Repository\BlockRepository;
use App\Security\Voter\ResourceVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
final class BlockResolver
{
    public function __construct(
        private readonly BlockRepository $blockRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly ValidatorInterface $validator,
        private readonly ActivityResolver $activityResolver,
        private readonly AuthorizationCheckerInterface $authorizationChecker

    ) {
    }

    /**
     * resolve
     *
     * @param  array               $data
     * @param  \App\Entity\User    $user
     * @param  \App\Entity\Session $entity
     * @param  int                 $entityIndex
     * @param  bool                $clone
     *
     * @return ErrorResolver
     */
    public function resolve(array $data, User $user, Session $entity, int $entityIndex = 0, bool $clone = false): ErrorResolver
    {
        $errors = [];
        foreach($data as $index => $item) {
            $id = ($item['id']) ?? null;
            $group = 'block:create';
            if ($id === null || $clone === true) {
                $block = new Block();
                $this->entityManager->persist($block);
            } else {
                $group = 'block:update';
                $block = $this->blockRepository->find($id);
                if (!$this->authorizationChecker->isGranted(ResourceVoter::EDIT, $entity)) {
                    throw new AccessDeniedException();
                }
                if ($block === null) {
                    $errors[] = [
                        'path' => 'session['.$entityIndex.'].block['.$index.']',
                        'message' => 'Block not found => '.$id
                    ];
                    continue;
                }
            }
            /**@var Block $block */
            $block->setName($item['name'] ?? '');
            $block->setDescription($item['description'] ?? null);
            $block->setObjective($item['objective'] ?? null);
            $block->setInstruction($item['instruction'] ?? null);
            if ($block->getUser() === null) {
                $block->setUser($user);
            }
            $block->setUser($user);
            $violations = $this->validator->validate($block, groups:['Default', $group]);
            if (count($violations) > 0) {
                /** @var ConstraintViolationInterface $violation */
                foreach($violations as $violation) {
                    $errors[] = [
                        'path' => sprintf(
                            'sessions[%d].blocks[%d].%s',
                            $entityIndex,
                            $index,
                            $violation->getPropertyPath()
                        ),
                        'message' => $violation->getMessage(),
                    ];
                }
            } else {
                $activities = ($item['activities']) ?? [];
                /** @var ErrorResolver $errorResolver */
                $errorResolver = $this->activityResolver->resolve(
                    user: $user,
                    data: $activities,
                    entity: $block,
                    entityIndex: $index,
                    clone: $clone
                );
                if ($errorResolver->isValid() === false) {
                    $errors = array_merge($errors, $errorResolver->errors);
                } else {
                    $block->setTotalDuration();
                    $entity->addBlock($block);
                }

            }
        }
        $entity->setTotalDuration();
        return new ErrorResolver($entity, $errors);
    }
}
