<?php

declare(strict_types=1);

namespace OutSynth\MachineLearning;

use OutSynth\Contracts\Classifier;

final readonly class Model implements Classifier
{
    public function __construct(public string $id, public NeuralNetwork $network, public array $preprocessing, public array $metadata)
    {
    }

    public function predict(array $features): float
    {
        return $this->network->predict(Features::transform($features, $this->preprocessing));
    }

    public function schema(): int
    {
        return count($this->preprocessing['mean']) === count(Features::SESSION_NAMES) ? 2 : 1;
    }

    public function serialize(): string
    {
        return json_encode(['version' => 1, 'schema' => $this->schema(), 'names' => Features::names($this->schema()), 'id' => $this->id, 'hidden' => $this->network->hidden, 'activation' => $this->network->activation, 'weights' => $this->network->layers, 'preprocessing' => $this->preprocessing, 'metadata' => $this->metadata], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    }

    public static function restore(string $json): self
    {
        if (strlen($json) > 4194304) {
            throw new \InvalidArgumentException('Model too large');
        }
        $m = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($m) || array_diff_key($m, array_flip(['version', 'schema', 'names', 'id', 'hidden', 'activation', 'weights', 'preprocessing', 'metadata'])) || ($m['version'] ?? 0) !== 1 || !in_array($m['schema'] ?? 0, [1, 2], true) || ($m['names'] ?? null) !== Features::names($m['schema']) || !is_string($m['id'] ?? null) || !preg_match('/^[a-f0-9]{32}$/D', $m['id']) || !is_array($m['metadata'] ?? null) || !is_array($m['weights'] ?? null)) {
            throw new \InvalidArgumentException('Incompatible model');
        }
        $p = $m['preprocessing'] ?? null;
        if (!is_array($p) || !is_array($p['mean'] ?? null) || !is_array($p['scale'] ?? null) || !is_array($m['hidden'] ?? null) || !is_string($m['activation'] ?? null)) {
            throw new \InvalidArgumentException('Incomplete model');
        }
        $n = count($m['names']);
        Math::vector($p['mean'], $n);
        Math::vector($p['scale'], $n);
        if (min($p['scale']) < 1e-6 || max($p['scale']) > 1000 || min($p['mean']) < 0 || max($p['mean']) > 1000) {
            throw new \InvalidArgumentException('Invalid preprocessing');
        }
        if (!array_is_list($m['weights']) || array_diff_key($p, ['mean' => 1, 'scale' => 1])) {
            throw new \InvalidArgumentException('Invalid model structure');
        }
        foreach ($m['weights'] as $layer) {
            if (!is_array($layer) || count($layer) > 128) {
                throw new \InvalidArgumentException('Invalid model layer');
            }
            foreach ($layer as $row) {
                if (!is_array($row) || count($row) > 129) {
                    throw new \InvalidArgumentException('Invalid model row');
                }
            }
        }
        $network = new NeuralNetwork(2 * $n, $m['hidden'], $m['activation'], weights:$m['weights']);

        return new self($m['id'], $network, $p, $m['metadata']);
    }

    public function evaluate(array $samples): array
    {
        if (!$samples) {
            throw new \InvalidArgumentException('Evaluation requires samples');
        }
        $pairs = [];
        $start = hrtime(true);
        foreach ($samples as $s) {
            $pairs[] = [$this->predict($s['x']), $s['y']];
        }

        return Evaluation::evaluate($pairs) + ['mean_us' => (hrtime(true) - $start) / 1000 / count($samples)];
    }
}
