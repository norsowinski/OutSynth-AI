<?php

declare(strict_types=1);

namespace OutSynth\Contracts;

interface PolicyHandler
{
    public function decide(array $result): string;
}
