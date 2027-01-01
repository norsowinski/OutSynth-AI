<?php

declare(strict_types=1);

namespace OutSynth;

final readonly class Assessment
{
    public function __construct(public array $result, public string $session, public ?array $challenge = null)
    {
    }

    public function requiresBlocking(): bool
    {
        return in_array($this->result['decision'], ['block', 'challenge', 'rate_limit'], true);
    }

    public function pending(): bool
    {
        return $this->result['pending'];
    }
}
