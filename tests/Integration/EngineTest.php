<?php

declare(strict_types=1);

namespace OutSynth\Tests;

use PHPUnit\Framework\TestCase;
use OutSynth\Config;
use OutSynth\Engine;
use OutSynth\Storage\Database;
use OutSynth\Http\RequestContext;
use OutSynth\Hardware\References;
use OutSynth\Administration\Admin;
use OutSynth\MachineLearning\Datasets;
use OutSynth\MachineLearning\Models;
use OutSynth\MachineLearning\Model;
use OutSynth\Simulation\Traffic;
use OutSynth\Contracts\Detector;
use OutSynth\Contracts\Signal;
use OutSynth\Contracts\PolicyHandler;
use InvalidArgumentException;

final class EngineTest extends TestCase
{
    private Database $db;
    private Engine $engine;

    private function setupEngine(array $options = []): void
    {
        $config = new Config($options + ['storage' => ['dsn' => 'sqlite::memory:']], false);
        $this->db = new Database($config->values['storage']);
        $this->db->migrate();
        $this->db->migrate();
        $this->engine = new Engine($config, $this->db);
    }

    private function request(string $token = ''): RequestContext
    {
        return new RequestContext('192.0.2.1', agent:'Windows', session:$token);
    }

    private function submit(int $now = 100): array
    {
        $a = $this->engine->analyze($this->request(), true, $now);
        $r = $this->request($a->session);
        $payload = json_encode($a->challenge + ['data' => ['browser' => ['webdriver' => true, 'ua' => 'Windows', 'plugins' => ['test']], 'gpu' => ['version' => 1, 'hash' => str_repeat('a', 64), 'renderer' => 'SwiftShader']]]);
        $result = $this->engine->submit($r, $payload, true, $now + 1);

        return [$r, $payload, $result];
    }

    public function testChallengeLifecycle(): void
    {
        $this->setupEngine();
        $first = $this->engine->analyze($this->request());
        self::assertTrue($first->pending());
        self::assertNull($first->challenge);
        self::assertFalse($first->requiresBlocking());
        [$r,$payload,$result] = $this->submit();
        self::assertFalse($result->pending());
        self::assertTrue($result->result['fallback']);
        self::assertTrue($result->result['detectors']['gpu']['outcome']);
        self::assertTrue($result->result['detectors']['automation']['outcome']);
        $row = $this->db->query('SELECT * FROM @sessions WHERE id=?', [hash('sha256', $r->session)])[0];
        self::assertStringNotContainsString('plugins', $row['telemetry']);
        self::assertNotSame($r->session, $row['id']);
        $this->engine->withdraw($r->session);
        self::assertNull($this->db->query('SELECT telemetry FROM @sessions WHERE id=?', [$row['id']])[0]['telemetry']);
        $this->expectException(InvalidArgumentException::class);
        $this->engine->submit($r, $payload, true, 103);
    }

