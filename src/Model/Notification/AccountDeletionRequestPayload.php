<?php

namespace App\Model\Notification;


use Symfony\Component\Serializer\Attribute\Groups;
use DateTimeImmutable;
use DateTimeInterface;

class AccountDeletionRequestPayload
{
    #[Groups(['notification:detail'])]
    private int $userId;
    #[Groups(['notification:detail'])]
    private string $firstname;
    #[Groups(['notification:detail'])]
    private string $lastname;
    #[Groups(['notification:detail'])]
    private string $email;
    #[Groups(['notification:detail'])]
    private ?int $organizationId = null;
    #[Groups(['notification:detail'])]
    private ?string $organizationName = null;
    #[Groups(['notification:detail'])]
    private bool $deleteOrganization = false;
    #[Groups(['notification:detail'])]
    private bool $deleteOrganizationUsers = false;
    #[Groups(['notification:detail'])]
    private DateTimeImmutable $dateRequest;

    private ?DateTimeImmutable $dateRecipientSent = null;
    private ?DateTimeImmutable $dateAcknowledgementSent = null;

    #[Groups(['notification:detail'])]
    private DateTimeImmutable $dateEligible;
    private ?string $cancellationTokenHash = null;

    public function getUserId(): int
    {
        return $this->userId;
    }

    public function setUserId(int $userId): static
    {
        $this->userId = $userId;

        return $this;
    }

    public function getFirstname(): string
    {
        return $this->firstname;
    }

    public function setFirstname(string $firstname): static
    {
        $this->firstname = $firstname;

        return $this;
    }

    public function getLastname(): string
    {
        return $this->lastname;
    }

    public function setLastname(string $lastname): static
    {
        $this->lastname = $lastname;

        return $this;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getOrganizationId(): ?int
    {
        return $this->organizationId;
    }

    public function setOrganizationId(?int $organizationId): static
    {
        $this->organizationId = $organizationId;

        return $this;
    }

    public function getOrganizationName(): ?string
    {
        return $this->organizationName;
    }

    public function setOrganizationName(?string $organizationName): static
    {
        $this->organizationName = $organizationName;

        return $this;
    }

    public function isDeleteOrganization(): bool
    {
        return $this->deleteOrganization;
    }

    public function setDeleteOrganization(bool $deleteOrganization): static
    {
        $this->deleteOrganization = $deleteOrganization;

        return $this;
    }

    public function isDeleteOrganizationUsers(): bool
    {
        return $this->deleteOrganizationUsers;
    }

    public function setDeleteOrganizationUsers(
        bool $deleteOrganizationUsers
    ): static {
        $this->deleteOrganizationUsers = $deleteOrganizationUsers;

        return $this;
    }

    public function getDateRequest(): DateTimeImmutable
    {
        return $this->dateRequest;
    }

    public function setDateRequest(DateTimeImmutable $dateRequest): static
    {
        $this->dateRequest = $dateRequest;

        return $this;
    }

    public function getDateEligible(): DateTimeImmutable
    {
        return $this->dateEligible;
    }

    public function setDateEligible(DateTimeImmutable $dateEligible): static
    {
        $this->dateEligible = $dateEligible;

        return $this;
    }

    public function getDateRecipientSent(): ?DateTimeImmutable
    {
        return $this->dateRecipientSent;
    }

    public function setDateRecipientSent(
        ?DateTimeImmutable $dateRecipientSent
    ): static {
        $this->dateRecipientSent = $dateRecipientSent;

        return $this;
    }

    public function getDateAcknowledgementSent(): ?DateTimeImmutable
    {
        return $this->dateAcknowledgementSent;
    }

    public function setDateAcknowledgementSent(
        ?DateTimeImmutable $dateAcknowledgementSent
    ): static {
        $this->dateAcknowledgementSent = $dateAcknowledgementSent;

        return $this;
    }

    public function getCancellationTokenHash(): ?string
    {
        return $this->cancellationTokenHash;
    }

    public function setCancellationTokenHash(
        ?string $cancellationTokenHash
    ): static {
        $this->cancellationTokenHash = $cancellationTokenHash;

        return $this;
    }

    public function toArray(): array
    {
        return [
            'userId' => $this->getUserId(),
            'firstname' => $this->getFirstname(),
            'lastname' => $this->getLastname(),
            'email' => $this->getEmail(),
            'organizationId' => $this->getOrganizationId(),
            'organizationName' => $this->getOrganizationName(),
            'deleteOrganization' => $this->isDeleteOrganization(),
            'deleteOrganizationUsers' => $this->isDeleteOrganizationUsers(),
            'dateRequest' => $this->getDateRequest()->format(DateTimeInterface::ATOM),
            'dateEligible' => $this->getDateEligible()->format(DateTimeInterface::ATOM),
            'dateRecipientSent' => $this->getDateRecipientSent()?->format(DateTimeInterface::ATOM),
            'dateAcknowledgementSent' => $this->getDateAcknowledgementSent()?->format(DateTimeInterface::ATOM),
            'cancellationTokenHash' => $this->getCancellationTokenHash(),
        ];
    }

    public static function fromArray(array $data): self
    {
        return (new self())
            ->setUserId($data['userId'])
            ->setFirstname($data['firstname'])
            ->setLastname($data['lastname'])
            ->setEmail($data['email'])
            ->setOrganizationId($data['organizationId'] ?? null)
            ->setOrganizationName($data['organizationName'] ?? null)
            ->setDeleteOrganization($data['deleteOrganization'])
            ->setDeleteOrganizationUsers($data['deleteOrganizationUsers'])
            ->setDateRequest(new DateTimeImmutable($data['dateRequest']))
            ->setDateEligible(new DateTimeImmutable($data['dateEligible']))
            ->setDateRecipientSent(isset($data['dateRecipientSent'])? new DateTimeImmutable($data['dateRecipientSent']): null
            )->setDateAcknowledgementSent(isset($data['dateAcknowledgementSent']) ? new DateTimeImmutable($data['dateAcknowledgementSent']) : null
            )->setCancellationTokenHash($data['cancellationTokenHash'] ?? null);
    }
}
