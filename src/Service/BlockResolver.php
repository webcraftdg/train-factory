<?php

namespace App\Service;

use App\Entity\Block;
use App\Entity\Session;
use App\Enum\Visibility;
use App\Repository\BlockRepository;
use App\Security\Voter\ResourceVoter;
use App\Validator\ResourceAccessValidator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\Validator\ConstraintViolationInterface;
final class BlockResolver
{
    public function __construct(
        private readonly BlockRepository $blockRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly ValidatorInterface $validator,
        private readonly ActivityResolver $activityResolver,
        private readonly ResourceAccessValidator $resourceAccessValidator,

    ) {
    }

    /**
     * resolve
     *
     * @param  array               $data
     * @param  \App\Entity\Session $entity
     * @param  int                 $entityIndex
     * @param  bool                $clone
     * @param  bool                $syncRelations
     *
     * @return ErrorResolver
     */
    public function resolve(
        array $data,
        Session $entity,
        int $entityIndex = 0,
        bool $clone = false,
        bool $syncRelations = false): ErrorResolver
    {
        $errors = [];
        if ($syncRelations === true) {
            $entity->removeAllBlocks();
        }
        foreach($data as $index => $item) {
            $id = ($item['id']) ?? null;
            $group = 'block:create';
            if ($id === null || $clone === true) {
                $block = new Block();
                $this->entityManager->persist($block);
            } else {
                $path = sprintf(
                    'sessions[%d].blocks[%d]',
                    $entityIndex,
                    $index
                );
                $group = 'block:update';
                $block = $this->blockRepository->find($id);
                if ($block === null) {
                    $errors[] = [
                        'path' => $path,
                        'message' => 'Block not found => '.$id
                    ];
                    continue;
                }
                $accessErrors = $this->resourceAccessValidator->validate(
                    entity: $block,
                    permission: ResourceVoter::VIEW,
                    path: sprintf(
                        $path,
                        $entityIndex,
                        $index
                    )
                );
                if ($accessErrors !== []) {
                    $errors = array_merge($errors, $accessErrors);
                    continue;
                }
                //CHECK EDIT
                $permission = ($clone === true) ? ResourceVoter::DUPLICATE : ResourceVoter::EDIT;
                if ($this->resourceAccessValidator->isGranted(
                    entity: $block,
                    permission: $permission
                ) === false) {
                    $entity->addBlock($block);
                    continue;
                }
            }
            /**@var Block $block */
            $block->setName($item['name'] ?? '');
            $block->setDescription($item['description'] ?? null);
            $block->setObjective($item['objective'] ?? null);
            $block->setInstruction($item['instruction'] ?? null);
            $content = $item['visibility'] ?? 'private';
            $value = match (true) {
                $content instanceof Visibility => $content,
                is_string($content) => Visibility::tryFrom($content) ?? Visibility::PRIVATE,
                default => Visibility::PRIVATE,
            };
            $block->setVisibility($value);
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
                $syncRelations = ($item['activities'] ?? null) !== null;
                /** @var ErrorResolver $errorResolver */
                $errorResolver = $this->activityResolver->resolve(
                    data: $activities,
                    entity: $block,
                    entityIndex: $index,
                    clone: $clone,
                    syncRelations:$syncRelations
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
