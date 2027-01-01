<?php

declare(strict_types=1);

namespace OutSynth\Benchmark;

use OutSynth\Config;
use OutSynth\Engine;
use OutSynth\Storage\Database;
use OutSynth\Http\RequestContext;
use OutSynth\MachineLearning\NeuralNetwork;
use OutSynth\MachineLearning\LogisticRegression;
use OutSynth\Scoring\RiskScoreEngine;
use OutSynth\Contracts\Signal;

final class Performance
{
    public static function run(int $n): array
    {
        if ($n < 1 || $n > 5000) {
            throw new \InvalidArgumentException('Invalid iterations');
        }
        $c = new Config(['storage' => ['dsn' => 'sqlite::memory:']], false);
        $db = new Database($c->values['storage']);
        $db->migrate();
        $engine = new Engine($c, $db);
        $http = new RequestContext('127.0.0.1');
        $net = new NeuralNetwork(22);
        $log = new LogisticRegression(22);
        $input = array_fill(0, 22, .5);
        $samples = [];
        $score = new RiskScoreEngine();
        $signals = array_fill_keys(array_keys($c->values['detection']), new Signal(1, 'Benchmark'));
        $signals['automation'] = new Signal(1, 'Automation benchmark', 1, ['webdriver' => true, 'headless' => true]);
        for ($i = 0; $i < $n; $i++) {
            foreach (['analysis' => fn () => $engine->analyze($http), 'rule' => fn () => $score->score($c->values, $signals), 'hybrid' => fn () => $score->score($c->values, $signals, $log->predict($input)), 'neural' => fn () => $net->predict($input), 'logistic' => fn () => $log->predict($input), 'database' => fn () => $db->query('SELECT COUNT(*) FROM @requests')] as $name => $run) {
                $start = hrtime(true);
                $result = $run();
                $samples[$name][] = (hrtime(true) - $start) / 1000;
                if ($name === 'analysis') {
                    foreach ($result->result['detectors'] as $key => $d) {
                        if (isset($d['microseconds'])) {
                            $samples['detector.' . $key][] = $d['microseconds'];
                        }
                    }
                }
            }
        }
        $stats = [];
        foreach ($samples as $key => $values) {
            sort($values);
            $stats[$key] = ['median' => $values[intdiv($n, 2)], 'p95' => $values[(int) ceil(.95 * $n) - 1]];
        }
        $data = [['x' => $input, 'y' => 0], ['x' => array_fill(0, 22, 1), 'y' => 1]];
        $start = hrtime(true);
        $net->train($data, $data, ['epochs' => 10]);

        return ['version' => 1, 'php' => PHP_VERSION, 'os' => PHP_OS_FAMILY, 'iterations' => $n, 'microseconds' => $stats, 'training_us' => (hrtime(true) - $start) / 1000, 'peak_bytes' => memory_get_peak_usage(true)];
    }
}
