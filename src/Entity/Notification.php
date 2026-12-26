<?php

namespace App\Entity;

use App\Enum\NotificationActionStatus;
use App\Enum\NotificationStatus;
use App\Enum\NotificationType;
use App\Model\Notification\AccountDeletionRequestPayload;
use App\Repository\NotificationRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Nelmio\ApiDocBundle\Attribute\Model;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;
use OpenApi\Attributes as OA;

#[ORM\Entity(repositoryClass: NotificationRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(
    name: 'idx_notification_status_date_create',
    columns: ['status', 'date_create']
)]
class Notification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups([
        'notification:detail',
    ])]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Groups([
        'notification:detail',
    ])]
    private ?string $email = null;

    #[ORM\Column(enumType: NotificationType::class)]
    #[Assert\NotNull]
    #[Groups([
        'notification:detail',
    ])]
    private ?NotificationType $type = null;

    #[ORM\Column(enumType: NotificationStatus::class)]
    #[Groups([
        'notification:detail',
    ])]
    private ?NotificationStatus $status = NotificationStatus::PENDING;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $payload = null;

    #[ORM\Column]
    private ?int $attempts = 0;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $lastError = null;

    #[ORM\Column]
    private ?DateTimeImmutable $dateCreate = null;

    #[ORM\Column]
    private ?DateTimeImmutable $dateUpdate = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $dateSent = null;

    #[ORM\Column(enumType: NotificationActionStatus::class)]
    #[Groups([
        'notification:detail',
    ])]
    private ?NotificationActionStatus $actionStatus = null;


    #[Groups([
        'notification:detail',
    ])]
    #[SerializedName('payload')]
    #[OA\Property(
        property: 'payload',
        ref: new Model(
            type: AccountDeletionRequestPayload::class,
            groups: ['notification:detail']
        ),
        nullable: true
    )]
    public function getSerializedPayload(): ?object
    {
        $payload = null;

        if ($this->payload !== null) {
            $payload = match ($this->type) {
                NotificationType::ACCOUNT_DELETION_REQUEST =>
                    AccountDeletionRequestPayload::fromArray($this->payload),
                default => (object) $this->payload,
            };
        }

        return $payload;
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

    public function getType(): ?NotificationType
    {
        return $this->type;
    }

    public function setType(NotificationType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getStatus(): ?NotificationStatus
    {
        return $this->status;
    }

    public function setStatus(NotificationStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getPayload(): ?array
    {
        return $this->payload;
    }

    public function setPayload(?array $payload): static
    {
        $this->payload = $payload;

        return $this;
    }

    public function getAttempts(): ?int
    {
        return $this->attempts;
    }

    public function setAttempts(int $attempts): static
    {
        $this->attempts = $attempts;

        return $this;
    }

    public function incrementAttempts(): static
    {
        ++$this->attempts;
        return $this;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function setLastError(?string $lastError): static
    {
        $this->lastError = $lastError;

        return $this;
    }

    public function getDateCreate(): ?DateTimeImmutable
    {
        return $this->dateCreate;
    }

    public function setDateCreate(DateTimeImmutable $dateCreate): static
    {
        $this->dateCreate = $dateCreate;

        return $this;
    }

    public function getDateUpdate(): ?DateTimeImmutable
    {
        return $this->dateUpdate;
    }

    public function setDateUpdate(DateTimeImmutable $dateUpdate): static
    {
        $this->dateUpdate = $dateUpdate;

        return $this;
    }
    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $this->dateCreate = new DateTimeImmutable();
        $this->dateUpdate = $this->dateCreate;
    }

    #[ORM\PrePersist]
    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->dateUpdate = new DateTimeImmutable();
    }

    public function getDateSent(): ?DateTimeImmutable
    {
        return $this->dateSent;
    }

    public function setDateSent(?DateTimeImmutable $dateSent): static
    {
        $this->dateSent = $dateSent;

        return $this;
    }

    public function getActionStatus(): ?NotificationActionStatus
    {
        return $this->actionStatus;
    }

    public function setActionStatus(NotificationActionStatus $actionStatus): static
    {
        $this->actionStatus = $actionStatus;

        return $this;
    }
}
