<?php

declare(strict_types=1);

namespace OutSynth\Http;

use InvalidArgumentException;

final class Telemetry
{
    private const SCHEMA = [
        'browser' => ['ua' => 's', 'platform' => 's', 'language' => 's', 'languages' => 'l', 'timezone' => 's', 'width' => 'n', 'height' => 'n', 'availableWidth' => 'n', 'availableHeight' => 'n', 'ratio' => 'n', 'depth' => 'n', 'cores' => 'n', 'memory' => 'n', 'touch' => 'n', 'pointer' => 's', 'features' => 'l', 'plugins' => 'l', 'mime' => 'l', 'permissions' => 'l', 'webdriver' => 'b', 'hints' => 's'],
        'canvas' => ['hash' => 'h', 'integrity' => 'h', 'consistent' => 'b', 'ms' => 'n', 'mean' => 'n', 'variance' => 'n', 'metrics' => 'n', 'version' => 'v'],
        'gpu' => ['hash' => 'h', 'renderer' => 's', 'vendor' => 's', 'masked' => 's', 'maskedVendor' => 's', 'extensions' => 'l', 'precision' => 'n', 'texture' => 'n', 'units' => 'n', 'attributes' => 'l', 'ms' => 'n', 'version' => 'v', 'api' => 's'],
        'audio' => ['hash' => 'h', 'mean' => 'n', 'variance' => 'n', 'version' => 'v'],
        'behavior' => ['moves' => 'n', 'speed' => 'n', 'acceleration' => 'n', 'variance' => 'n', 'clicks' => 'n', 'scrolls' => 'n', 'scrollInterval' => 'n', 'keys' => 'n', 'keyInterval' => 'n', 'touches' => 'n', 'duration' => 'n', 'navigation' => 'n', 'visibility' => 'n', 'diversity' => 'n', 'regularity' => 'n'],
        'cpu' => ['version' => 'v', 'median' => 'n', 'min' => 'n', 'max' => 'n', 'p90' => 'n', 'mad' => 'n', 'bandwidth' => 'n', 'integer' => 'n', 'float' => 'n', 'math' => 'n', 'sequential' => 'n', 'random' => 'n', 'cache' => 'n', 'branch' => 'n', 'simd' => 'n', 'workers' => 'n', 'wasm' => 'b', 'samples' => 'n']
    ];

    public static function parse(string $json, array $config): array
    {
        if (strlen($json) > $config['payload_bytes']) {
            throw new InvalidArgumentException('Payload too large');
        }
        $p = json_decode($json, true, 6, JSON_THROW_ON_ERROR);
        if (!is_array($p) || array_diff_key($p, array_flip(['version', 'nonce', 'issued', 'data'])) || ($p['version'] ?? 0) !== 1 || !is_int($p['issued'] ?? null) || !is_string($p['nonce'] ?? null) || !preg_match('/^[0-9a-f]{64}$/D', $p['nonce']) || !is_array($p['data'] ?? null)) {
            throw new InvalidArgumentException('Invalid envelope');
        }
        self::validateData($p['data'], $config);

        return $p;
    }

    public static function validateData(array $data, array $config, bool $lab = false): void
    {
        if (!$data) {
            throw new InvalidArgumentException('Empty telemetry');
        }
        foreach ($data as $category => $values) {
            if (!isset(self::SCHEMA[$category]) || !in_array($category, $config['privacy']['fields'], true) || !$config['detection'][$category]['enabled'] || !is_array($values) || !$values) {
                throw new InvalidArgumentException('Invalid category');
            }
            foreach ($values as $key => $value) {
                $type = self::SCHEMA[$category][$key] ?? null;
                $valid = match($type) {
                    's' => is_string($value) && strlen($value) <= 512,
                    'l' => is_array($value) && array_is_list($value) && count($value) <= 128 && count(array_filter($value, static fn ($s) => is_string($s) && strlen($s) <= 128)) === count($value),
                    'h' => is_string($value) && preg_match('/^[a-f0-9]{64}$/D', $value),
                    'b' => is_bool($value),'v' => $value === 1,
                    'n' => (is_float($value) || is_int($value)) && $value >= 0 && $value <= 1e10,
                    default => false
                };
                if (!$valid || ($category === 'browser' && !in_array($key, $config['privacy']['browser_fields'], true))) {
                    throw new InvalidArgumentException('Invalid signal');
                }
            }
            foreach (['moves', 'clicks', 'scrolls', 'keys', 'touches', 'visibility'] as $counter) {
                if (isset($values[$counter]) && (!is_int($values[$counter]) || $values[$counter] > 512)) {
                    throw new InvalidArgumentException('Invalid counter');
                }
            }
            if (($values['regularity'] ?? 0) > 1.000001 || (isset($values['samples']) && (!is_int($values['samples']) || $values['samples'] < 3 || $values['samples'] > 7))) {
                throw new InvalidArgumentException('Invalid summary');
            }
            if ($category === 'cpu' && isset($values['min'], $values['max'], $values['median']) && ($values['min'] > $values['median'] || $values['max'] < $values['median'])) {
                throw new InvalidArgumentException('Inconsistent benchmark summary');
            }
            if ($category !== 'browser' && $category !== 'behavior' && (!isset($values['version']) || (!$lab && !isset($values[$category === 'cpu' ? 'median' : 'hash'])))) {
                throw new InvalidArgumentException('Incomplete signal');
            }
        }

    }
}
