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
    private DateTimeImmutable $dateRequest;

    private ?DateTimeImmutable $dateRecipientSent = null;
    private ?DateTimeImmutable $dateAcknowledgementSent = null;
    private ?DateTimeImmutable $dateCancelled = null;
    private ?int $cancelledBy = null;
    private ?string $cancellationSource = null;

    public function getDateCancelled(): ?DateTimeImmutable
    {
        return $this->dateCancelled;
    }

    public function setDateCancelled(?DateTimeImmutable $dateCancelled): static
    {
        $this->dateCancelled = $dateCancelled;

        return $this;
    }

    public function getCancelledBy(): ?int
    {
        return $this->cancelledBy;
    }

    public function setCancelledBy(?int $cancelledBy): static
    {
        $this->cancelledBy = $cancelledBy;

        return $this;
    }

    public function getCancellationSource(): ?string
    {
        return $this->cancellationSource;
    }

    public function setCancellationSource(?string $cancellationSource): static
    {
        $this->cancellationSource = $cancellationSource;

        return $this;
    }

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
            'dateRequest' => $this->getDateRequest()->format(DateTimeInterface::ATOM),
            'dateEligible' => $this->getDateEligible()->format(DateTimeInterface::ATOM),
            'dateRecipientSent' => $this->getDateRecipientSent()?->format(DateTimeInterface::ATOM),
            'dateAcknowledgementSent' => $this->getDateAcknowledgementSent()?->format(DateTimeInterface::ATOM),
            'dateCancelled' => $this->getDateCancelled()?->format(DateTimeInterface::ATOM),
            'cancelledBy' => $this->getCancelledBy(),
            'cancellationSource' => $this->getCancellationSource(),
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
            ->setDateRequest(new DateTimeImmutable($data['dateRequest']))
            ->setDateEligible(new DateTimeImmutable($data['dateEligible']))
            ->setDateRecipientSent(isset($data['dateRecipientSent'])? new DateTimeImmutable($data['dateRecipientSent']): null
            )->setDateAcknowledgementSent(isset($data['dateAcknowledgementSent']) ? new DateTimeImmutable($data['dateAcknowledgementSent']) : null
            )->setCancellationTokenHash($data['cancellationTokenHash'] ?? null)
            ->setCancellationTokenHash($data['cancellationTokenHash'] ?? null)
            ->setDateCancelled(
                isset($data['dateCancelled'])
                    ? new DateTimeImmutable($data['dateCancelled'])
                    : null
            )
            ->setCancelledBy($data['cancelledBy'] ?? null)
            ->setCancellationSource($data['cancellationSource'] ?? null);
    }
}
