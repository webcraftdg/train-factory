<?php

namespace App\Interface;

use App\Entity\Organization;
use App\Entity\User;
use App\Enum\Visibility;

interface OrganizationRessourceInterface
{
    public function getUser(): ?User;
    public function getOrganization(): ? Organization;
    public function getVisibility(): Visibility;
    public function setUser(?User $user): static;
}
