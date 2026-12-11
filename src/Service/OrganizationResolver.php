<?php

namespace App\Service;

use App\Entity\Organization;
use App\Repository\OrganizationRepository;
use Doctrine\ORM\EntityManagerInterface;

final class OrganizationResolver
{
    public function __construct(
        private OrganizationRepository $organizationRepository,
        private EntityManagerInterface $entityManager
    )
    {
    }


    /**
     * resolve
     *
     * @param  string $plainOrganization
     *
     * @return Organization | false
     */
    public function resolve(string $plainOrganization) : Organization | false
    {
        $organization = $this->organizationRepository->findOneBy(['name' => $plainOrganization]);
        if ($organization === null) {
            $organization = new Organization();
            $organization->setName($plainOrganization)
            ->setDescription('Organization : '.$plainOrganization)
            ->setActive(true);
            $this->entityManager->persist($organization);
        } else {
            $organization = false;
        }
        return $organization;
    }
}
