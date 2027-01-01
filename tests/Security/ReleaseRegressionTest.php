<?php

declare(strict_types=1);

namespace OutSynth\Tests;

use PHPUnit\Framework\TestCase;
use OutSynth\Engine;
use OutSynth\Config;
use OutSynth\Storage\Database;
use OutSynth\Http\RequestContext;
use OutSynth\Http\Telemetry;
use OutSynth\MachineLearning\Datasets;
use OutSynth\MachineLearning\Models;
use OutSynth\MachineLearning\Model;
use OutSynth\MachineLearning\LogisticRegression;
use OutSynth\Simulation\Traffic;
use InvalidArgumentException;
use RuntimeException;

final class ReleaseRegressionTest extends TestCase
{
    private Database $db;
    private Engine $engine;

    private function setupStorage(array $options = []): void
    {
        $c = new Config($options + ['storage' => ['dsn' => 'sqlite::memory:']], false);
        $this->db = new Database($c->values['storage']);
        $this->db->migrate();
        $this->engine = new Engine($c, $this->db);
    }

    private function request(string $path = '/', string $token = ''): RequestContext
    {
        return new RequestContext('192.0.2.7', $path, agent:'Test agent', session:$token);
    }

    public function testVerificationScopedToOriginalRouteAndRejectsIncompleteEvidence(): void
    {
        $this->setupStorage(['mode' => 'challenge', 'missing' => 'challenge', 'scoring' => ['coverage' => 1]]);
        $a = $this->engine->analyze($this->request('/login'), true, 100);
        $r = $this->request('/telemetry', $a->session);
        $body = $a->challenge + ['data' => ['browser' => ['webdriver' => false]]];

        try {
            $this->engine->submit($r, json_encode($body), true, 101);
            self::fail('Incomplete proof granted access');
        } catch (InvalidArgumentException) {
            self::assertSame(0, (int) $this->db->query('SELECT verified FROM @sessions')[0]['verified']);
        }
        $body['data']['canvas'] = ['version' => 1, 'hash' => str_repeat('a', 64), 'integrity' => str_repeat('b', 64)];
        $this->engine->submit($r, json_encode($body), true, 102);
        self::assertSame('monitor', $this->engine->analyze($this->request('/login', $a->session), true, 103)->result['decision']);
        self::assertSame('challenge', $this->engine->analyze($this->request('/checkout', $a->session), true, 104)->result['decision']);
        self::assertSame('challenge', $this->engine->analyze($this->request('/login', $a->session), true, 192)->result['decision']);
    }

    public function testWithdrawalInvalidatesPendingChallenge(): void
    {
        $this->setupStorage();
        $a = $this->engine->analyze($this->request(), true, 100);
        $this->engine->withdraw($a->session);
        self::assertSame([], $this->db->query('SELECT * FROM @challenges'));
        $this->expectException(InvalidArgumentException::class);
        $this->engine->submit($this->request('/telemetry', $a->session), json_encode($a->challenge + ['data' => ['browser' => ['webdriver' => true]]]), true, 101);
    }

    public function testRejectedSubmissionRollsBackChallengeAndSession(): void
    {
        $this->setupStorage();
        $a = $this->engine->analyze($this->request(), true, 100);
        $body = json_encode($a->challenge + ['data' => ['browser' => ['webdriver' => false]]]);
        $this->db->execute("CREATE TRIGGER reject_assessment BEFORE INSERT ON @requests BEGIN SELECT RAISE(ABORT, 'fixture'); END");

        try {
            $this->engine->submit($this->request('/telemetry', $a->session), $body, true, 101);
            self::fail('Expected database failure');
        } catch (\PDOException) {
            self::assertNull($this->db->query('SELECT telemetry FROM @sessions')[0]['telemetry']);
            self::assertCount(1, $this->db->query('SELECT * FROM @challenges'));
        }
        $this->db->execute('DROP TRIGGER reject_assessment');
        self::assertFalse($this->engine->submit($this->request('/telemetry', $a->session), $body, true, 102)->pending());
    }

    public function testUntrainedModelCannotBypassRegistry(): void
    {
        $this->setupStorage();
        $model = new Model(str_repeat('a', 32), new LogisticRegression(22), ['mean' => array_fill(0, 11, 0), 'scale' => array_fill(0, 11, 1)], []);
        $registry = new Models($this->db);
        $registry->import($model->serialize());

        try {
            $this->engine->loadModel($model);
            self::fail('Unvalidated model used');
        } catch (InvalidArgumentException) {
            self::assertTrue($this->engine->analyze($this->request())->result['fallback']);
        }
        $this->db->execute('UPDATE @models SET validated=1 WHERE id=?', [$model->id]);
        $this->expectException(RuntimeException::class);
        $registry->promote($model->id);
    }

    public function testActiveModelCannotBeReplacedByModifiedWeights(): void
    {
        $this->setupStorage();
        $sets = new Datasets($this->db);
        $sets->import('test', Traffic::run($this->engine->config, 300, 42)['dataset']);
        $registry = new Models($this->db);
        $model = $registry->train('test', ['type' => 'logistic', 'epochs' => 25]);
        $registry->promote($model->id);
        $this->engine->loadModel($model);
        $extra = Traffic::run($this->engine->config, 100, 444)['dataset'];
        $sets->import('independent', $extra);
        self::assertGreaterThan(.5, $registry->evaluateIndependent($model->id, 'independent')['roc_auc']);

        try {
            $registry->evaluateIndependent($model->id, 'test');
            self::fail('Training rows reused as an independent evaluation');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('overlaps', $e->getMessage());
        }
        $model->network->layers[0][0][0] += 1;

        try {
            $this->engine->loadModel($model);
            self::fail('Modified model accepted');
        } catch (InvalidArgumentException) {
            self::assertSame($model->id, $this->engine->analyze($this->request())->result['model']);
        }
        $registry->promote(null);
        self::assertTrue($this->engine->analyze($this->request())->result['fallback']);
    }

