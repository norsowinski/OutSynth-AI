<?php

declare(strict_types=1);

use OutSynth\Config;
use OutSynth\Detection\Rules;
use OutSynth\Detection\SessionEvidence;
use OutSynth\Http\RequestContext;
use OutSynth\MachineLearning\Evaluation;
use OutSynth\Scoring\RiskScoreEngine;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/bootstrap.php';

$config = (new Config([], false))->values;
$score = new RiskScoreEngine();
// Independent stress cases. Labels describe the operator of the sequence,
// not its timing. The last two pairs deliberately share every observation.
$cases = [
    'reading' => ['human', false, false, 'irregular', 0],
    'single-page polling' => ['human', false, false, 'polling', 0],
    'accessibility navigation' => ['human', false, false, 'cycle', 0],
    'stale client retry' => ['human', false, false, 'polling', 3],
    'manual browser testing' => ['human', true, false, 'irregular', 0],
    'restricted browser' => ['human', null, false, 'irregular', 0],
    'scripted navigation' => ['bot', true, false, 'cycle', 0],
    'scripted retries' => ['bot', true, false, 'polling', 3],
    'single-page automation' => ['bot', true, false, 'polling', 0],
    'variable script' => ['bot', true, false, 'irregular', 0],
    'unmarked automation' => ['bot', false, false, 'cycle', 0],
    'HTTP client' => ['bot', null, false, 'cycle', 3],
    'paired human' => ['human', true, false, 'cycle', 0],
    'paired bot' => ['bot', true, false, 'cycle', 0],
    'paired headless human' => ['human', true, true, 'polling', 0],
    'paired headless bot' => ['bot', true, true, 'polling', 0],
];
$observations = $pairs = [];
foreach ($cases as $name => [$label, $webdriver, $headless, $pattern, $failures]) {
    $time = 100;
    $history = [];
    $intervals = [];
    for ($i = 0; $i < 12; $i++) {
        $gap = $pattern === 'irregular' ? [2, 5, 1, 8][$i % 4] : 2;
        $time += $gap;
        $history[] = ['at_time' => $time, 'route' => $pattern === 'cycle' ? '/' . ($i % 2) : '/'];
        if ($i) {
            $intervals[] = $gap;
        }
    }
    $agent = $headless ? 'HeadlessChrome' : 'Windows';
    $data = $webdriver === null ? [] : [
        'browser' => ['ua' => $agent, 'platform' => 'Win32', 'webdriver' => $webdriver],
        'gpu' => ['renderer' => $headless ? 'SwiftShader' : 'Physical'],
        'canvas' => ['consistent' => true],
    ];
    $context = ['data' => $data, 'request' => new RequestContext('192.0.2.1', agent: $agent), 'network' => 'unknown', 'hits' => 13, 'old' => [], 'profile' => []];
    $summary = SessionEvidence::summarize(array_reverse($history), $failures, $time + 2, $config['evidence_seconds']);
    foreach (['alpha' => ['intervals' => $intervals], 'revised' => ['session' => $summary]] as $version => $evidence) {
        $signals = [];
        foreach ($config['detection'] as $key => $option) {
            if ($option['enabled']) {
                $signals[$key] = Rules::detect($key, $context + $evidence);
            }
        }
        $result = $score->score($config, $signals);
        $observations[$name][$version] = [$result['category'], $result['risk']];
        $pairs[$version][] = [$result['risk'] / 100, (int) ($label === 'bot'), $result['category'] !== 'inconclusive'];
    }
}
foreach (['paired', 'paired headless'] as $prefix) {
    if ($observations[$prefix . ' human'] !== $observations[$prefix . ' bot']) {
        throw new RuntimeException('Identical observations produced different assessments');
    }
}
echo json_encode([
    'synthetic' => true,
    'observations' => $observations,
    'metrics' => array_map(fn ($list) => Evaluation::metrics($list, $config['scoring']['high'] / 100), $pairs),
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
