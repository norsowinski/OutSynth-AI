<?php

declare(strict_types=1);

namespace OutSynth\MachineLearning;

use OutSynth\Contracts\Storage;
use InvalidArgumentException;

final readonly class Datasets
{
    public function __construct(private Storage $db)
    {
    }

    public static function name(string $name): string
    {
        if (!preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $name)) {
            throw new InvalidArgumentException('Invalid dataset name');
        }

        return $name;
    }

    public static function validate(array $set): void
    {
        if (!in_array($set['version'] ?? null, [1, 2], true) || !is_string($set['source'] ?? null) || !trim($set['source']) || strlen($set['source']) > 128 || !is_array($set['samples'] ?? null) || !array_is_list($set['samples']) || count($set['samples']) > 10000 || !$set['samples']) {
            throw new InvalidArgumentException('Invalid dataset');
        }
        $ids = [];
        foreach ($set['samples'] as $s) {
            if (!is_array($s) || array_diff_key($s, array_flip(['id', 'group', 'label', 'x'])) || !is_string($s['id'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $s['id']) || isset($ids[$s['id']]) || !is_string($s['group'] ?? null) || !preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $s['group']) || !in_array($s['label'] ?? null, ['human', 'bot', 'legitimate', 'unknown'], true)) {
                throw new InvalidArgumentException('Invalid or duplicate sample');
            }
            $ids[$s['id']] = true;
            Features::validate($s['x'], $set['version']);
        }
    }

    public function import(string $name, array $set): void
    {
        self::name($name);
        self::validate($set);
        if (strtolower($name) === 'reviewed') {
            throw new InvalidArgumentException('Reserved for reviewed sessions');
        }
        $this->db->transaction(function () use ($name, $set) {
            $this->db->execute('UPDATE @settings SET id=1 WHERE id=1');
            $existing = $this->db->query('SELECT body FROM @samples WHERE dataset=? LIMIT 1', [$name])[0]['body'] ?? null;
            $first = $existing ? json_decode($existing, true, 8, JSON_THROW_ON_ERROR) : null;
            if ($first && ($first['source'] !== $set['source'] || count($first['x']) !== count(Features::names($set['version'])))) {
                throw new InvalidArgumentException('Dataset provenance or schema mismatch');
            }
            $count = (int) $this->db->query('SELECT COUNT(*) AS n FROM @samples WHERE dataset=?', [$name])[0]['n'];
            if ($count + count($set['samples']) > 10000) {
                throw new InvalidArgumentException('Dataset limit exceeded');
            }
            foreach ($set['samples'] as $sample) {
                $this->db->execute('INSERT INTO @samples VALUES (?,?,?,?)', [$sample['id'], $name, time(), json_encode($sample + ['source' => $set['source']], JSON_THROW_ON_ERROR)]);
            }
            $this->db->audit('dataset.import', $name);
        });
    }

    public function export(string $name): array
    {
        $samples = [];
        $sources = [];
        foreach ($this->db->query('SELECT body FROM @samples WHERE dataset=? ORDER BY id LIMIT 10001', [self::name($name)]) as $row) {
            $s = json_decode($row['body'], true, 8, JSON_THROW_ON_ERROR);
            $sources[$s['source']] = true;
            unset($s['source']);
            $samples[] = $s;
        }
        $version = in_array(count(Features::SESSION_NAMES), array_map('count', array_column($samples, 'x')), true) ? 2 : 1;
        if ($name === 'reviewed' && $version === 2) {
            // Older reviews lack history. Preserve missingness rather than
            // introducing an artificial zero rate or a synthetic navigation.
            foreach ($samples as $i => $sample) {
                if (count($sample['x']) === count(Features::NAMES)) {
                    $samples[$i]['x'] = [...$sample['x'], ...Features::session(null)];
                }
            }
        }
        $set = ['version' => $version, 'source' => count($sources) === 1 ? (string) array_key_first($sources) : 'mixed', 'samples' => $samples];
        self::validate($set);

        return $set;
    }

    public function label(string $sid, string $label): void
    {
        if (!in_array($label, ['human', 'bot', 'legitimate', 'unknown'], true) || !preg_match('/^[a-f0-9]{64}$/D', $sid)) {
            throw new InvalidArgumentException('Invalid label');
        }
        $row = $this->db->query('SELECT fingerprint FROM @sessions WHERE id=?', [$sid])[0] ?? throw new InvalidArgumentException('Missing session');
        $sample = null;
        if (in_array($label, ['bot', 'human'], true)) {
            $request = $this->db->query('SELECT assessment FROM @requests WHERE sid=? ORDER BY at_time DESC,recorded DESC LIMIT 1', [$sid])[0] ?? throw new InvalidArgumentException('Missing assessment');
            $a = json_decode($request['assessment'], true, 12, JSON_THROW_ON_ERROR);
            if ($a['pending']) {
                throw new InvalidArgumentException('Pending assessment');
            }
            $x = array_map(fn ($id) => $a['detectors'][$id]['status'] === 'success' ? min(1000, $a['detectors'][$id]['value']) : null, Features::NAMES);
            if (array_key_exists('session', $a)) {
                $x = [...$x, ...Features::session($a['session'])];
            }
            $sample = ['id' => $sid, 'group' => $row['fingerprint'] ?? $sid, 'label' => $label, 'x' => $x, 'source' => 'operator'];
        }
        $this->db->execute('UPDATE @sessions SET label=? WHERE id=?', [$label, $sid]);
        $this->db->execute('DELETE FROM @samples WHERE id=? AND dataset=?', [$sid, 'reviewed']);
        if ($sample !== null) {
            $this->db->execute('INSERT INTO @samples VALUES (?,?,?,?)', [$sid, 'reviewed', time(), json_encode($sample, JSON_THROW_ON_ERROR)]);
        }
        $this->db->audit('label.' . $label, $sid);
    }

    public static function split(array $set, int $seed): array
    {
        self::validate($set);
        $parts = [[], [], []];
        foreach ($set['samples'] as $s) {
            if (!in_array($s['label'], ['human', 'bot'], true)) {
                continue;
            }
            $bucket = hexdec(substr(hash('sha256', $seed . ':' . $s['group']), 0, 8)) % 100;
            $parts[$bucket < 70 ? 0 : ($bucket < 85 ? 1 : 2)][] = ['x' => $s['x'], 'y' => (int) ($s['label'] === 'bot')];
        }
        foreach ($parts as $part) {
            if (count(array_unique(array_column($part, 'y'))) < 2) {
                throw new InvalidArgumentException('Each split requires both classes');
            }
        }

        return $parts;
    }
}
