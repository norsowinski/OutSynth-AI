<?php

declare(strict_types=1);
use OutSynth\Config;
use OutSynth\Engine;
use OutSynth\Storage\Database;
use OutSynth\Http\RequestContext;
use OutSynth\MachineLearning\Datasets;
use OutSynth\MachineLearning\Models;
use OutSynth\Simulation\Traffic;
use OutSynth\Hardware\Measurements;

require dirname(__DIR__, 2) . '/bootstrap.php';
if (PHP_SAPI !== 'cli' || !getenv('OUTSYNTH_TEST_DSN')) {
    exit(1);
}
$c = new Config(['storage' => ['dsn' => getenv('OUTSYNTH_TEST_DSN'), 'user' => getenv('OUTSYNTH_TEST_USER') ?: '', 'password' => getenv('OUTSYNTH_TEST_PASSWORD') ?: '', 'prefix' => 'test_' . bin2hex(random_bytes(5)) . '_']], false);
$db = new Database($c->values['storage']);
$db->migrate();
$db->migrate();
$engine = new Engine($c, $db);
$sets = new Datasets($db);
$models = new Models($db);
$lab = new Measurements($db, $c->values);
$lab->import([
    'version' => 1, 'source' => 'voluntary-lab', 'verified' => false, 'quality' => 'insufficient',
    'id' => '01234567-abcd-4123-8123-0123456789ab',
    'manual' => ['cpu' => '', 'gpu' => '', 'environment' => 'unknown'],
    'observed' => ['browser' => ['webdriver' => true]],
]);
if ($lab->summary()['total'] !== 1 || $lab->summary()['verified'] !== 0) {
    throw new RuntimeException('Unexpected lab import');
}
$sets->import('test', Traffic::run($c->values, 300, 42)['dataset']);
$model = $models->train('test', ['type' => 'logistic', 'epochs' => 25]);
$artifact = json_decode($model->serialize(), true, 16, JSON_THROW_ON_ERROR);
$artifact['id'] = bin2hex(random_bytes(16));
$imported = $models->import(json_encode($artifact, JSON_THROW_ON_ERROR));
$models->validateImport($imported);
if ($models->active() !== null || $models->get($imported, true)->metadata['dataset'] !== 'test') {
    throw new RuntimeException('Unexpected model validation state');
}
$models->promote($model->id);
$request = new RequestContext('127.0.0.1');
$a = $engine->analyze($request, true);
$request = new RequestContext('127.0.0.1', session:$a->session);
$body = json_encode($a->challenge + ['data' => ['browser' => ['webdriver' => true]]], JSON_THROW_ON_ERROR);
$result = $engine->submit($request, $body, true);
if ($result->result['model'] !== $model->id || $result->result['fallback'] || $db->limit('test', 60, 1) !== 1 || $db->limit('test', 60, 1) !== 2) {
    throw new RuntimeException('Unexpected result');
}

try {
    $engine->submit($request, $body, true);

    throw new RuntimeException('Replay accepted');
} catch (InvalidArgumentException) {
}
$db->cleanup(time() + 365 * 86400);
if ($db->query('SELECT * FROM @sessions')) {
    throw new RuntimeException('Retention failed');
}
echo "Database migration, lab import, model reproduction, telemetry, replay, limits and cleanup passed\n";
