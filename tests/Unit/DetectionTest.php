<?php

declare(strict_types=1);

namespace OutSynth\Tests;

use PHPUnit\Framework\TestCase;
use OutSynth\Config;
use OutSynth\Contracts\Signal;
use OutSynth\Scoring\RiskScoreEngine;
use OutSynth\Fingerprinting\Fingerprint;
use OutSynth\Http\Network;
use OutSynth\Http\Telemetry;
use OutSynth\Administration\Dashboard;
use InvalidArgumentException;

final class DetectionTest extends TestCase
{
    public function testConfiguration(): void
    {
        $c = new Config(['privacy' => ['fields' => ['browser']], 'detection' => ['cpu' => ['weight' => 0]]], false);
        self::assertSame(['browser'], $c->values['privacy']['fields']);
        self::assertSame(0, $c->values['detection']['cpu']['weight']);
        self::assertTrue($c->values['privacy']['consent']);
        foreach ([['foo' => 1], ['mode' => 'bad'], ['detection' => ['bad' => []]], ['scoring' => ['medium' => 80]], ['scoring' => ['rule' => INF]], ['detection' => ['cpu' => ['weight' => -1]]], ['storage' => ['prefix' => 'a;drop']], ['limit' => 0], ['benchmark' => ['budget' => -1]], ['trusted_proxies' => ['foo']], ['privacy' => ['consent' => 1]]] as $bad) {
            try {
                new Config($bad, false);
                self::fail('Accepted invalid config');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testScoreCoverageAndCorrelation(): void
    {
        $c = (new Config())->values;
        $c['detection'] = array_intersect_key($c['detection'], array_flip(['automation', 'http']));
        $score = new RiskScoreEngine();
        $a = $score->score($c, ['automation' => new Signal(100, 'test'), 'http' => new Signal(2, 'test')]);
        self::assertSame(87.5, $a['risk']);
        self::assertSame('high', $a['category']);
        self::assertEqualsWithDelta(35, array_sum(array_column($a['detectors'], 'contribution')), 1e-10);
        $b = $score->score($c, ['http' => new Signal(2, 'test')], .75);
        self::assertSame(50., $b['risk']);
        self::assertSame(.25, $b['coverage']);
        self::assertSame('inconclusive', $b['category']);
        $c['detection']['http']['enabled'] = false;
        $c['detection']['automation']['weight'] = 0;
        $d = $score->score($c, []);
        self::assertSame('inconclusive', $d['category']);
        self::assertSame(0, $d['risk']);
        self::assertSame('disabled', $d['detectors']['http']['status']);
    }

    public function testSessionWindowAndMissingInteraction(): void
    {
        $recent = [];
        for ($i = 0; $i < 50; $i++) {
            $recent[] = ['at_time' => 100 - $i, 'route' => '/poll'];
        }
        $summarize = \OutSynth\Detection\SessionEvidence::summarize(...);
        $s = $summarize($recent, 0, 100, 120);
        self::assertSame(24, $s['requests']);
        self::assertSame(0.0, $s['interval_sd']);
        self::assertNull($s['cycle']);
        self::assertFalse($s['persistent']);
        self::assertTrue($summarize($recent, 3, 100, 120)['persistent']);
        self::assertFalse($summarize($recent, 3, 100, 5)['persistent']);
        $recent[1]['at_time'] = 100;
        self::assertFalse($summarize($recent, 3, 100, 120)['regular']);
        foreach (['visibility', 'touches'] as $field) {
            $behavior = ['moves' => 40, 'regularity' => 1, 'variance' => 0, $field => 1];
            $signal = \OutSynth\Detection\Rules::detect('behavior', [
                'data' => ['behavior' => $behavior], 'request' => new \OutSynth\Http\RequestContext('127.0.0.1'),
            ]);
            self::assertSame('inconclusive', $signal->status);
        }
    }

    public function testCanonicalIdentity(): void
    {
        $a = ['browser' => ['ua' => ' A ', 'platform' => 'X'], 'cpu' => ['median' => 1]];
        $b = ['browser' => ['platform' => 'X', 'ua' => 'A'], 'cpu' => ['median' => 9]];
        self::assertSame(Fingerprint::hash($a), Fingerprint::hash($b));
        self::assertNotSame(Fingerprint::hash($a), Fingerprint::hash(['browser' => ['ua' => 'B']]));
        self::assertNull(Fingerprint::hash([]));
    }

    public function testProxyChain(): void
    {
        self::assertTrue(Network::matches('2001:db8:1::1', ['2001:db8::/32']));
        self::assertFalse(Network::matches('2001:db9::1', ['2001:db8::/32']));
        self::assertTrue(Network::matches('192.0.2.7', ['192.0.2.0/29']));
        self::assertFalse(Network::matches('192.0.2.8', ['192.0.2.0/29']));
        self::assertSame('10.0.0.1', Network::resolve('10.0.0.1', '192.0.2.1', []));
        self::assertSame('192.0.2.1', Network::resolve('10.0.0.1', '198.51.100.1,192.0.2.1,10.0.0.2', ['10.0.0.0/8']));
    }

    public function testTelemetryRejectsUnexpectedFields(): void
    {
        $c = (new Config())->values;
        foreach ([['browser' => ['ua' => 42]], ['browser' => ['password' => 'secret']], ['cpu' => ['median' => -1, 'version' => 1]], ['audio' => ['hash' => str_repeat('a', 64), 'version' => 1]], ['behavior' => ['keys' => 'abc']], ['canvas' => ['hash' => 'bad', 'version' => 1]]] as $data) {
            try {
                Telemetry::parse(json_encode(['version' => 1, 'issued' => 1, 'nonce' => str_repeat('f', 64), 'data' => $data]), $c);
                self::fail('Invalid input accepted');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        $this->expectException(InvalidArgumentException::class);
        Telemetry::parse(str_repeat('a', 20000), $c);
    }

    public function testEscapingAndCsrf(): void
    {
        self::assertSame('&lt;script&gt;', Dashboard::escape('<script>'));
        self::assertFalse(Dashboard::csrf('token', 'other'));
        self::assertFalse(Dashboard::csrf('', ''));
        self::assertTrue(Dashboard::csrf('abc', 'abc'));
    }
}
