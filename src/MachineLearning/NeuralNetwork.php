<?php

declare(strict_types=1);

namespace OutSynth\MachineLearning;

use Random\Randomizer;
use Random\Engine\Mt19937;
use InvalidArgumentException;

class NeuralNetwork
{
    public array $layers = [];

    public function __construct(public readonly int $inputs, public readonly array $hidden = [64, 32, 16], public readonly string $activation = 'relu', int $seed = 42, ?array $weights = null)
    {
        if ($inputs < 1 || $inputs > 256 || !array_is_list($hidden) || count($hidden) > 5 || !in_array($activation, ['relu', 'leaky_relu', 'sigmoid', 'tanh'], true)) {
            throw new InvalidArgumentException('Invalid architecture');
        }
        foreach ($hidden as $n) {
            if (!is_int($n) || $n < 1 || $n > 128) {
                throw new InvalidArgumentException('Invalid layer');
            }
        }
        $random = new Randomizer(new Mt19937($seed));
        $previous = $inputs;
        foreach ([...$hidden, 1] as $i => $size) {
            $limit = sqrt(6 / (isset($hidden[$i]) && in_array($activation, ['relu', 'leaky_relu'], true) ? $previous : $size + $previous));
            if ($weights !== null) {
                if (!is_array($weights[$i] ?? null) || !array_is_list($weights[$i]) || count($weights[$i]) !== $size) {
                    throw new InvalidArgumentException('Invalid layer shape');
                }
                foreach ($weights[$i] as $row) {
                    Math::vector($row, $previous + 1);
                }
                $this->layers[] = $weights[$i];
            } else {
                $layer = [];
                for ($j = 0; $j < $size; $j++) {
                    $row = [];
                    for ($k = 0; $k < $previous; $k++) {
                        $row[] = $random->getFloat(-$limit, $limit);
                    }
                    $row[] = 0;
                    $layer[] = $row;
                }
                $this->layers[] = $layer;
            }
            $previous = $size;
        }
        if ($weights !== null && count($weights) !== count($this->layers)) {
            throw new InvalidArgumentException('Unrecognized layer');
        }
    }

    private function forward(array $x): array
    {
        $a = [Math::vector($x, $this->inputs)];
        $z = [];
        foreach ($this->layers as $i => $layer) {
            $input = [...$a[$i], 1];
            $values = [];
            foreach ($layer as $row) {
                $sum = 0;
                foreach ($input as $k => $v) {
                    $sum += $row[$k] * $v;
                }
                if (!is_finite($sum)) {
                    throw new InvalidArgumentException('Numerical overflow');
                }
                $values[] = $sum;
            }
            $z[] = $values;
            $name = isset($this->hidden[$i]) ? $this->activation : 'sigmoid';
            $a[] = array_map(fn ($v) => Math::activate($name, $v), $values);
        }

        return [$a, $z];
    }

    public function predict(array $x): float
    {
        return $this->forward($x)[0][count($this->layers)][0];
    }

    public function loss(array $x, int $y): float
    {
        return Math::loss($this->forward($x)[1][count($this->hidden)][0], $y);
    }

    public function gradient(array $x, int $y): array
    {
        if ($y !== 0 && $y !== 1) {
            throw new InvalidArgumentException('Binary label required');
        }
        [$a,$z] = $this->forward($x);
        // For sigmoid output and binary cross-entropy, dL/dz = prediction - label.
        $delta = [$a[count($this->layers)][0] - $y];
        $gradient = [];
        for ($i = count($this->layers) - 1; $i >= 0; $i--) {
            $input = [...$a[$i], 1];
            $previous = array_fill(0, count($a[$i]), 0.0);
            foreach ($this->layers[$i] as $j => $row) {
                foreach ($input as $k => $v) {
                    $gradient[$i][$j][$k] = $delta[$j] * $v;
                    if ($i && isset($previous[$k])) {
                        $previous[$k] += $delta[$j] * $row[$k];
                    }
                }
            }
            if ($i) {
                foreach ($previous as $k => $error) {
                    $delta[$k] = $error * Math::derivative($this->activation, $z[$i - 1][$k]);
                }
            }
        }

        return array_reverse($gradient);
    }