    public function testExpiredWrongSessionAndReplay(): void
    {
        $this->setupEngine();
        $a = $this->engine->analyze($this->request(), true, 100);
        $body = json_encode($a->challenge + ['data' => ['browser' => ['webdriver' => false]]]);
        foreach ([['bad', 101, true], [$a->session, 190, true], [$a->session, 99, true], [$a->session, 101, false]] as [$token,$now,$consent]) {
            try {
                $this->engine->submit($this->request($token), $body, $consent, $now);
                self::fail('Invalid challenge accepted');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        $this->engine->submit($this->request($a->session), $body, true, 101);
        $this->expectException(InvalidArgumentException::class);
        $this->engine->submit($this->request($a->session), $body, true, 102);
    }

    public function testRateLimitAndRetention(): void
    {
        $this->setupEngine(['mode' => 'rate_limit', 'limit' => 1]);
        $this->engine->analyze($this->request(), false, 100);
        $a = $this->engine->analyze($this->request(), false, 101);
        self::assertSame('rate_limit', $a->result['decision']);
        self::assertTrue($a->requiresBlocking());
        self::assertGreaterThan(0, $this->db->cleanup(4000000));
        self::assertSame([], $this->db->query('SELECT * FROM @requests'));
    }

    public function testCustomRules(): void
    {
        $this->setupEngine(['mode' => 'custom', 'scoring' => ['coverage' => 0, 'high' => 1, 'medium' => 0]]);
        $this->engine->registerDetector('browser', new class () implements Detector {
            public function detect(array $context): Signal
            {
                return new Signal(2, 'Test');
            }
        });
        $this->engine->registerPolicy(new class () implements PolicyHandler {
            public function decide(array $result): string
            {
                return 'block';
            }
        });
        [,,$a] = $this->submit();
        self::assertSame('block', $a->result['decision']);
        self::assertSame('Test', $a->result['detectors']['browser']['explanation']);
    }

    public function testNetworkAndHardware(): void
    {
        $this->setupEngine();
        $refs = new References($this->db);
        $refs->save('network', ['version' => 1, 'source' => 'synthetic', 'profiles' => [['range' => '192.0.2.0/24', 'type' => 'hosting', 'expires' => 100]]]);
        self::assertSame('hosting', $refs->network('192.0.2.1', 99));
        self::assertSame('unknown', $refs->network('192.0.2.1', 100));
        $set = ['version' => 1, 'source' => 'synthetic', 'profiles' => []];
        foreach (['Intel Core', 'AMD Ryzen', 'Intel Xeon', 'AMD EPYC', 'Apple Silicon', 'Mobile ARM', 'Server ARM', 'VM'] as $family) {
            $set['profiles'][] = compact('family') + ['samples' => 20, 'verified' => true, 'provenance' => 'synthetic', 'median' => 1, 'mad' => .2, 'benchmark' => 1];
        }
        self::assertEquals($set, References::fromCsv(References::csv($set)));
        $refs->save('hardware', $set);
        $cpu = ['version' => 1, 'median' => 1];
        self::assertSame('insufficient', $refs->compare($cpu)['status']);
        self::assertSame('overlap', $refs->compare($cpu, true)['status']);
        self::assertSame('out_of_distribution', $refs->compare(['version' => 1, 'median' => 10], true)['status']);
    }

    public function testAdminLogin(): void
    {
        $this->setupEngine();
        $admin = new Admin($this->db);
        $password = bin2hex(random_bytes(24));
        $admin->create('test', $password);
        self::assertFalse($admin->login('test', 'wrong', '::1'));
        self::assertTrue($admin->login('test', $password, '::1'));
        for ($i = 0; $i < 6; $i++) {
            $admin->login('wrong', 'wrong', '::1');
        }
        self::assertFalse($admin->login('test', $password, '::1'));
    }

    public function testTrainingAndModelLifecycle(): void
    {
        $this->setupEngine();
        $sets = new Datasets($this->db);
        $models = new Models($this->db);
        $data = Traffic::run($this->engine->config, 300, 42)['dataset'];
        $sets->import('test', $data);
        $set = $sets->export('test');
        self::assertCount(300, $set['samples']);
        $parts = Datasets::split($set, 42);
        self::assertLessThan(300, count(array_merge(...$parts)));
        $job = $models->queue('test', ['type' => 'logistic', 'epochs' => 25]);
        $a = $models->run($job);
        $b = $models->train('test', ['hidden' => [8], 'epochs' => 30]);
        $x = $parts[2][0]['x'];
        self::assertEqualsWithDelta($a->predict($x), Model::restore($a->serialize())->predict($x), 1e-12);
        $models->promote($a->id);
        $models->promote($b->id);
        $models->promote(null, true);
        self::assertSame($a->id, $models->active()->id);
        [$request,,$assessment] = $this->submit();
        self::assertFalse($assessment->result['fallback']);
        self::assertSame($a->id, $assessment->result['model']);
        $blocked = new Engine(new Config(['mode' => 'block', 'storage' => ['dsn' => 'sqlite::memory:']], false), $this->db);
        $decision = $blocked->analyze($this->request(), true);
        self::assertNull($decision->result['model']);
        self::assertNull($decision->result['ai']);
        self::assertSame('monitor', $decision->result['decision']);
        $sets->label(hash('sha256', $request->session), 'bot');
        self::assertCount(1, $sets->export('reviewed')['samples']);
        $this->db->execute('UPDATE @models SET body=? WHERE id=?', ['{}', $a->id]);
        self::assertTrue($this->engine->analyze($request, true, 105)->result['fallback']);
        $models->promote(null);
        self::assertNull($models->active());
    }

    public function testImportedModelRequiresReproductionAndExplicitActivation(): void
    {
        $this->setupEngine();
        $set = Traffic::run($this->engine->config, 300, 42)['dataset'];
        (new Datasets($this->db))->import('origin', $set);
        $original = (new Models($this->db))->train('origin', ['type' => 'logistic', 'epochs' => 12]);
        $this->setupEngine();
        $sets = new Datasets($this->db);
        $sets->import('local', $set);
        $sets->import('other', Traffic::run($this->engine->config, 100, 4404)['dataset']);
        $models = new Models($this->db);
        $file = json_decode($original->serialize(), true, 16, JSON_THROW_ON_ERROR);
        $file['metadata']['test']['roc_auc'] = 1;
        $id = $models->import(json_encode($file, JSON_THROW_ON_ERROR));
        self::assertSame($original->id, $id);

        try {
            $models->promote($id);
            self::fail('Imported claims bypassed local validation');
        } catch (\RuntimeException) {
            self::assertNull($models->active());
        }

        try {
            $models->validateImport($id, 'other');
            self::fail('Accepted unrelated training data');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('digest', $e->getMessage());
        }
        $models->validateImport($id, 'local');
        self::assertNull($models->active());
        $restored = $models->get($id, true);
        self::assertSame('local', $restored->metadata['dataset']);
        self::assertSame($original->metadata['test']['roc_auc'], $restored->metadata['test']['roc_auc']);
        self::assertGreaterThan(.5, $models->evaluateIndependent($id, 'other')['roc_auc']);
        $models->promote($id);
        self::assertSame($id, $this->engine->analyze($this->request())->result['model']);

        $file['id'] = str_repeat('c', 32);
        $file['weights'][0][0][0] += 1;
        $changed = $models->import(json_encode($file, JSON_THROW_ON_ERROR));

        try {
            $models->validateImport($changed, 'local');
            self::fail('Accepted substituted weights');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('reproduce', $e->getMessage());
        }
        self::assertSame($id, $models->active()->id);
        $this->expectException(\RuntimeException::class);
        $models->promote($changed);
    }

    public function testUntrustedModelRejected(): void
    {
        $this->setupEngine();
        $models = new Models($this->db);
        $model = new Model(str_repeat('f', 32), new \OutSynth\MachineLearning\LogisticRegression(22), ['mean' => array_fill(0, 11, 0), 'scale' => array_fill(0, 11, 1)], []);
        $models->import($model->serialize());
        $this->expectException(\RuntimeException::class);
        $models->promote($model->id);
    }

    public function testCancellationDuringTrainingPreventsPublication(): void
    {
        $this->setupEngine();
        $sets = new Datasets($this->db);
        $sets->import('test', Traffic::run($this->engine->config, 300, 42)['dataset']);
        $models = new Models($this->db);
        $job = $models->queue('test', ['type' => 'logistic', 'epochs' => 25]);
        // An SQLite trigger models an operator cancelling between two progress
        // writes without relying on process timing or a sleep.
        $this->db->execute("CREATE TRIGGER cancel_job AFTER UPDATE OF progress ON @jobs
            WHEN NEW.status='running' BEGIN UPDATE @jobs SET status='cancelled' WHERE id=NEW.id; END");

        try {
            $models->run($job);
            self::fail('Cancelled training returned a model');
        } catch (\RuntimeException $error) {
            self::assertSame('Training cancelled', $error->getMessage());
        }
        self::assertSame('cancelled', $this->db->query('SELECT status FROM @jobs WHERE id=?', [$job])[0]['status']);
        self::assertSame([], $this->db->query('SELECT id FROM @models'));
        self::assertNull($models->active());
    }

    public function testSessionFeatureVersionRoundTripAndIsolation(): void
    {
        $this->setupEngine();
        $sets = new Datasets($this->db);
        $models = new Models($this->db);
        $legacy = Traffic::run($this->engine->config, 300, 42)['dataset'];
        $dataset = $legacy;
        $dataset['version'] = 2;
        foreach ($dataset['samples'] as $i => $sample) {
            $dataset['samples'][$i]['x'] = [...$sample['x'], ...\OutSynth\MachineLearning\Features::session(null)];
        }
        $sets->import('history', $dataset);
        self::assertSame(2, $sets->export('history')['version']);
        $model = $models->train('history', ['type' => 'logistic', 'epochs' => 12]);
        self::assertSame(32, $model->network->inputs);
        self::assertSame(2, Model::restore($model->serialize())->schema());
        $models->promote($model->id);
        [$request, , $assessment] = $this->submit();
        self::assertSame($model->id, $assessment->result['model']);
        $trial = \OutSynth\Simulation\Comparison::trial($this->engine->config, $this->db, 100, 3303);
        self::assertSame(['rules', 'active', 'hybrid_active'], array_keys($trial['metrics']));
        self::assertSame(15, $trial['metrics']['hybrid_active']['operating']['abstained']);
        self::assertSame(0, $trial['metrics']['active']['operating']['abstained']);
        self::assertSame('synthetic/v2', $trial['source']);

        try {
            \OutSynth\Simulation\Comparison::trial($this->engine->config, $this->db, 100, 42);
            self::fail('Overlapping groups accepted');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('Overlapping', $e->getMessage());
        }
        $sets->label(hash('sha256', $request->session), 'human');
        $review = $sets->export('reviewed');
        self::assertSame(2, $review['version']);
        self::assertSame([1, null, null, null, 0], array_slice($review['samples'][0]['x'], -5));
        $legacy['version'] = 2;
        $this->expectException(InvalidArgumentException::class);
        Datasets::validate($legacy);
    }

    public function testSessionEvidenceAndEnforcementBoundaries(): void
    {
        $this->setupEngine(['mode' => 'block', 'evidence_seconds' => 30, 'scoring' => ['coverage' => 0, 'medium' => 0, 'high' => 1]]);
        [$r, $payload, $first] = $this->submit();
        self::assertSame('high', $first->result['category']);
        self::assertSame('monitor', $first->result['decision']);
        for ($i = 1; $i <= 9; $i++) {
            $a = $this->engine->analyze(new RequestContext($r->ip, $i % 2 ? '/one' : '/two', agent: 'Windows', session: $r->session), true, 100 + 2 * $i);
        }
        self::assertSame(2, $a->result['session']['cycle']);
        self::assertTrue($a->result['session']['persistent']);
        self::assertSame('block', $a->result['decision']);
        self::assertStringNotContainsString('/one', json_encode($a->result['session']));
        $later = $this->engine->analyze($r, true, 150);
        self::assertSame(0, $later->result['session']['requests']);
        self::assertSame('monitor', $later->result['decision']);
        for ($i = 0; $i < 3; $i++) {
            try {
                $this->engine->submit($r, $payload, true, 151);
                self::fail('Replay accepted');
            } catch (InvalidArgumentException $e) {
                self::assertSame('Invalid challenge', $e->getMessage());
            }
        }
        self::assertSame(3, $this->engine->analyze($r, true, 152)->result['session']['protocol_failures']);
        $this->engine->withdraw($r->session);
        self::assertSame(0, $this->engine->analyze($r, false, 153)->result['session']['protocol_failures']);
    }

    public function testStaleMeasurementsAndRedactedFingerprints(): void
    {
        $this->setupEngine(['refresh_seconds' => 60, 'challenge_seconds' => 30]);
        [$r, $payload] = $this->submit();
        $refresh = $this->engine->analyze($r, true, 161);
        $data = json_decode($payload, true)['data'];
        $data['browser']['plugins'] = ['different'];
        $next = $this->engine->submit($r, json_encode($refresh->challenge + ['data' => $data]), true, 162);
        self::assertFalse($next->result['detectors']['fingerprint']['outcome']);
        $expired = $this->engine->analyze($r, true, 253);
        self::assertTrue($expired->pending());
        self::assertFalse($expired->result['detectors']['gpu']['outcome']);
        self::assertNotNull($expired->challenge);
    }

    public function testHardwareAloneCannotBlockAndDisabledHistoryIsAbsent(): void
    {
        $this->setupEngine(['mode' => 'block', 'storage' => ['dsn' => 'sqlite::memory:', 'logging' => false], 'scoring' => ['coverage' => 0, 'medium' => 0, 'high' => 1]]);
        $first = $this->engine->analyze($this->request(), true, 100);
        $data = ['gpu' => ['version' => 1, 'hash' => str_repeat('b', 64), 'renderer' => 'SwiftShader']];
        $a = $this->engine->submit($this->request($first->session), json_encode($first->challenge + ['data' => $data]), true, 101);
        self::assertSame('high', $a->result['category']);
        self::assertSame('monitor', $a->result['decision']);
        self::assertNull($a->result['session']);
        self::assertSame([], $this->db->query('SELECT * FROM @requests'));
    }

    public function testRevocationBeforeFirstSubmissionCancelsPendingChallenge(): void
    {
        $this->setupEngine();
        $first = $this->engine->analyze($this->request(), true, 100);
        $r = $this->request($first->session);
        $payload = json_encode($first->challenge + ['data' => ['browser' => ['webdriver' => false]]]);
        $this->engine->analyze($r, false, 101);
        self::assertSame([], $this->db->query('SELECT * FROM @challenges'));

        try {
            $this->engine->submit($r, $payload, true, 102);
            self::fail('Revoked challenge was accepted');
        } catch (InvalidArgumentException $e) {
            self::assertSame('Invalid challenge', $e->getMessage());
        }
        self::assertSame(0, $this->engine->analyze($r, false, 103)->result['session']['protocol_failures']);
    }

    public function testRegularRequestCadenceNeedsRepeatedObservations(): void
    {
        $this->setupEngine();
        $first = $this->engine->analyze($this->request(), false, 100);
        for ($i = 1; $i <= 8; $i++) {
            $a = $this->engine->analyze($this->request($first->session), false, 100 + 2 * $i);
            self::assertFalse($a->result['detectors']['behavior']['outcome']);
        }
        $regular = $this->engine->analyze($this->request($first->session), false, 118);
        self::assertTrue($regular->result['detectors']['behavior']['outcome']);
        self::assertSame('monitor', $regular->result['decision']);
        $this->engine->analyze($this->request($first->session), false, 124);
        $irregular = $this->engine->analyze($this->request($first->session), false, 127);
        self::assertFalse($irregular->result['detectors']['behavior']['outcome']);
    }
}
