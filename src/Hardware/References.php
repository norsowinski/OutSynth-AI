<?php

declare(strict_types=1);

namespace OutSynth\Hardware;

use OutSynth\Contracts\Storage;
use OutSynth\Http\Network;

final readonly class References
{
    public function __construct(private Storage $db)
    {
    }

    public function read(string $type): array
    {
        $body = $this->db->query('SELECT body FROM @reference_data WHERE kind=?', [$type])[0]['body'] ?? null;

        return $body ? json_decode($body, true, 12, JSON_THROW_ON_ERROR) : ['version' => 1, 'source' => 'local', 'profiles' => []];
    }

    public function save(string $type, array $input): void
    {
        if (!in_array($type, ['network', 'hardware'], true) || !is_int($input['version'] ?? null) || $input['version'] < 1 || !is_string($input['source'] ?? null) || !trim($input['source']) || !is_array($input['profiles'] ?? null) || !array_is_list($input['profiles']) || count($input['profiles']) > 10000) {
            throw new \InvalidArgumentException('Invalid reference collection');
        }
        foreach ($input['profiles'] as $p) {
            if (!is_array($p)) {
                throw new \InvalidArgumentException('Invalid profile');
            }
            if ($type === 'network') {
                if (!is_string($p['range'] ?? null) || !Network::valid($p['range']) || !in_array($p['type'] ?? null, ['hosting', 'datacenter', 'vpn', 'proxy', 'asn'], true) || !is_int($p['expires'] ?? null)) {
                    throw new \InvalidArgumentException('Invalid network');
                }
            } else {
                if (!is_string($p['family'] ?? null) || !trim($p['family']) || strlen($p['family']) > 128 || !is_int($p['benchmark'] ?? null) || $p['benchmark'] < 1 || !is_int($p['samples'] ?? null) || $p['samples'] < 1 || !in_array($p['provenance'] ?? null, ['synthetic', 'measured'], true) || !is_bool($p['verified'] ?? null)
                    || (array_key_exists('wasm', $p) && !is_bool($p['wasm']))
                    || (isset($p['workers']) && !in_array($p['workers'], [0, 1], true))) {
                    throw new \InvalidArgumentException('Invalid hardware');
                }
                foreach (['median', 'mad'] as $key) {
                    if (!(is_float($p[$key] ?? null) || is_int($p[$key] ?? null)) || !($p[$key] >= 0 && $p[$key] <= 100000)) {
                        throw new \InvalidArgumentException('Invalid measurement');
                    }
                }
            }
        }
        $body = json_encode($input, JSON_THROW_ON_ERROR);
        $this->db->transaction(function () use ($type, $body) {
            $this->db->execute('DELETE FROM @reference_data WHERE kind=?', [$type]);
            $this->db->execute('INSERT INTO @reference_data VALUES (?,?)', [$type, $body]);
        });
    }

    public function network(string $ip, int $now): string
    {
        foreach ($this->read('network')['profiles'] as $p) {
            if ($p['expires'] > $now && Network::matches($ip, [$p['range']])) {
                return $p['type'];
            }
        }

        return 'unknown';
    }

    public function compare(array $cpu, bool $synthetic = false): array
    {
        if (($cpu['median'] ?? 0) <= 0 || ($cpu['samples'] ?? 3) < 3
            || (!$synthetic && (!isset($cpu['mad'], $cpu['samples'], $cpu['wasm'], $cpu['workers']) || $cpu['mad'] > $cpu['median'] * .25))) {
            return ['status' => 'insufficient'];
        }
        $scores = [];
        foreach ($this->read('hardware')['profiles'] as $p) {
            if ($p['benchmark'] !== ($cpu['version'] ?? null) || $p['samples'] < 10 || !$p['verified'] || ($p['provenance'] === 'synthetic') !== $synthetic
                || (!$synthetic && (!isset($p['wasm'], $p['workers']) || $p['median'] <= 0 || $p['mad'] > $p['median'] * .25))
                || (isset($p['wasm']) && $p['wasm'] !== ($cpu['wasm'] ?? null))
                || (isset($p['workers']) && $p['workers'] !== ($cpu['workers'] ?? null))) {
                continue;
            }
            $distance = abs($cpu['median'] - $p['median']) / max(0.1, 1.4826 * hypot($p['mad'], $cpu['mad'] ?? 0));
            $scores[$p['family']] = min($scores[$p['family']] ?? INF, $distance);
        }
        asort($scores);
        if (!$scores) {
            return ['status' => 'insufficient'];
        }
        $best = reset($scores);
        $matches = array_keys(array_filter($scores, fn ($v) => $v <= 3));

        return ['status' => !$matches ? 'out_of_distribution' : (count($matches) > 1 ? 'overlap' : 'experimental'), 'distance' => $best, 'matches' => $matches, 'quality' => 0.35, 'synthetic' => $synthetic];
    }

    public static function csv(array $collection): string
    {
        $stream = fopen('php://temp', 'w+');
        fputcsv($stream, ['version', 'source', 'profile_json'], ',', '"', '');
        // Preserve the collection identity when exporting an empty installation.
        foreach ($collection['profiles'] ?: [null] as $p) {
            fputcsv($stream, [$collection['version'], json_encode($collection['source'], JSON_THROW_ON_ERROR), json_encode($p, JSON_THROW_ON_ERROR)], ',', '"', '');
        }
        rewind($stream);

        return stream_get_contents($stream);
    }

    public static function fromCsv(string $csv): array
    {
        $stream = fopen('php://temp', 'w+');
        // Shell pipelines can add a final line ending after an exported CSV.
        fwrite($stream, rtrim($csv, "\r\n"));
        rewind($stream);
        if (fgetcsv($stream, 0, ',', '"', '') !== ['version', 'source', 'profile_json']) {
            throw new \InvalidArgumentException('Invalid CSV');
        }
        $result = ['version' => null, 'source' => null, 'profiles' => []];
        while ($row = fgetcsv($stream, 0, ',', '"', '')) {
            if (count($row) !== 3 || !ctype_digit($row[0]) || isset($result['version']) && ($result['version'] !== (int) $row[0] || $result['source'] !== json_decode($row[1], true, 4, JSON_THROW_ON_ERROR))) {
                throw new \InvalidArgumentException('Invalid CSV row');
            }
            $result['version'] = (int) $row[0];
            $result['source'] = json_decode($row[1], true, 4, JSON_THROW_ON_ERROR);
            $profile = json_decode($row[2], true, 8, JSON_THROW_ON_ERROR);
            if ($profile === null) {
                if ($result['profiles'] || fgetcsv($stream, 0, ',', '"', '') !== false) {
                    throw new \InvalidArgumentException('Invalid empty collection');
                }

                return $result;
            }
            $result['profiles'][] = $profile;
        }

        if (!isset($result['version'])) {
            throw new \InvalidArgumentException('Missing collection metadata');
        }

        return $result;
    }
}
