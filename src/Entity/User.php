<?php

namespace App\Entity;

use App\Enum\ActiveState;
use App\Repository\UserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
#[ORM\UniqueConstraint(name: 'UNIQ_IDENTIFIER_EMAIL', fields: ['email'])]
#[UniqueEntity(fields: ['email'], message: 'There is already an account with this email')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    const ROLE_SUPER_ADMIN = 'ROLE_SUPER_ADMIN';
    const ROLE_ADMIN = 'ROLE_ADMIN';
    const ROLE_CREATOR = 'ROLE_CREATOR';
    const ROLE_COACH = 'ROLE_COACH';
    const ROLE_TRAINEE = 'ROLE_TRAINEE';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['user:list', 'user:detail'])]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank(groups:['user:create', 'user:registration'])]
    #[Groups(['user:list', 'user:detail', 'user:registration'])]
    private ?string $email = null;

    /**
     * @var list<string> The user roles
     */
    #[ORM\Column]
    #[Assert\NotBlank(groups:['user:create'])]
    #[Groups(['user:list', 'user:detail'])]
    private array $roles = [];

    /**
     * $role
     *
     * @var string|null
     */
    #[NotBlank(
        message:'Le droit doit-être choisie',
        groups:['user:create']
    )]
    private ?string $role = null;

    /**
     * @var string The hashed password
     */
    #[ORM\Column]
    private ?string $password = null;

    #[Assert\NotBlank(groups:['user:create', 'user:registration'])]
    #[Assert\Length(
        min: 8,
        minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.',
        groups: ['user:create', 'user:update', 'user:registration']
    )]
    private ?string $plainPassword = null;

    #[ORM\Column(length: 512)]
    #[Assert\NotBlank(groups:['user:create', 'user:registration'])]
    #[Groups(['user:list', 'user:detail', 'user:registration'])]
    private ?string $lastname = null;

    #[ORM\Column(length: 512)]
    #[Assert\NotBlank(groups:['user:create', 'user:registration'])]
    #[Groups(['user:list', 'user:detail', 'user:registration'])]
    private ?string $firstname = null;

    #[ORM\ManyToOne(inversedBy: 'users')]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['user:list', 'user:detail', 'user:registration'])]
    private ?Organization $organization = null;

    #[Assert\NotBlank(groups:['user:registration'])]
    #[Assert\Length(min: 10, groups:['user:registration'])]
    private ?string $plainOrganization = null;

    /**
     * @var Collection<int, Session>
     */
    #[ORM\OneToMany(targetEntity: Session::class, mappedBy: 'user')]
    private Collection $sessions;

    /**
     * @var Collection<int, Block>
     */
    #[ORM\OneToMany(targetEntity: Block::class, mappedBy: 'user')]
    private Collection $blocks;

    /**
     * @var Collection<int, Activity>
     */
    #[ORM\OneToMany(targetEntity: Activity::class, mappedBy: 'user')]
    private Collection $activities;

    /**
     * @var Collection<int, Exercise>
     */
    #[ORM\OneToMany(targetEntity: Exercise::class, mappedBy: 'user')]
    private Collection $exercises;

    #[ORM\Column]
    #[Groups(['user:list', 'user:detail'])]
    private ?bool $active = true;

    /**
     * @var Collection<int, SessionPlanning>
     */
    #[ORM\OneToMany(targetEntity: SessionPlanning::class, mappedBy: 'user')]
    private Collection $sessionPlannings;

    public function __construct()
    {
        $this->sessions = new ArrayCollection();
        $this->blocks = new ArrayCollection();
        $this->activities = new ArrayCollection();
        $this->exercises = new ArrayCollection();
        $this->sessionPlannings = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    /**
     * A visual identifier that represents this user.
     *
     * @see UserInterface
     */
    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    /**
     * @see UserInterface
     */
    public function getRoles(): array
    {
        $roles = $this->roles;
        // guarantee every user at least has ROLE_USER
       // $roles[] = 'ROLE_USER';

        return array_unique($roles);
    }
    public function getRole() : ?string
    {
        $roles = $this->roles;
        $this->role = ($roles[0]) ?? null;
        return $this->role;
    }

    public function setRole(?string $role = null): static
    {
        $this->role = $role;
        $this->roles = [$role];
        return $this;
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    /**
     * @see PasswordAuthenticatedUserInterface
     */
    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function getPlainPassword(): ?string
    {
        return $this->plainPassword;
    }

    public function setPlainPassword(?string $plainPassword): static
    {
        $this->plainPassword = $plainPassword === ''
            ? null
            : $plainPassword;

        return $this;
    }

    public function getPlainOrganization() : ? string
    {
        return $this->plainOrganization;
    }

    public function setPlainOrganization(string $plainOrganization): static
    {
        $this->plainOrganization = $plainOrganization;
        return $this;
    }

    /**
     * Ensure the session doesn't contain actual password hashes by CRC32C-hashing them, as supported since Symfony 7.3.
     */
    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0" . self::class . "\0password"] = hash('crc32c', $this->password);

        return $data;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
        // @deprecated, to be removed when upgrading to Symfony 8
    }

    public function getLastname(): ?string
    {
        return $this->lastname;
    }

    public function setLastname(string $lastname): static
    {
        $this->lastname = $lastname;

        return $this;
    }

    public function getFirstname(): ?string
    {
        return $this->firstname;
    }

    public function setFirstname(string $firstname): static
    {
        $this->firstname = $firstname;

        return $this;
    }

    public static function getAvailableRoles($isSuperAdmin = false) : array
    {
        $roles = [
            'Moniteur' => User::ROLE_COACH,
            'Entraineur' => User::ROLE_TRAINEE,
            'Créateur' => User::ROLE_CREATOR,
        ];
        if ($isSuperAdmin === true) {
            $roles['Administration'] = [
                'Super Admin' => User::ROLE_SUPER_ADMIN,
                'Admin organization' => User::ROLE_ADMIN
            ];
        }
        return $roles;
    }

    public function getOrganization(): ?Organization
    {
        return $this->organization;
    }

    public function setOrganization(?Organization $organization): static
    {
        $this->organization = $organization;

        return $this;
    }

    /**
     * @return Collection<int, Session>
     */
    public function getSessions(): Collection
    {
        return $this->sessions;
    }

    public function addSession(Session $session): static
    {
        if (!$this->sessions->contains($session)) {
            $this->sessions->add($session);
            $session->setUser($this);
        }

        return $this;
    }

    public function removeSession(Session $session): static
    {
        if ($this->sessions->removeElement($session)) {
            // set the owning side to null (unless already changed)
            if ($session->getUser() === $this) {
                $session->setUser(null);
            }
        }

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
            $block->setUser($this);
        }

        return $this;
    }

    public function removeBlock(Block $block): static
    {
        if ($this->blocks->removeElement($block)) {
            // set the owning side to null (unless already changed)
            if ($block->getUser() === $this) {
                $block->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Activity>
     */
    public function getActivities(): Collection
    {
        return $this->activities;
    }

    public function addActivity(Activity $activity): static
    {
        if (!$this->activities->contains($activity)) {
            $this->activities->add($activity);
            $activity->setUser($this);
        }

        return $this;
    }

    public function removeActivity(Activity $activity): static
    {
        if ($this->activities->removeElement($activity)) {
            // set the owning side to null (unless already changed)
            if ($activity->getUser() === $this) {
                $activity->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Exercise>
     */
    public function getExercises(): Collection
    {
        return $this->exercises;
    }

    public function addExercise(Exercise $exercise): static
    {
        if (!$this->exercises->contains($exercise)) {
            $this->exercises->add($exercise);
            $exercise->setUser($this);
        }

        return $this;
    }

    public function removeExercise(Exercise $exercise): static
    {
        if ($this->exercises->removeElement($exercise)) {
            // set the owning side to null (unless already changed)
            if ($exercise->getUser() === $this) {
                $exercise->setUser(null);
            }
        }

        return $this;
    }

    public function isActive(): ?bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    public function getState(): ?ActiveState
    {
        return ($this->isActive() === true) ? ActiveState::ACTIVE : ActiveState::DESACTIVER;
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
            $sessionPlanning->setUser($this);
        }

        return $this;
    }

    public function removeSessionPlanning(SessionPlanning $sessionPlanning): static
    {
        if ($this->sessionPlannings->removeElement($sessionPlanning)) {
            // set the owning side to null (unless already changed)
            if ($sessionPlanning->getUser() === $this) {
                $sessionPlanning->setUser(null);
            }
        }
        return $this;
    }

    public function getFullName() : string
    {
        $fullName = ucfirst($this->getLastname()).' '.ucfirst($this->getFirstname());
        if (in_array(self::ROLE_SUPER_ADMIN, $this->getRoles()) === true) {
            $fullName = 'Système';
        } elseif($this->organization !== null && in_array(self::ROLE_ADMIN, $this->getRoles()) === true) {
            $fullName = 'Aministrateur';
        }
        return $fullName;
    }

    #[Assert\Callback(groups: ['user:organization'])]
    public function validateOrganization(
        ExecutionContextInterface $context
    ): void {
        $isSuperAdmin = $this->getRole() === self::ROLE_SUPER_ADMIN;

        if (!$isSuperAdmin && $this->getOrganization() === null) {
            $context->buildViolation('Une organisation est obligatoire pour ce rôle.')
                ->atPath('organization')
                ->addViolation();
        }

        if ($isSuperAdmin && $this->getOrganization() !== null) {
            $context->buildViolation('Un super-administrateur ne doit pas être rattaché à une organisation.')
                ->atPath('organization')
                ->addViolation();
        }
    }

    public function getRoleLabel(): string
    {
        return match ($this->getRole()) {
            self::ROLE_SUPER_ADMIN => 'Super administrateur',
            self::ROLE_ADMIN => 'Administrateur',
            self::ROLE_CREATOR => 'Créateur',
            self::ROLE_COACH => 'Moniteur',
            self::ROLE_TRAINEE => 'Entraîneur',
            default => 'Non défini',
        };
    }
}
