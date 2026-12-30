<?php

namespace App\Entity;

use App\Enum\DurationUnit;
use App\Enum\Visibility;
use App\Interface\OrganizationRessourceInterface;
use App\Repository\ActivityRepository;
use DateTime;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SortDirection;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Component\Validator\Constraints\NotBlank;

#[ORM\Entity(repositoryClass: ActivityRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Activity implements OrganizationRessourceInterface
{
    const ACTIVITY_HYDRATATION_DURATION = 120;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['activity:detail', 'activity:list', 'block:detail','session:detail', 'session:list', 'block:list'])]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[NotBlank(groups:['activity:create', 'activity:update'])]
    #[Groups(['activity:detail', 'activity:list', 'block:detail','session:detail', 'session:list', 'block:list'])]
    private ?string $name = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['activity:detail', 'activity:list', 'block:detail','session:detail', 'session:list', 'block:list'])]
    private ?string $description = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['activity:detail', 'activity:list', 'block:detail','session:detail', 'session:list', 'block:list'])]
    private ?string $objective = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['activity:detail', 'activity:list', 'block:detail','session:detail', 'session:list', 'block:list'])]
    private ?string $instruction = null;

    #[ORM\Column(length: 20)]
    #[NotBlank(groups:['activity:create', 'activity:update'])]
    #[Regex(
        pattern: '/^(?:\d+|\d+\[\d+\+\d+\])$/',
        message: 'La durée doit être un nombre ou respecter le format ex : 2[2+1], 8[40+20], 3.',
        groups:['activity:create', 'activity:update']
    )]
    #[Groups(['activity:detail', 'activity:list', 'block:detail','session:detail', 'session:list', 'block:list'])]
    private ?string $duration = '';

    /**
     * @var Collection<int, ActivityExercise>
     */
    #[ORM\OneToMany(
        targetEntity: ActivityExercise::class,
        mappedBy: 'activity',
        cascade: ['persist', 'remove'],
        orphanRemoval: true
    )]
    #[ORM\OrderBy(['position' => SortDirection::Ascending])]
    private Collection $activityExercises;

    #[ORM\Column(nullable: true)]
    private ?\DateTime $dateArchived = null;

    #[ORM\Column]
    private ?\DateTime $dateCreate = null;

    #[ORM\Column]
    private ?\DateTime $dateUpdate = null;

    /**
     * @var Collection<int, Block>
     */
    #[ORM\ManyToMany(targetEntity: Block::class, mappedBy: 'activities')]
    private Collection $blocks;

    #[ORM\Column(options:['default' => false])]
    #[Groups(['activity:detail', 'activity:list', 'session:detail', 'block:list'])]
    private ?bool $hydration = false;

    #[ORM\Column(nullable: true)]
    private ?array $exerciseOrder = null;

    #[ORM\Column(options: ['default' => false])]
    #[Groups(['activity:detail', 'activity:list', 'session:detail', 'block:list'])]
    private ?bool $separatorAfter = false;

    #[ORM\Column(enumType: Visibility::class)]
    #[Groups(['activity:detail', 'activity:list', 'session:detail', 'block:list'])]
    private ?Visibility $visibility = Visibility::PRIVATE;

    #[ORM\ManyToOne(inversedBy: 'activities')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $user = null;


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

    public function getDurationInSeconds(DurationUnit $unit): int
    {
        $duration = $this->getDuration();
        $value = 0;
        if (ctype_digit($duration)) {
            $value =  (int) $duration;
        }elseif (preg_match('/^(\d+)\[(\d+)\+(\d+)\]$/', $duration, $matches)) {
            $value =  (int) $matches[1] * ((int) $matches[2] + (int) $matches[3]);
        }
        $value = $unit->toSeconds($value);
        if ($this->isHydration() === true) {
            $value += self::ACTIVITY_HYDRATATION_DURATION;
        }
        return $value;
    }

    public function __construct()
    {
        $this->activityExercises = new ArrayCollection();
        $this->blocks = new ArrayCollection();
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

    public function getInstruction(): ?string
    {
        return $this->instruction;
    }

    public function setInstruction(?string $instruction): static
    {
        $this->instruction = $instruction;

        return $this;
    }

    public function getObjective(): ?string
    {
        return $this->objective;
    }

    public function setObjective(?string $objective): static
    {
        $this->objective = $objective;

        return $this;
    }

    public function getDuration(): ?string
    {
        return $this->duration;
    }

    public function setDuration(?string $duration): static
    {
        $this->duration = $duration;

        return $this;
    }

   /**
     * @return Collection<int, ActivityExercise>
     */
    public function getActivityExercises(): Collection
    {
        return $this->activityExercises;
    }

    /**
     * @return Collection<int, Exercise>
     */
    public function getExercises(): Collection
    {
        return new ArrayCollection($this->getOrderedExercises());
    }

    #[Groups([
        'activity:detail',
        'activity:list',
        'block:detail',
        'block:list',
        'session:detail',
        'session:list'
    ])]
    #[SerializedName('exercises')]
    public function getSerializedExercises(): array
    {
        return $this->getOrderedExercises();
    }

    public function getOrderedExercises(): array
    {
        $relations = $this->activityExercises->getValues();

        usort(
            $relations,
            static fn (ActivityExercise $a, ActivityExercise $b): int =>
                $a->getPosition() <=> $b->getPosition()
        );

        return array_map(
            static fn (ActivityExercise $relation): Exercise =>
                $relation->getExercise(),
            $relations
        );
    }

    public function addExercise(
        Exercise $exercise,
        int $position
    ): static
    {
        $relation = $this->activityExercises->findFirst(
            static fn ($key, ActivityExercise $relation): bool =>
                $relation->getExercise() === $exercise
        );

        if ($relation === null) {
            $relation = new ActivityExercise();
            $relation->setActivity($this);
            $relation->setExercise($exercise);

            $this->activityExercises->add($relation);
            $exercise->getActivityExercises()->add($relation);
        }

        $relation->setPosition($position);

        return $this;
    }

    public function removeExercise(Exercise $exercise): static
    {
        foreach ($this->activityExercises as $relation) {
            if ($relation->getExercise() === $exercise) {
                $this->activityExercises->removeElement($relation);
                $exercise->getActivityExercises()->removeElement($relation);

                break;
            }
        }
        return $this;
    }

    public function removeAllExercises(): void
    {
        foreach ($this->getExercises()->toArray() as $exercise) {
            $this->removeExercise($exercise);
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

    /**
     * @return Collection<int, Block>
     */
    public function getBlocks(): Collection
    {
        return $this->blocks;
    }

    public function addBlock(Block $block): static
    {
        if (!$this->blocks->contains($block)) {
            $this->blocks->add($block);
            $block->addActivity($this);
        }

        return $this;
    }

    public function removeBlock(Block $block): static
    {
        if ($this->blocks->removeElement($block)) {
            $block->removeActivity($this);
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

    public function isHydration(): ?bool
    {
        return $this->hydration;
    }

    public function setHydration(bool $hydration): static
    {
        $this->hydration = $hydration;

        return $this;
    }

    public function getOrganization(): ?Organization
    {
        return $this->getUser()->getOrganization();
    }

    public function canBeArchived()
    {
        return $this->blocks->isEmpty() && $this->dateArchived === null;
    }

    public function getExerciseOrder(): ?array
    {
        return $this->exerciseOrder;
    }

    public function setExerciseOrder(?array $exerciseOrder): static
    {
        $this->exerciseOrder = $exerciseOrder;

        return $this;
    }

    public function toArray() : array
    {
        return [
            'id' => $this->getId(),
            'name' => $this->getName(),
            'description' => $this->getDescription(),
            'objective' => $this->getObjective(),
            'instruction' => $this->getInstruction(),
            'duration' => $this->getDuration(),
            'hydration' => $this->isHydration(),
            'visibility' => $this->getVisibility()->value,
            'separatorAfter' => $this->isSeparatorAfter(),
            'exercises' => []
        ];
    }

    public function isSeparatorAfter(): ?bool
    {
        return $this->separatorAfter;
    }

    public function setSeparatorAfter(bool $separatorAfter): static
    {
        $this->separatorAfter = $separatorAfter;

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

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }
}
