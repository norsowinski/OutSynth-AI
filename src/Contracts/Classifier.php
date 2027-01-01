<?php

declare(strict_types=1);

namespace OutSynth\Contracts;

interface Classifier
{
    public function predict(array $features): float;
}
