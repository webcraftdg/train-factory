<?php

namespace App\Entity;

use App\Enum\Visibility;
use App\Interface\OrganizationRessourceInterface;
use App\Model\SessionOptions;
use App\Repository\SessionRepository;
use DateTime;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Valid;

#[ORM\Entity(repositoryClass: SessionRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(
    fields: ['name'],
    message: 'Une séance avec ce nom existe déjà.'
)]
class Session implements OrganizationRessourceInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['session:detail', 'session:list', 'sessionPlanning:detail'])]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[NotBlank(groups:['session:create', 'session:update'])]
    #[Groups(['session:detail', 'session:list', 'sessionPlanning:detail'])]
    private ?string $name = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Groups(['session:detail', 'session:list'])]
    private ?string $description = null;

    #[ORM\Column(length: 255)]
    #[NotBlank(groups:['session:create', 'session:update'])]
    #[Groups(['session:detail', 'session:list'])]
    private ?string $target = null;

    /**
     * @var Collection<int, Block>
     */
    #[ORM\ManyToMany(targetEntity: Block::class, inversedBy: 'sessions')]
    #[Groups(['session:detail'])]
    private Collection $blocks;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTime $dateArchived = null;

    #[ORM\Column]
    private ?\DateTime $dateCreate = null;

    #[ORM\Column]
    private ?\DateTime $dateUpdate = null;

    #[ORM\Column]
    private ?array $blockOrder = [];

    #[ORM\Column(enumType: Visibility::class)]
    #[Groups(['session:detail', 'session:list'])]
    private ?Visibility $visibility = Visibility::PRIVATE;

    #[ORM\ManyToOne(inversedBy: 'sessions')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $user = null;

    /**
     * @var Collection<int, SessionPlanning>
     */
    #[ORM\OneToMany(targetEntity: SessionPlanning::class, mappedBy: 'session')]
    private Collection $sessionPlannings;

    #[ORM\Column(type:Types::JSON)]
    private array $options = [];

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

    #[Groups(['session:detail', 'session:list'])]
    #[SerializedName('duration')]
    public function getTotalDurationInSeconds(): int
    {
        $unit = $this->getOptions()->getDurationUnit();
        return $this->getBlocks()->reduce(
            fn(int $total, Block $block) =>
                $total + (int) $block->getTotalDurationInSeconds($unit),
            0
        );
    }

    public function __construct()
    {
        $this->blocks = new ArrayCollection();
        $this->sessionPlannings = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getTarget(): ?string
    {
        return $this->target;
    }

    public function setTarget(string $target): static
    {
        $this->target = $target;

        return $this;
    }

    /**
     * @return Collection<int, Block>
     */
    public function getBlocks(): Collection
    {
        return $this->blocks;
    }

    #[Groups(['session:detail'])]
    #[SerializedName('blocks')]
    public function getSerializedBlocks(): array
    {
        return $this->blocks->getValues();
    }

    public function getOrderedBlocks(): array
    {
        $blocks = $this->blocks->toArray();
        $order = array_flip($this->blockOrder ?? []);

        usort($blocks, static function (Block $a, Block $b) use ($order): int {
            return ($order[$a->getId()] ?? PHP_INT_MAX) <=> ($order[$b->getId()] ?? PHP_INT_MAX);
        });

        return $blocks;
    }

    public function addBlock(Block $block): static
    {
        if (!$this->blocks->contains($block)) {
            $this->blocks->add($block);
        }

        return $this;
    }

    public function removeBlock(Block $block): static
    {
        $this->blocks->removeElement($block);

        return $this;
    }
    public function removeAllBlocks(): void
    {
        foreach ($this->getBlocks()->toArray() as $block) {
            $this->removeBlock($block);
        }
    }

    public function getDateArchived(): ?\DateTime
    {
        return $this->dateArchived;
    }

    public function setDateArchived(?\DateTime $dateArchived): static
    {
        $this->dateArchived = $dateArchived;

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

    public function getBlockOrder(): ?array
    {
        return $this->blockOrder;
    }

    public function setBlockOrder(array $blockOrder): static
    {
        $this->blockOrder = $blockOrder;

        return $this;
    }

    public function toArray() : array
    {
        return [
            'id' => $this->getId(),
            'name' => $this->getName(),
            'description' => $this->getDescription(),
            'target' => $this->getTarget(),
            'visibility' => $this->getVisibility()->value,
            'options' => $this->getOptions()->toArray(),
            'blocks' => []
        ];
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

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }
    public function getOrganization(): ?Organization
    {
        return $this->getUser()->getOrganization();
    }

    /**
     * @return Collection<int, SessionPlanning>
     */
    public function getSessionPlannings(): Collection
    {
        return $this->sessionPlannings;
    }

    public function addSessionPlanning(SessionPlanning $sessionPlanning): static
    {
        if (!$this->sessionPlannings->contains($sessionPlanning)) {
            $this->sessionPlannings->add($sessionPlanning);
            $sessionPlanning->setSession($this);
        }

        return $this;
    }

    public function removeSessionPlanning(SessionPlanning $sessionPlanning): static
    {
        if ($this->sessionPlannings->removeElement($sessionPlanning)) {
            // set the owning side to null (unless already changed)
            if ($sessionPlanning->getSession() === $this) {
                $sessionPlanning->setSession(null);
            }
        }

        return $this;
    }

    public function __toString()
    {
        $name = $this->name ?? '';
        $description = trim($this->description ?? '');

        if ($description === '') {
            return $name;
        }

        return sprintf(
            '%s — %s',
            $name,
            mb_strimwidth($description, 0, 50, '...')
        );
    }

    #[Valid]
    public function getOptions(): SessionOptions
    {
        return SessionOptions::fromArray($this->options);
    }

    public function setOptions(SessionOptions $options): static
    {
        $this->options = $options->toArray();

        return $this;
    }

    #[Groups(['session:detail'])]
    #[SerializedName('options')]
    public function getSerializedOptions(): array
    {
        return $this->getOptions()->toArray();
    }
}
