<?php

declare(strict_types=1);

namespace OutSynth;

use InvalidArgumentException;
use OutSynth\Http\Network;

final readonly class Config
{
    public array $values;
    private array $overrides;

    public function __construct(array $input = [], bool $environment = true)
    {
        $defaults = require dirname(__DIR__) . '/config/outsynth.php';
        $values = self::merge($defaults, $input);
        $overrides = [];
        if ($environment) {
            foreach (['MODE' => 'mode', 'DSN' => 'dsn', 'USER' => 'user', 'PASSWORD' => 'password', 'PREFIX' => 'prefix'] as $name => $key) {
                $value = getenv('OUTSYNTH_' . $name);
                if ($value !== false) {
                    if ($key === 'mode') {
                        $overrides[$key] = $value;
                    } else {
                        $overrides['storage'][$key] = $value;
                    }
                }
            }
        }
        $this->overrides = $overrides;
        $values = self::merge($values, $overrides);
        $this->validate($values, $defaults);
        $this->values = $values;
    }

    public function withSettings(array $settings): array
    {
        // The dashboard may change operational settings, but it cannot redirect
        // storage or override an operating mode pinned by the deployment.
        if (isset($settings['storage']) && (!is_array($settings['storage']) || array_intersect_key($settings['storage'], array_flip(['dsn', 'prefix', 'user', 'password'])))) {
            throw new InvalidArgumentException('Connection settings require deployment configuration');
        }
        $merged = self::merge($this->values, $settings);

        return (new self(self::merge($merged, $this->overrides), false))->values;
    }

    public static function merge(array $base, array $input): array
    {
        foreach ($input as $k => $v) {
            if (!array_key_exists($k, $base)) {
                throw new InvalidArgumentException("Unknown setting: $k");
            }
            $base[$k] = is_array($v) && is_array($base[$k]) && !array_is_list($base[$k]) && $k !== 'groups' ? self::merge($base[$k], $v) : $v;
        }

        return $base;
    }

    private function validate(array $c, array $defaults): void
    {
        foreach ($defaults as $key => $v) {
            $a = $c[$key];
            if (is_float($v) && is_int($a)) {
                continue;
            }
            if (gettype($a) !== gettype($v) || is_string($a) && strlen($a) > 1024) {
                throw new InvalidArgumentException("Invalid type or length: $key");
            }
            if (is_array($v) && !array_is_list($v) && $key !== 'groups') {
                $this->validate($a, $v);
            }
        }
        if (!isset($c['version'])) {
            return;
        }
        $s = $c['storage'];
        $r = $c['scoring'];
        $valid = $c['version'] === 1 && preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,30}$/D', $s['prefix']) && preg_match('/^(sqlite|mysql):.+$/D', $s['dsn'])
        && in_array($s['ip'], ['omit', 'truncate', 'raw'], true) && in_array($c['ml']['type'], ['logistic', 'neural_network'], true)
        && in_array($c['mode'], ['monitor', 'block', 'challenge', 'rate_limit', 'custom'], true)
        && in_array($c['missing'], ['allow', 'monitor', 'block', 'challenge'], true) && in_array($c['failure'], ['allow', 'block'], true)
        && in_array($c['challenge_pass'], ['monitor', 'block'], true)
        && $r['medium'] >= 0 && $r['medium'] < $r['high'] && $r['high'] <= 100 && $r['coverage'] >= 0 && $r['coverage'] <= 1;
        foreach (['rule', 'ai'] as $k) {
            $valid = $valid && $r[$k] >= 0 && $r[$k] <= 1;
        }
        $valid = $valid && $r['corroboration'] >= 0 && $r['corroboration'] <= 1;
        foreach (['session_seconds' => 86400, 'challenge_seconds' => 600, 'window' => 3600, 'evidence_seconds' => 3600, 'limit' => 100000, 'payload_bytes' => 65536, 'import_bytes' => 16777216] as $k => $max) {
            $valid = $valid && $c[$k] > 0 && $c[$k] <= $max;
        }
        $valid = $valid && $c['benchmark']['budget'] >= 10 && $c['benchmark']['budget'] <= 1000;
        $valid = $valid && $c['refresh_seconds'] >= 60 && $c['refresh_seconds'] <= 86400;
        foreach (['days', 'audit_days', 'sample_days'] as $k) {
            $valid = $valid && $s[$k] > 0 && $s[$k] <= 3650;
        }
        foreach (['allow', 'deny', 'trusted_proxies', 'protected', 'excluded'] as $k) {
            if (!array_is_list($c[$k]) || count($c[$k]) > 256) {
                throw new InvalidArgumentException("Invalid list: $k");
            }
            foreach ($c[$k] as $entry) {
                $valid = $valid && is_string($entry) && (in_array($k, ['protected', 'excluded'], true) ? str_starts_with($entry, '/') && strlen($entry) <= 255 : Network::valid($entry));
                if ($k === 'trusted_proxies' && is_string($entry) && preg_match('~/0+$~D', $entry)) {
                    throw new InvalidArgumentException('A trusted proxy range must identify a bounded network');
                }
            }
        }
        foreach (['privacy' => ['fields', 'browser_fields'], 'storage' => ['fields']] as $section => $keys) {
            foreach ($keys as $k) {
                if (!array_is_list($c[$section][$k])) {
                    throw new InvalidArgumentException('Invalid fields');
                }
                foreach ($c[$section][$k] as $field) {
                    $valid = $valid && in_array($field, $defaults['privacy'][$k], true);
                }
            }
        }
        foreach ($r['groups'] as $name => $cap) {
            $valid = $valid && is_string($name) && is_int($cap) && $cap >= 0 && $cap <= 100;
        }
        foreach ($c['detection'] as $d) {
            $valid = $valid && $d['weight'] >= 0 && $d['weight'] <= 10000 && $d['max'] >= 0 && $d['max'] <= 10000 && $d['threshold'] > 0 && $d['threshold'] <= 100000 && preg_match('/^[a-z][a-z0-9_]{0,40}$/D', $d['group']);
        }
        if (($c['mode'] === 'challenge' || $c['missing'] === 'challenge') && (!isset($c['privacy']['fields']) || !in_array('canvas', $c['privacy']['fields'], true)
            || !in_array('browser', $c['privacy']['fields'], true) || !$c['privacy']['browser_fields']
            || !$c['detection']['canvas']['enabled'] || !$c['detection']['browser']['enabled'])) {
            throw new InvalidArgumentException('Challenge mode needs browser and canvas collection');
        }
        if (!$valid) {
            throw new InvalidArgumentException('Invalid settings or resource limits');
        }
    }
}
