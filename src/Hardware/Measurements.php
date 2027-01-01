<?php

declare(strict_types=1);

namespace OutSynth\Hardware;

use InvalidArgumentException;
use OutSynth\Contracts\Storage;
use OutSynth\Http\Telemetry;

final readonly class Measurements
{
    public function __construct(private Storage $db, private array $config)
    {
    }

    private function validate(array $record): void
    {
        if (array_diff_key($record, array_flip(['version', 'source', 'id', 'verified', 'manual', 'observed', 'quality']))
            || ($record['version'] ?? null) !== 1 || ($record['source'] ?? null) !== 'voluntary-lab'
            || ($record['verified'] ?? null) !== false || !is_string($record['id'] ?? null)
            || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $record['id'])
            || !is_array($record['manual'] ?? null) || !is_array($record['observed'] ?? null)) {
            throw new InvalidArgumentException('Invalid lab record');
        }
        $manual = $record['manual'];
        if (array_diff_key($manual, array_flip(['cpu', 'gpu', 'environment']))
            || !in_array($manual['environment'] ?? null, ['physical', 'vm', 'vps', 'unknown'], true)) {
            throw new InvalidArgumentException('Invalid lab environment');
        }
        foreach (['cpu', 'gpu'] as $name) {
            if (!is_string($manual[$name] ?? null) || strlen($manual[$name]) > 384 || preg_match('/[\x00-\x1f\x7f]/', $manual[$name])) {
                throw new InvalidArgumentException('Invalid hardware metadata');
            }
        }
        $data = $record['observed'];
        Telemetry::validateData($data, $this->config, true);
        $allowed = [
            'browser' => ['platform', 'cores', 'memory', 'touch', 'features', 'webdriver'],
            'gpu' => ['version', 'renderer', 'vendor', 'masked', 'api'],
            'canvas' => ['version', 'consistent'],
            // The common telemetry schema already limits CPU fields to workload summaries.
            'cpu' => null,
        ];
        foreach ($data as $key => $values) {
            if (!array_key_exists($key, $allowed) || ($allowed[$key] !== null && array_diff_key($values, array_flip($allowed[$key])))) {
                throw new InvalidArgumentException('Unexpected lab observation');
            }
        }
        if (!isset($data['browser']) || (isset($data['canvas']) && !isset($data['canvas']['consistent']))
            || (isset($data['gpu']) && !in_array($data['gpu']['api'] ?? null, ['webgl', 'webgl2'], true))) {
            throw new InvalidArgumentException('Incomplete lab observation');
        }
        $cpu = $data['cpu'] ?? null;
        $quality = 'insufficient';
        if ($cpu !== null) {
            if (!isset($cpu['median'], $cpu['mad'], $cpu['min'], $cpu['max'], $cpu['p90'], $cpu['samples'], $cpu['wasm'])
                || !in_array($cpu['workers'] ?? null, [0, 1], true)
                || $cpu['p90'] < $cpu['median'] || $cpu['p90'] > $cpu['max']
                || $cpu['mad'] > $cpu['max'] - $cpu['min'] || $cpu['max'] > 1000
                || ($cpu['wasm'] && !isset($cpu['simd']))) {
                throw new InvalidArgumentException('Invalid benchmark summary');
            }
            if ($cpu['median'] > 0) {
                $quality = $cpu['mad'] / $cpu['median'] > .25 ? 'variable' : 'usable';
            }
        }
        if (($record['quality'] ?? null) !== $quality) {
            throw new InvalidArgumentException('Inconsistent quality');
        }
    }

    public function read(): array
    {
        $body = $this->db->query("SELECT body FROM @reference_data WHERE kind='measurements'")[0]['body'] ?? null;

        return $body ? json_decode($body, true, 12, JSON_THROW_ON_ERROR) : ['version' => 1, 'records' => []];
    }

    public function import(array $record): void
    {
        $this->validate($record);
        $this->db->transaction(function () use ($record) {
            // Serialize read-modify-write with other administrative imports.
            $this->db->execute('UPDATE @settings SET id=1 WHERE id=1');
            $set = $this->read();
            if (count($set['records']) >= 1000 || in_array($record['id'], array_column($set['records'], 'id'), true)) {
                throw new InvalidArgumentException('Duplicate measurement or collection limit reached');
            }
            $set['records'][] = $record;
            $json = json_encode($set, JSON_THROW_ON_ERROR);
            if (strlen($json) > $this->config['import_bytes']) {
                throw new InvalidArgumentException('Measurement storage limit reached');
            }
            $this->db->execute("DELETE FROM @reference_data WHERE kind='measurements'");
            $this->db->execute("INSERT INTO @reference_data VALUES ('measurements',?)", [$json]);
            $this->db->audit('hardware.measurement', $record['id']);
        });
    }

    public static function fromCsv(string $csv): array
    {
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, $csv);
        rewind($stream);
        $header = fgetcsv($stream, 0, ',', '"', '');
        $row = fgetcsv($stream, 0, ',', '"', '');
        if ($header !== ['version', 'measurement_json'] || !$row || count($row) !== 2 || $row[0] !== '1' || fgetcsv($stream, 0, ',', '"', '') !== false) {
            throw new InvalidArgumentException('Expected one version 1 measurement');
        }

        return json_decode($row[1], true, 12, JSON_THROW_ON_ERROR);
    }

    public function summary(): array
    {
        $records = $this->read()['records'];
        $counts = ['total' => count($records), 'usable' => 0, 'variable' => 0, 'insufficient' => 0, 'webdriver' => 0, 'verified' => 0];
        foreach ($records as $record) {
            $counts[$record['quality']]++;
            $counts['webdriver'] += (int) ($record['observed']['browser']['webdriver'] ?? false);
        }

        return $counts;
    }
}
