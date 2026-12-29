<?php

namespace App\Model;

use App\Enum\DurationUnit;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

class SessionOptions
{
    private bool $showGreeting = true;


    #[Assert\Length(max: 50)]
    private string $greetingLabel = 'SALUT';

    private DurationUnit $durationUnit = DurationUnit::MINUTE;

    public function isShowGreeting(): bool
    {
        return $this->showGreeting;
    }

    public function setShowGreeting(bool $showGreeting): static
    {
        $this->showGreeting = $showGreeting;

        return $this;
    }

    public function getGreetingLabel(): string
    {
        return $this->greetingLabel;
    }

    public function setGreetingLabel(string $greetingLabel): static
    {
        $this->greetingLabel = $greetingLabel;

        return $this;
    }

    public function getDurationUnit(): DurationUnit
    {
        return $this->durationUnit;
    }

    public function setDurationUnit(DurationUnit $durationUnit): static
    {
        $this->durationUnit = $durationUnit;

        return $this;
    }

    public function toArray(): array
    {
        return [
            'showGreeting' => $this->isShowGreeting(),
            'greetingLabel' => $this->getGreetingLabel(),
            'durationUnit' => $this->getDurationUnit()->value,
        ];
    }

    public static function fromArray(array $data): self
    {
        return (new self())
            ->setShowGreeting($data['showGreeting'] ?? true)
            ->setGreetingLabel($data['greetingLabel'] ?? 'SALUT')
            ->setDurationUnit(
                DurationUnit::from(
                    $data['durationUnit'] ?? DurationUnit::MINUTE->value
                )
            );
    }

    #[Assert\Callback]
    public function validate(ExecutionContextInterface $context): void
    {
        if (
            $this->isShowGreeting()
            && trim($this->getGreetingLabel()) === ''
        ) {
            $context
                ->buildViolation('Veuillez renseigner un intitulé.')
                ->atPath('greetingLabel')
                ->addViolation();
        }
    }
}
