<?php

declare(strict_types=1);

namespace OutSynth\Tests;

use PHPUnit\Framework\TestCase;
use OutSynth\Config;
use OutSynth\Engine;
use OutSynth\Http\RequestContext;
use OutSynth\Http\Network;
use OutSynth\Http\Telemetry;
use OutSynth\Storage\Database;
use OutSynth\MachineLearning\Models;
use OutSynth\MachineLearning\Features;
use OutSynth\MachineLearning\NeuralNetwork;
use OutSynth\Benchmark\Performance;
use OutSynth\Hardware\References;
use OutSynth\Simulation\Traffic;

final class OperationsTest extends TestCase
{
    public function testEnvironmentOverride(): void
    {
        $before = getenv('OUTSYNTH_MODE');

        try {
            putenv('OUTSYNTH_MODE=block');
            self::assertSame('block', (new Config(['mode' => 'monitor']))->values['mode']);
            self::assertSame('monitor', (new Config(['mode' => 'monitor'], false))->values['mode']);
        } finally {
            putenv($before === false ? 'OUTSYNTH_MODE' : 'OUTSYNTH_MODE=' . $before);
        }
    }

    public function testFreshInstallationAndLogging(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'outsynth');

        try {
            $config = new Config(['storage' => ['dsn' => 'sqlite:' . $path, 'ip' => 'truncate'], 'mode' => 'rate_limit', 'limit' => 1], false);
            $db = new Database($config->values['storage']);
            $db->migrate();
            $engine = new Engine($config, $db);
            $a = $engine->analyze(new RequestContext('2001:db8:1:2::1'), true);
            self::assertStringContainsString('outsynth.js', $engine->collector($a));
            self::assertStringNotContainsString($a->session, $engine->collector($a));
            self::assertSame('2001:db8:1:2::', $db->query('SELECT ip FROM @requests')[0]['ip']);
            $second = $engine->analyze(new RequestContext('2001:db8:1:2::1', session:$a->session), true);
            self::assertSame('rate_limit', $second->result['decision']);
            $db->execute('UPDATE @settings SET body=? WHERE id=1', ['{"storage":{"logging":false}}']);
            $engine = new Engine($config, $db);
            $engine->analyze(new RequestContext('::1'));
            self::assertCount(2, $db->query('SELECT * FROM @requests'));
        } finally {
            unset($db,$engine);
            unlink($path);
        }
    }

    public function testEnvironmentPinsModeAcrossDashboardChanges(): void
    {
        $before = getenv('OUTSYNTH_MODE');

        try {
            putenv('OUTSYNTH_MODE=monitor');
            $config = new Config(['storage' => ['dsn' => 'sqlite::memory:']]);
            $db = new Database($config->values['storage']);
            $db->migrate();
            $db->execute('UPDATE @settings SET body=? WHERE id=1', ['{"mode":"block","scoring":{"high":80}}']);
            $engine = new Engine($config, $db);
            self::assertSame('monitor', $engine->config['mode']);
            self::assertSame(80, $engine->config['scoring']['high']);
            self::assertSame('monitor', $engine->analyze(new RequestContext('192.0.2.1'))->result['decision']);
            $unlocked = new Engine(new Config(['storage' => ['dsn' => 'sqlite::memory:']], false), $db);
            self::assertSame('block', $unlocked->config['mode']);
            $this->expectException(\InvalidArgumentException::class);
            $config->withSettings(['storage' => ['dsn' => 'sqlite:public/unsafe.sqlite']]);
        } finally {
            putenv($before === false ? 'OUTSYNTH_MODE' : 'OUTSYNTH_MODE=' . $before);
        }
    }

    public function testUnknownJobAndFailedTraining(): void
    {
        $c = new Config(['storage' => ['dsn' => 'sqlite::memory:']], false);
        $db = new Database($c->values['storage']);
        $db->migrate();
        $models = new Models($db);
        $job = $models->queue('absent', []);

        try {
            $models->run($job);
            self::fail('Empty training accepted');
        } catch (\InvalidArgumentException) {
            self::assertSame('failed', $db->query('SELECT status FROM @jobs')[0]['status']);
        }

        try {
            $models->run($job);
            self::fail('Job reclaimed');
        } catch (\RuntimeException) {
            self::assertNull($models->active());
        }
        $this->expectException(\RuntimeException::class);
        $models->promote(null, true);
    }

    public function testProfileImportAndFiltering(): void
    {
        $db = new Database((new Config(['storage' => ['dsn' => 'sqlite::memory:']], false))->values['storage']);
        $db->migrate();
        $refs = new References($db);
        $empty = $refs->read('hardware');
        self::assertSame($empty, References::fromCsv(References::csv($empty) . PHP_EOL));
        $refs->save('hardware', References::fromCsv(References::csv($empty)));
        self::assertSame($empty, $refs->read('hardware'));
        $set = ['version' => 2, 'source' => 'synthetic', 'profiles' => [['family' => 'synthetic fixture', 'benchmark' => 1, 'median' => 4, 'mad' => 1, 'samples' => 10, 'verified' => true, 'provenance' => 'synthetic']]];
        $refs->save('hardware', $set);
        self::assertSame('experimental', $refs->compare(['version' => 1, 'median' => 4], true)['status']);
        self::assertSame('insufficient', $refs->compare(['version' => 2, 'median' => 4], true)['status']);
        self::assertSame('unknown', $refs->network('::1', 1));
        $this->expectException(\InvalidArgumentException::class);
        References::fromCsv("invalid\n");
    }

    public function testRequestAndBoundedInput(): void
    {
        self::assertSame('127.0.0.1', Network::resolve('127.0.0.1', str_repeat('x', 2100), []));
        $previous = $_SERVER;

        try {
            $_SERVER = ['REMOTE_ADDR' => '127.0.0.1', 'REQUEST_URI' => '/login?private=1', 'HTTP_USER_AGENT' => 'agent'];
            $request = RequestContext::fromGlobals();
            self::assertSame('/login', $request->path);
            self::assertSame('agent', $request->agent);
        } finally {
            $_SERVER = $previous;
        }
        $c = (new Config())->values;
        $this->expectException(\InvalidArgumentException::class);
        Telemetry::parse('{}', $c);
    }

    public function testSimulationAndBenchmarkLimits(): void
    {
        $config = (new Config())->values;
        self::assertCount(100, Traffic::run($config, 100, 123)['dataset']['samples']);
        $scenarios = Traffic::run($config, 100, 123)['summary']['scenarios'];
        self::assertSame('monitor', $scenarios['crawler']['decision']);
        self::assertSame('high', $scenarios['headless']['category']);
        self::assertSame('high', $scenarios['automated_burst']['category']);
        self::assertSame('low', $scenarios['mobile']['category']);
        $summary = Traffic::run($config, 100, 123)['summary'];
        self::assertGreaterThan(0, $summary['abstained']);
        self::assertLessThan(1, $summary['mean_coverage']);
        $config['mode'] = 'rate_limit';
        self::assertSame('rate_limit', Traffic::run($config, 100, 123)['summary']['scenarios']['burst']['decision']);
        $this->expectException(\InvalidArgumentException::class);
        Performance::run(5001);
    }

    public function testInvalidFeatureAndModelDimensions(): void
    {
        try {
            Features::validate([1]);
            self::fail('Shape accepted');
        } catch (\InvalidArgumentException) {
            self::assertTrue(true);
        }

        try {
            new NeuralNetwork(0);
            self::fail('Invalid architecture');
        } catch (\InvalidArgumentException) {
            self::assertTrue(true);
        }
        $this->expectException(\InvalidArgumentException::class);
        new NeuralNetwork(2, [2], weights:[[[0, 0, 0], [0, 0, 0]], [[1, 1, 1]], [[1]]]);
    }
}
