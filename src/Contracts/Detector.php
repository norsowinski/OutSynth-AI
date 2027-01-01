<?php

declare(strict_types=1);

namespace OutSynth\Contracts;

interface Detector
{
    public function detect(array $context): Signal;
}
