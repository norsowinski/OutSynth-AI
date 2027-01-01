<?php

declare(strict_types=1);

namespace OutSynth\Tests;

use PHPUnit\Framework\TestCase;
use OutSynth\MachineLearning\Datasets;
use OutSynth\MachineLearning\Model;
use OutSynth\MachineLearning\LogisticRegression;
use OutSynth\MachineLearning\NeuralNetwork;
use OutSynth\Simulation\Traffic;
use OutSynth\Config;
use OutSynth\Contracts\Signal;
use OutSynth\Scoring\RiskScoreEngine;
use OutSynth\Policy\Policy;
use OutSynth\Storage\Database;
use OutSynth\Hardware\References;
use OutSynth\Http\Telemetry;
use OutSynth\Http\Network;
use OutSynth\Http\RequestContext;
use OutSynth\Engine;
use InvalidArgumentException;

final class ValidationTest extends TestCase
{
    public function testMalformedModelVariants(): void
    {
        $m = new Model(str_repeat('a', 32), new LogisticRegression(22), ['mean' => array_fill(0, 11, 0), 'scale' => array_fill(0, 11, 1)], []);
        $valid = json_decode($m->serialize(), true);
        foreach ([['schema' => 2], ['version' => 2], ['names' => []], ['weights' => []], ['hidden' => [9999]], ['preprocessing' => ['scale' => []]], ['preprocessing' => ['mean' => array_fill(0, 11, 0), 'scale' => array_fill(0, 11, 0)]], ['activation' => 'bad'], ['id' => '../model']] as $invalid) {
            try {
                Model::restore(json_encode($invalid + $valid));
                self::fail('Accepted malformed model');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        $this->expectException(InvalidArgumentException::class);
        Model::restore(str_repeat('a', 4194305));
    }

    public function testInvalidTrainingOptions(): void
    {
        $n = new NeuralNetwork(1, [2]);
        $s = [['x' => [1], 'y' => 1], ['x' => [0], 'y' => 0]];
        foreach ([['batch' => 0], ['epochs' => 501], ['seed' => 0], ['rate' => -1], ['l2' => INF], ['optimizer' => 'invalid'], ['balance' => 'yes']] as $o) {
            try {
                $n->train($s, $s, $o);
                self::fail('Accepted invalid options');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        $this->expectException(InvalidArgumentException::class);
        $n->gradient([1], 2);
    }

    public function testDataIsolation(): void
    {
        $c = (new Config())->values;
        $data = Traffic::run($c, 300, 42)['dataset'];
        self::assertSame($data, Traffic::run($c, 300, 42)['dataset']);
        $data['samples'][] = $data['samples'][0];

        try {
            Datasets::validate($data);
            self::fail('Duplicate accepted');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
        array_pop($data['samples']);
        foreach ($data['samples'] as &$s) {
            $s['group'] = 'same';
        }
        unset($s);

        try {
            Datasets::split($data, 42);
            self::fail('Group leaked');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
        $this->expectException(InvalidArgumentException::class);
        Datasets::name('../data');
    }

    public function testFailurePaths(): void
    {
        $c = (new Config())->values;
        $c['detection']['audio']['enabled'] = true;
        $s = (new RiskScoreEngine())->score($c, ['http' => false, 'automation' => Signal::missing('pending')], NAN);
        self::assertTrue($s['fallback']);
        self::assertSame('failed', $s['detectors']['http']['status']);
        self::assertFalse(Network::matches('invalid', ['0.0.0.0/0']));
        self::assertSame('127.0.0.1', Network::resolve('127.0.0.1', 'bad', ['127.0.0.1']));
        self::assertFalse(Network::valid('::1/129'));
        $this->expectException(\JsonException::class);
        Telemetry::parse('{', $c);
    }

    public function testEnforcementPriorities(): void
    {
        $c = (new Config(['mode' => 'block', 'allow' => ['10.0.0.1'], 'deny' => ['10.0.0.0/8'], 'protected' => ['/login'], 'excluded' => ['/login/help']]))->values;
        $p = new Policy();
        $a = ['category' => 'high', 'pending' => false];
        self::assertSame('allow', $p->decide($c, $a, '10.0.0.1', '/login', 1));
        self::assertSame('allow', $p->decide($c, $a, '10.0.0.2', '/login/help', 1));
        self::assertSame('allow', $p->decide($c, $a, '10.0.0.2', '/logins', 1));
        self::assertSame('block', $p->decide($c, $a, '10.0.0.2', '/login', 1));
        self::assertSame('block', $p->decide($c, $a, '192.0.2.1', '/login', 1));
        $c['mode'] = 'challenge';
        self::assertSame('challenge', $p->decide($c, $a, '192.0.2.1', '/login', 1));
        self::assertSame('monitor', $p->decide($c, $a, '192.0.2.1', '/login', 1, true));
    }

    public function testRefreshAndWithdrawal(): void
    {
        $c = new Config(['storage' => ['dsn' => 'sqlite::memory:'], 'refresh_seconds' => 60, 'mode' => 'challenge', 'missing' => 'challenge'], false);
        $db = new Database($c->values['storage']);
        $db->migrate();
        $engine = new Engine($c, $db);
        $first = $engine->analyze(new RequestContext('::1'), true, 100);
        $r = new RequestContext('::1', session:$first->session);
        $submit = fn ($challenge, $ua, $time) => $engine->submit($r, json_encode($challenge + ['data' => ['browser' => ['ua' => $ua], 'canvas' => ['hash' => str_repeat('b', 64), 'version' => 1, 'integrity' => str_repeat('a', 64)]]]), true, $time);
        self::assertTrue($first->requiresBlocking());
        self::assertSame('monitor', $submit($first->challenge, 'one', 101)->result['decision']);
        self::assertNull($engine->analyze($r, true, 102)->challenge);
        $second = $engine->analyze($r, true, 162);
        self::assertTrue($submit($second->challenge, 'two', 163)->result['detectors']['fingerprint']['outcome']);
        self::assertTrue($engine->analyze($r, false, 164)->pending());
        self::assertNull($db->query('SELECT fingerprint FROM @sessions')[0]['fingerprint']);
    }

    public function testReferenceAndSchemaValidation(): void
    {
        $db = new Database((new Config(['storage' => ['dsn' => 'sqlite::memory:']], false))->values['storage']);
        $db->migrate();
        $refs = new References($db);
        foreach ([['range' => '::1/129', 'type' => 'vpn', 'expires' => 50], ['range' => '192.0.2.1', 'type' => 'bad', 'expires' => 50]] as $p) {
            try {
                $refs->save('network', ['source' => 'synthetic', 'version' => 1, 'profiles' => [$p]]);
                self::fail('Accepted invalid range');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        $db->execute('INSERT INTO @schema_version VALUES (99)');
        $this->expectException(\RuntimeException::class);
        $db->migrate();
    }
}
