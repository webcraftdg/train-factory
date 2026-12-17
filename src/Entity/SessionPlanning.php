<?php

namespace App\Entity;

use App\Enum\Visibility;
use App\Repository\SessionPlanningRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints\NotBlank;

#[ORM\Entity(repositoryClass: SessionPlanningRepository::class)]
class SessionPlanning
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['sessionPlanning:detail', 'sessionPlanning:list', 'session:detail', 'session:list'])]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'sessionPlannings')]
    #[ORM\JoinColumn(nullable: false)]
    #[NotBlank(groups:['sessionPlanning:create', 'sessionPlanning:update'])]
    private ?Session $session = null;

    #[ORM\ManyToOne(inversedBy: 'sessionPlannings')]
    #[ORM\JoinColumn(nullable: false)]
    #[NotBlank(groups:['sessionPlanning:create', 'sessionPlanning:update'])]
    private ?User $user = null;

    #[ORM\Column(enumType: Visibility::class)]
    private ?Visibility $visibility = Visibility::PRIVATE;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[NotBlank(groups:['sessionPlanning:create', 'sessionPlanning:update'])]
    private ?\DateTime $date = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $comment = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSession(): ?Session
    {
        return $this->session;
    }

    public function setSession(?Session $session): static
    {
        $this->session = $session;

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getVisibility(): ?Visibility
    {
        return $this->visibility;
    }

    public function setVisibility(Visibility $visibility): static
    {
        $this->visibility = $visibility;

        return $this;
    }

    public function getDate(): ?\DateTime
    {
        return $this->date;
    }

    public function setDate(\DateTime $date): static
    {
        $this->date = $date;

        return $this;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function setComment(?string $comment): static
    {
        $this->comment = $comment;

        return $this;
    }
}