    public function testTrainingProvenanceAndDuplicateRollback(): void
    {
        $this->setupStorage();
        $sets = new Datasets($this->db);
        $data = Traffic::run($this->engine->config, 100, 42)['dataset'];
        $sets->import('trial', $data);
        $other = Traffic::run($this->engine->config, 100, 43)['dataset'];
        $other['source'] = 'different';
        foreach (['reviewed', 'trial'] as $name) {
            try {
                $sets->import($name, $other);
                self::fail('Poisoned dataset accepted');
            } catch (InvalidArgumentException) {
                self::assertSame($data['source'], $sets->export('trial')['source']);
            }
        }
        $other['source'] = $data['source'];
        $other['samples'][99] = $data['samples'][0];

        try {
            $sets->import('trial', $other);
            self::fail('Duplicate accepted');
        } catch (\PDOException) {
            self::assertCount(100, $sets->export('trial')['samples']);
        }
    }

    public function testInvalidTelemetryAndRedirectDestinations(): void
    {
        $this->setupStorage();
        $a = $this->engine->analyze($this->request(), true, 100);
        foreach ([[], ['behavior' => ['keys' => 513]], ['behavior' => ['regularity' => 2]], ['cpu' => ['version' => 1, 'median' => 1, 'samples' => 8]], ['browser' => ['ua' => 'x', 'password' => 'secret']]] as $data) {
            try {
                Telemetry::parse(json_encode($a->challenge + ['data' => $data]), $this->engine->config);
                self::fail('Invalid telemetry accepted');
            } catch (InvalidArgumentException) {
                self::assertNull($this->db->query('SELECT telemetry FROM @sessions')[0]['telemetry']);
            }
        }
        foreach (['https://example.invalid', '//example.invalid', '/\\\\example.invalid'] as $endpoint) {
            try {
                $this->engine->collector($a, $endpoint);
                self::fail('Remote collector accepted');
            } catch (InvalidArgumentException) {
                self::assertStringContainsString('/telemetry', $this->engine->collector($a));
            }
        }
    }

    public function testProxyRangesAndRateIdentity(): void
    {
        $this->setupStorage(['mode' => 'rate_limit', 'limit' => 1]);
        $this->engine->analyze(new RequestContext('2001:0db8:0:0:0:0:0:1', forwarded:'1.2.3.4'), false, 100);
        $a = $this->engine->analyze(new RequestContext('2001:db8::1', forwarded:'1.2.3.5'), true, 101);
        self::assertSame('rate_limit', $a->result['decision']);
        self::assertNull($a->challenge);
        $this->expectException(InvalidArgumentException::class);
        new Config(['trusted_proxies' => ['0.0.0.0/0']]);
    }

    public function testRejectionOfMalformedModelRowsAndUnexpectedKeys(): void
    {
        $m = new Model(str_repeat('b', 32), new LogisticRegression(22), ['mean' => array_fill(0, 11, 0), 'scale' => array_fill(0, 11, 1)], []);
        $json = json_decode($m->serialize(), true);
        foreach ([['weights' => [['invalid']]], ['weights' => ['invalid']], ['unknown' => true], ['weights' => [array_fill(0, 129, [])]]] as $bad) {
            try {
                Model::restore(json_encode($bad + $json));
                self::fail('Malformed model loaded');
            } catch (InvalidArgumentException) {
                self::assertSame($m->id, Model::restore($m->serialize())->id);
            }
        }
    }

    public function testPendingLabelIsAtomic(): void
    {
        $this->setupStorage();
        $a = $this->engine->analyze($this->request(), false, 100);
        $sets = new Datasets($this->db);

        try {
            $sets->label(hash('sha256', $a->session), 'bot');
            self::fail('Pending labeled');
        } catch (InvalidArgumentException) {
            self::assertSame('unknown', $this->db->query('SELECT label FROM @sessions')[0]['label']);
            self::assertSame([], $this->db->query('SELECT * FROM @samples'));
        }
    }

    public function testNewerSubmissionCannotBeOverwrittenByOlderChallenge(): void
    {
        $this->setupStorage();
        $first = $this->engine->analyze($this->request(), true, 100);
        $r = $this->request('/telemetry', $first->session);
        $second = $this->engine->analyze($this->request('/', $first->session), true, 101);
        $payload = fn ($challenge, $ua) => json_encode($challenge + ['data' => ['browser' => ['ua' => $ua]]]);
        $this->engine->submit($r, $payload($second->challenge, 'new'), true, 102);

        try {
            $this->engine->submit($r, $payload($first->challenge, 'old'), true, 103);
            self::fail('Superseded challenge accepted');
        } catch (InvalidArgumentException $e) {
            self::assertSame('Superseded challenge', $e->getMessage());
            self::assertStringContainsString('new', $this->db->query('SELECT telemetry FROM @sessions')[0]['telemetry']);
        }
    }

    public function testStorageRejectsInvalidIdentifiersEvenWithoutConfig(): void
    {
        $this->setupStorage();
        $settings = $this->engine->config['storage'];
        $settings['prefix'] = 'invalid prefix';
        $this->expectException(InvalidArgumentException::class);
        new Database($settings);
    }

    public function testDatabaseCannotBePlacedInPublicRoot(): void
    {
        $settings = (new Config(['storage' => ['dsn' => 'sqlite:public/fixture.sqlite']], false))->values['storage'];
        $this->expectException(InvalidArgumentException::class);
        new Database($settings);
    }
}