    public function train(array $train, array $validation, array $options = [], ?callable $progress = null): array
    {
        $o = $options + ['epochs' => 40, 'batch' => 32, 'rate' => .01, 'l2' => .0001, 'patience' => 8, 'optimizer' => 'adam', 'seed' => 42, 'balance' => true];
        foreach (['epochs' => 500, 'batch' => 1024, 'patience' => 500, 'seed' => 2147483647] as $key => $max) {
            if (!is_int($o[$key]) || $o[$key] < 1 || $o[$key] > $max) {
                throw new InvalidArgumentException('Invalid ' . $key);
            }
        }
        foreach (['rate', 'l2'] as $key) {
            if (!(is_int($o[$key]) || is_float($o[$key])) || !($o[$key] >= 0 && $o[$key] <= 1)) {
                throw new InvalidArgumentException('Invalid ' . $key);
            }
        }
        if (!$train || !$validation || $o['rate'] <= 0 || !is_bool($o['balance']) || !in_array($o['optimizer'], ['sgd', 'adam'], true)) {
            throw new InvalidArgumentException('Invalid training');
        }
        foreach ([$train, $validation] as $set) {
            if (count($set) > 10000) {
                throw new InvalidArgumentException('Training size exceeded');
            }
            foreach ($set as $sample) {
                if (!is_array($sample) || !in_array($sample['y'] ?? null, [0, 1], true) || !is_array($sample['x'] ?? null)) {
                    throw new InvalidArgumentException('Invalid training sample');
                }
                Math::vector($sample['x'], $this->inputs);
            }
        }
        $rng = new Randomizer(new Mt19937($o['seed']));
        $counts = array_count_values(array_column($train, 'y'));
        $best = INF;
        $wait = 0;
        $step = 0;
        $m = [];
        $v = [];
        $history = [];
        $saved = $this->layers;
        $deadline = hrtime(true) + 120_000_000_000;
        for ($epoch = 1; $epoch <= $o['epochs']; $epoch++) {
            foreach (array_chunk($rng->shuffleArray($train), $o['batch']) as $batch) {
                if (hrtime(true) > $deadline) {
                    throw new \RuntimeException('Training timeout');
                }
                $sum = [];
                $step++;
                foreach ($batch as $sample) {
                    $y = $sample['y'];
                    $weight = $o['balance'] ? count($train) / (2 * $counts[$y]) : 1;
                    foreach ($this->gradient($sample['x'], $y) as $i => $layer) {
                        foreach ($layer as $j => $row) {
                            foreach ($row as $k => $g) {
                                $sum[$i][$j][$k] = ($sum[$i][$j][$k] ?? 0) + $weight * $g;
                            }
                        }
                    }
                }
                foreach ($this->layers as $i => $layer) {
                    foreach ($layer as $j => $row) {
                        foreach ($row as $k => $w) {
                            $g = $sum[$i][$j][$k] / count($batch) + ($k === count($row) - 1 ? 0 : $o['l2'] * $w);
                            if ($o['optimizer'] === 'adam') {
                                $a = $m[$i][$j][$k] = .9 * ($m[$i][$j][$k] ?? 0) + .1 * $g;
                                $b = $v[$i][$j][$k] = .999 * ($v[$i][$j][$k] ?? 0) + .001 * $g * $g;
                                $g = ($a / (1 - .9 ** $step)) / (sqrt($b / (1 - .999 ** $step)) + 1e-8);
                            }
                            $this->layers[$i][$j][$k] -= $o['rate'] * $g;
                        }
                    }
                }
            }
            $loss = function (array $set) use ($deadline): float {
                $sum = 0.0;
                foreach ($set as $s) {
                    if (hrtime(true) > $deadline) {
                        throw new \RuntimeException('Training timeout');
                    }
                    $sum += $this->loss($s['x'], $s['y']);
                }

                return $sum / count($set);
            };
            $val = $loss($validation);
            $history[] = ['epoch' => $epoch, 'train' => $loss($train), 'validation' => $val];
            if ($progress) {
                $progress(end($history));
            }
            if ($val < $best - 1e-8) {
                $saved = $this->layers;
                $best = $val;
                $wait = 0;
            } elseif (++$wait >= $o['patience']) {
                break;
            }
        }
        $this->layers = $saved;

        return $history;
    }
}
