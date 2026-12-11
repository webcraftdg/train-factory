<?php

namespace App\EventListener;

use App\Entity\User;
use App\Interface\OrganizationRessourceInterface;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;
use Symfony\Bundle\SecurityBundle\Security;

#[AsDoctrineListener(event: Events::prePersist)]
class ResourceOwnerListener
{

    public function __construct(
        private readonly Security $security
    ) {}

    public function prePersist(PrePersistEventArgs $args): void
    {
        $entity = $args->getObject();
        $user = $this->security->getUser();
        if ($entity instanceof OrganizationRessourceInterface && $entity->getUser() === null && $user instanceof User) {
            $entity->setUser($user);
        }
    }

}
