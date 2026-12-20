<?php

namespace App\Entity;

use App\Enum\Visibility;
use App\Interface\OrganizationRessourceInterface;
use App\Repository\SessionPlanningRepository;
use DateTime;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints\NotBlank;

#[ORM\Entity(repositoryClass: SessionPlanningRepository::class)]
#[ORM\HasLifecycleCallbacks]
class SessionPlanning implements OrganizationRessourceInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['sessionPlanning:detail', 'sessionPlanning:list', 'session:detail', 'session:list'])]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'sessionPlannings')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[NotBlank(groups:['sessionPlanning:create', 'sessionPlanning:update'])]
    #[Groups(['sessionPlanning:detail', 'sessionPlanning:list', 'session:detail', 'session:list'])]
    private ?Session $session = null;

    #[ORM\ManyToOne(inversedBy: 'sessionPlannings')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['sessionPlanning:detail', 'sessionPlanning:list', 'session:detail', 'session:list'])]
    private ?User $user = null;

    #[ORM\Column(enumType: Visibility::class)]
    private ?Visibility $visibility = Visibility::PRIVATE;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[NotBlank(groups:['sessionPlanning:create', 'sessionPlanning:update'])]
    #[Groups(['sessionPlanning:detail', 'sessionPlanning:list', 'session:detail', 'session:list'])]
    private ?DateTimeImmutable $date = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['sessionPlanning:detail', 'sessionPlanning:list', 'session:detail', 'session:list'])]
    private ?string $comment = null;

    #[ORM\Column]
    #[Groups(['sessionPlanning:detail', 'sessionPlanning:list', 'session:detail', 'session:list'])]
    private ?\DateTime $dateCreate = null;

    #[ORM\Column]
    #[Groups(['sessionPlanning:detail', 'sessionPlanning:list', 'session:detail', 'session:list'])]
    private ?\DateTime $dateUpdate = null;

    #[ORM\PrePersist]
    #[ORM\PreUpdate]
    public function updateTimestamp(): void
    {
        $this->dateUpdate = new DateTime();
    }

    #[ORM\PrePersist]
    public function createTimestamp(): void
    {
        $this->dateCreate = new DateTime();
    }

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

    public function getVisibility(): Visibility
    {
        return $this->visibility;
    }

    public function setVisibility(Visibility $visibility): static
    {
        $this->visibility = $visibility;

        return $this;
    }

    public function getDate(): ?DateTimeImmutable
    {
        return $this->date;
    }

    public function setDate(DateTimeImmutable $date): static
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

    public function getDateCreate(): ?\DateTime
    {
        return $this->dateCreate;
    }

    public function setDateCreate(\DateTime $dateCreate): static
    {
        $this->dateCreate = $dateCreate;

        return $this;
    }

    public function getDateUpdate(): ?\DateTime
    {
        return $this->dateUpdate;
    }

    public function setDateUpdate(\DateTime $dateUpdate): static
    {
        $this->dateUpdate = $dateUpdate;

        return $this;
    }

    public function getOrganization(): ?Organization
    {
        return $this->getUser()->getOrganization();
    }
}
