<?php

declare(strict_types=1);

namespace OutSynth\MachineLearning;

final class LogisticRegression extends NeuralNetwork
{
    public function __construct(int $inputs, int $seed = 42, ?array $weights = null)
    {
        parent::__construct($inputs, [], 'sigmoid', $seed, $weights);
    }
}
