<?php

declare(strict_types=1);
use OutSynth\Config;
use OutSynth\Simulation\Traffic;
use OutSynth\MachineLearning\Features;
use OutSynth\Simulation\Comparison;
use OutSynth\MachineLearning\Model;
use OutSynth\MachineLearning\LogisticRegression;
use OutSynth\MachineLearning\NeuralNetwork;
use OutSynth\Scoring\RiskScoreEngine;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/bootstrap.php';
$config = (new Config([], false))->values;
if (($argv[1] ?? '') === '--baseline') {
    $config['scoring']['corroboration'] = 0.0;
}
$score = new RiskScoreEngine();
$generate = static function (int $count, int $seed) use ($config): array {
    $set = Traffic::run($config, $count, $seed)['dataset'];

    return array_map(static fn (array $s): array => ['x' => $s['x'], 'y' => (int) ($s['label'] === 'bot'), 'group' => $s['group']], array_filter($set['samples'], static fn ($s) => in_array($s['label'], ['human', 'bot'], true)));
};
$train = $generate(2000, 1101);
$validation = $generate(1000, 2202);
$params = Features::fit($train);
$transform = static fn (array $rows): array => array_map(static fn ($s) => ['x' => Features::transform($s['x'], $params), 'y' => $s['y']], $rows);
$models = [];
$out = ['synthetic' => true, 'train' => count($train), 'validation' => count($validation), 'models' => [], 'tests' => []];
$seen = array_fill_keys(array_column([...$train, ...$validation], 'group'), true);
if (count($seen) !== count($train) + count($validation)) {
    throw new RuntimeException('Overlapping groups');
}
foreach (['logistic' => new LogisticRegression(22), 'neural' => new NeuralNetwork(22, [16, 8]), 'medium' => new NeuralNetwork(22, [32, 16]), 'large' => new NeuralNetwork(22, [64, 32, 16])] as $name => $net) {
    $start = hrtime(true);
    memory_reset_peak_usage();
    $history = $net->train($transform($train), $transform($validation), ['seed' => 42, 'epochs' => 25, 'batch' => 32, 'rate' => .01]);
    $model = new Model(bin2hex(random_bytes(16)), $net, $params, ['source' => 'synthetic/v2']);
    $models[$name] = Model::restore($model->serialize());
    if ($models[$name]->network->layers !== $net->layers) {
        throw new RuntimeException('Model restoration changed weights');
    }
    $out['models'][$name] = ['milliseconds' => (hrtime(true) - $start) / 1e6, 'epochs' => count($history), 'loss' => [$history[0], end($history)], 'peak_bytes' => memory_get_peak_usage(true), 'validation' => $model->evaluate($validation)['roc_auc']];
}
$validationReport = Comparison::run($config, 1000, 2202, $models);
$selected = array_map(fn ($m) => $m['selected']['threshold'], $validationReport['metrics']);
unset($validationReport['groups']);
$out['validation_results'] = $validationReport;
foreach ([100 => 3303, 1000 => 4404, 10000 => 42] as $n => $seed) {
    $report = Comparison::run($config, $n, $seed, $models, $selected);
    foreach ($report['groups'] as $group) {
        if (isset($seen[$group])) {
            throw new RuntimeException('Overlapping groups');
        }
        $seen[$group] = true;
    }
    unset($report['groups']);
    $out['tests'][$n] = $report;
}
// A matched-pair stress test deliberately gives opposite labels identical
// observations. A classifier cannot distinguish them from these inputs.
$ambiguous = [];
foreach (['desktop', 'vm', 'headless', 'restricted', 'burst'] as $profile) {
    $signals = [];
    Traffic::run($config, 19, 9910, null, static function ($s, $r, $name) use (&$signals, $profile) {
        if ($profile === $name) {
            $signals = $s;
        }
    });
    $assessment = $score->score($config, $signals);
    $ambiguous[$profile] = [
        'both_labels' => ['human', 'bot'],
        'rules' => $assessment['risk'],
        'classification' => $assessment['category'],
        'logistic' => $models['logistic']->predict(Features::extract($signals)),
        'neural' => $models['neural']->predict(Features::extract($signals)),
    ];
}
$out['matched_pairs'] = $ambiguous;
echo json_encode($out, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
