<?php

declare(strict_types=1);

namespace OutSynth\MachineLearning;

use OutSynth\Contracts\Storage;
use RuntimeException;

final readonly class Models
{
    public function __construct(private Storage $db)
    {
    }

    public function train(string $dataset, array $settings = [], ?callable $progress = null, ?string $jobId = null): Model
    {
        $model = $this->fit($dataset, $settings, $progress);
        $this->db->transaction(function () use ($model, $jobId) {
            if ($jobId !== null && $this->db->execute("UPDATE @jobs SET status='done',progress=? WHERE id=? AND status='running'", [$model->id, $jobId]) !== 1) {
                throw new RuntimeException('Training cancelled');
            }
            $this->save($model, self::qualified($model));
        });

        return $model;
    }

    private function fit(string $dataset, array $settings, ?callable $progress): Model
    {
        $o = $settings + ['type' => 'neural_network', 'hidden' => [64, 32, 16], 'seed' => 42, 'activation' => 'relu', 'epochs' => 40, 'batch' => 32, 'rate' => .01, 'l2' => .0001, 'patience' => 8, 'optimizer' => 'adam', 'balance' => true];
        if (array_diff_key($settings, $o) || !in_array($o['type'], ['logistic', 'neural_network'], true) || !is_int($o['seed'])) {
            throw new \InvalidArgumentException('Invalid training parameters');
        }
        $set = (new Datasets($this->db))->export($dataset);
        [$train,$val,$test] = Datasets::split($set, $o['seed']);
        $params = Features::fit($train, $set['version']);
        $transform = fn ($set) => array_map(fn ($s) => ['x' => Features::transform($s['x'], $params), 'y' => $s['y']], $set);
        $n = count($params['mean']) * 2;
        $net = $o['type'] === 'logistic' ? new LogisticRegression($n, $o['seed']) : new NeuralNetwork($n, $o['hidden'], $o['activation'], $o['seed']);
        $history = $net->train($transform($train), $transform($val), $o, $progress);
        $id = bin2hex(random_bytes(16));
        $model = new Model($id, $net, $params, []);
        $metrics = $model->evaluate($test);
        $metadata = ['created' => time(), 'dataset' => $dataset, 'source' => $set['source'], 'digest' => hash('sha256', json_encode($set, JSON_THROW_ON_ERROR)), 'settings' => $o, 'counts' => [count($train), count($val), count($test)], 'history' => $history, 'validation' => $model->evaluate($val), 'test' => $metrics];

        return new Model($id, $net, $params, $metadata);
    }

    private static function qualified(Model $model): bool
    {
        // The held-out test set is for reporting only. Model selection uses validation.
        return $model->metadata['validation']['roc_auc'] > .5 && min(array_column($model->metadata['history'], 'validation')) < log(2);
    }

    public function import(string $json): string
    {
        // Imported metrics are claims until an operator reproduces training locally.
        $model = Model::restore($json);
        $this->save(new Model($model->id, $model->network, $model->preprocessing, ['quarantined' => true] + $model->metadata), false);

        return $model->id;
    }

    public function validateImport(string $id, ?string $dataset = null): void
    {
        $imported = $this->get($id);
        if ($this->db->query('SELECT id FROM @models WHERE id=? AND validated=1', [$id])) {
            throw new \InvalidArgumentException('Model is already validated');
        }
        $meta = $imported->metadata;
        $dataset ??= $meta['dataset'] ?? null;
        if (!is_string($dataset) || !is_array($meta['settings'] ?? null) || !is_string($meta['digest'] ?? null)) {
            throw new \InvalidArgumentException('Missing reproducible training metadata');
        }
        $set = (new Datasets($this->db))->export($dataset);
        if (!hash_equals($meta['digest'], hash('sha256', json_encode($set, JSON_THROW_ON_ERROR)))) {
            throw new \InvalidArgumentException('Training dataset digest mismatch');
        }
        unset($set);
        $local = $this->fit($dataset, $meta['settings'], null);
        // Compare the entire inference artifact, including ordered features,
        // preprocessing and activation. Discard all imported evaluation claims.
        $expected = new Model($id, $local->network, $local->preprocessing, $local->metadata);
        $candidate = new Model($id, $imported->network, $imported->preprocessing, $local->metadata);
        $body = $expected->serialize();
        if (!self::qualified($local) || !hash_equals($meta['digest'], $local->metadata['digest']) || !hash_equals($body, $candidate->serialize())) {
            throw new \InvalidArgumentException('Local training did not reproduce a validated model');
        }
        $this->db->transaction(function () use ($id, $body, $imported) {
            // Training runs outside the transaction. Only replace the same
            // quarantined artifact that was checked before the replay.
            if ($this->db->execute('UPDATE @models SET body=?,checksum=?,validated=1 WHERE id=? AND validated=0 AND checksum=?', [
                $body, hash('sha256', $body), $id, hash('sha256', $imported->serialize()),
            ]) !== 1) {
                throw new RuntimeException('Model is already validated or changed during verification');
            }
            $this->db->audit('model.validated', $id);
        });
    }

    private function save(Model $model, bool $validated): void
    {
        $body = $model->serialize();
        Model::restore($body);
        $this->db->execute('INSERT INTO @models VALUES (?,?,?,?,?)', [$model->id, time(), $body, hash('sha256', $body), (int) $validated]);
        $this->db->audit('model.saved', $model->id);
    }

    public function get(string $id, bool $validated = false): Model
    {
        $row = $this->db->query('SELECT * FROM @models WHERE id=?', [$id])[0] ?? throw new RuntimeException('Unknown model');
        if (($validated && !$row['validated']) || !hash_equals($row['checksum'], hash('sha256', $row['body']))) {
            throw new RuntimeException('Unvalidated or corrupted model');
        }
        $model = Model::restore($row['body']);
        if ($id !== $model->id) {
            throw new RuntimeException('Invalid model identifier');
        }
        if ($validated && (empty($model->metadata['history']) || !is_array($model->metadata['validation'] ?? null)
            || ($model->metadata['validation']['roc_auc'] ?? 0) <= .5
            || !isset($model->metadata['settings'], $model->metadata['digest'], $model->metadata['counts']))) {
            throw new RuntimeException('Missing local training evidence');
        }

        return $model;
    }

    public function active(): ?Model
    {
        $id = $this->db->query('SELECT current_id FROM @active_model WHERE id=1')[0]['current_id'] ?? null;

        return $id ? $this->get($id, true) : null;
    }

    public function evaluateIndependent(string $id, string $dataset): array
    {
        $model = $this->get($id, true);
        $sets = new Datasets($this->db);
        $training = $sets->export($model->metadata['dataset']);
        if (!hash_equals($model->metadata['digest'], hash('sha256', json_encode($training, JSON_THROW_ON_ERROR)))) {
            throw new RuntimeException('Original training dataset changed');
        }
        $groups = array_fill_keys(array_column($training['samples'], 'group'), true);
        $rows = [];
        $test = $sets->export($dataset);
        if ($test['version'] !== $model->schema()) {
            throw new \InvalidArgumentException('Evaluation feature schema mismatch');
        }
        foreach ($test['samples'] as $s) {
            if (isset($groups[$s['group']])) {
                throw new \InvalidArgumentException('Evaluation overlaps the training dataset');
            }
            if (in_array($s['label'], ['human', 'bot'], true)) {
                $rows[] = ['x' => $s['x'], 'y' => (int) ($s['label'] === 'bot')];
            }
        }

        return $model->evaluate($rows);
    }

    public function promote(?string $id, bool $rollback = false): void
    {
        $this->db->transaction(function () use ($id, $rollback) {
            $this->db->execute('UPDATE @active_model SET id=1 WHERE id=1');
            $current = $this->db->query('SELECT * FROM @active_model WHERE id=1')[0] ?? [];
            if ($rollback) {
                $id = $current['previous_id'] ?? throw new RuntimeException('No previous model');
            }
            if ($id !== null) {
                $this->get($id, true);
            }
            if (($current['current_id'] ?? null) === $id) {
                return;
            }
            if ($current) {
                $this->db->execute('UPDATE @active_model SET current_id=?,previous_id=? WHERE id=1', [$id, $current['current_id']]);
            } else {
                $this->db->execute('INSERT INTO @active_model VALUES (1,?,?)', [$id, null]);
            }
            $this->db->audit('model.activation', $id ?? 'disabled');
        });
    }

    public function queue(string $dataset, array $settings): string
    {
        if (strlen(json_encode($settings, JSON_THROW_ON_ERROR)) > 4096) {
            throw new \InvalidArgumentException('Training settings too large');
        }
        $id = bin2hex(random_bytes(16));
        $this->db->execute('INSERT INTO @jobs VALUES (?,?,?,?,?)', [$id, time(), 'queued', json_encode([Datasets::name($dataset), $settings], JSON_THROW_ON_ERROR), '{}']);

        return $id;
    }

    public function run(string $id): Model
    {
        $job = $this->db->query('SELECT settings FROM @jobs WHERE id=?', [$id])[0] ?? throw new RuntimeException('Missing job');
        if ($this->db->execute("UPDATE @jobs SET status='running' WHERE id=? AND status='queued'", [$id]) !== 1) {
            throw new RuntimeException('Job unavailable');
        }

        try {
            [$name,$options] = json_decode($job['settings'], true, 8, JSON_THROW_ON_ERROR);
            $model = $this->train($name, $options, function ($stats) use ($id) {
                if ($this->db->execute("UPDATE @jobs SET progress=? WHERE id=? AND status='running'", [json_encode($stats, JSON_THROW_ON_ERROR), $id]) !== 1) {
                    throw new RuntimeException('Training cancelled');
                }
            }, $id);

            return $model;
        } catch (\Throwable $e) {
            $this->db->execute("UPDATE @jobs SET status='failed' WHERE id=? AND status='running'", [$id]);

            throw $e;
        }
    }
}
