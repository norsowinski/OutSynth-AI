<?php

declare(strict_types=1);
use OutSynth\Config;
use OutSynth\Engine;
use OutSynth\Storage\Database;
use OutSynth\Http\RequestContext;

require dirname(__DIR__, 2) . '/bootstrap.php';
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$worker = isset($argv[1]);
$path = $worker ? $argv[1] : tempnam(sys_get_temp_dir(), 'outsynth');
$c = new Config(['storage' => ['dsn' => 'sqlite:' . $path]], false);
$db = new Database($c->values['storage']);
if (!$worker) {
    $db->migrate();
}
$engine = new Engine($c, $db);
if ($worker) {
    [$token,$payload] = json_decode(stream_get_contents(STDIN), true, 5, JSON_THROW_ON_ERROR);
    $start = hrtime(true);
    $request = new RequestContext('127.0.0.1', session:$token);
    $assessment = $engine->analyze($request, true, 101);
    if ($assessment->result['decision'] !== 'monitor') {
        throw new RuntimeException('Request analysis failed');
    }
    $us = (hrtime(true) - $start) / 1000;
    $db->limit('race', 60, 1);

    try {
        $engine->submit(new RequestContext('127.0.0.1', session:$token), $payload, true, 101);
        echo 'accepted';
    } catch (InvalidArgumentException) {
        echo 'rejected';
    }
    echo ' ' . $us;
    exit;
}
$a = $engine->analyze(new RequestContext('127.0.0.1'), true, 100);
$input = json_encode([$a->session, json_encode($a->challenge + ['data' => ['browser' => ['webdriver' => true]]])]);
$processes = [];
$started = hrtime(true);
for ($i = 0; $i < 8; $i++) {
    $proc = proc_open([PHP_BINARY, __FILE__, $path], [['pipe', 'r'], ['pipe', 'w'], STDERR], $pipes);
    fwrite($pipes[0], $input);
    fclose($pipes[0]);
    $processes[] = [$proc, $pipes[1]];
}
$counts = [];
$durations = [];
foreach ($processes as [$proc,$pipe]) {
    [$result, $us] = explode(' ', stream_get_contents($pipe), 2);
    $durations[] = (float) $us;
    $counts[$result] = ($counts[$result] ?? 0) + 1;
    fclose($pipe);
    if (proc_close($proc) !== 0) {
        throw new RuntimeException('Worker failed');
    }
}
$hits = $db->limitCount('race', 60, 1);
$traffic = $db->limitCount('traffic:127.0.0.1', 60, 101);
$failures = $db->limitCount('protocol:' . hash('sha256', $a->session), $c->values['evidence_seconds'], 101);
unset($db,$engine);
unlink($path);
if (($counts['accepted'] ?? 0) !== 1 || ($counts['rejected'] ?? 0) !== 7 || $hits !== 8 || $traffic !== 9 || $failures !== 7) {
    throw new RuntimeException('Unexpected concurrent result: ' . json_encode($counts));
}
echo "Eight concurrent writers, one challenge accepted, eight increments recorded\n";
sort($durations);
echo json_encode(['analysis_us' => $durations, 'median_us' => ($durations[3] + $durations[4]) / 2, 'total_ms' => (hrtime(true) - $started) / 1e6], JSON_THROW_ON_ERROR) . PHP_EOL;
