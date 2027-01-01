<?php

declare(strict_types=1);

namespace OutSynth\Contracts;

final readonly class Signal
{
    public function __construct(public float $value, public string $explanation, public float $quality = 1, public array $evidence = [], public string $status = 'success')
    {
        if (!is_finite($value) || $value < 0 || !($quality >= 0 && $quality <= 1) || !in_array($status, ['success', 'unavailable', 'unsupported', 'disabled', 'failed', 'pending', 'inconclusive'], true)) {
            throw new \InvalidArgumentException('Invalid signal');
        }
    }

    public static function missing(string $status = 'unavailable'): self
    {
        return new self(0, $status, 0, [], $status);
    }
}
