<?php

declare(strict_types=1);

namespace OutSynth;

use OutSynth\Http\RequestContext;
use OutSynth\Http\Network;
use OutSynth\Http\Telemetry;
use OutSynth\Contracts\Detector;
use OutSynth\Contracts\Signal;
use OutSynth\Contracts\Classifier;
use OutSynth\Contracts\PolicyHandler;
use OutSynth\Contracts\Storage;
use OutSynth\Detection\Rules;
use OutSynth\Detection\SessionEvidence;
use OutSynth\Storage\Database;
use OutSynth\Hardware\References;
use OutSynth\Fingerprinting\Fingerprint;
use OutSynth\Scoring\RiskScoreEngine;
use OutSynth\Policy\Policy;
use OutSynth\MachineLearning\Models;
use OutSynth\MachineLearning\Model;
use OutSynth\MachineLearning\Features;
use InvalidArgumentException;

final class Engine
{
    public const VERSION = '0.1.0-alpha';
    public readonly Storage $db;
    public readonly array $config;
    private array $detectors = [];
    private ?Classifier $model = null;
    private ?PolicyHandler $policy = null;

    public static function fromConfig(string $path): self
    {
        return new self(new Config(require $path));
    }

    public function __construct(Config $config, ?Storage $db = null)
    {
        $this->db = $db ?? new Database($config->values['storage']);
        if ($this->db instanceof Database) {
            $this->db->check();
        }
        $settings = $this->db->query('SELECT body FROM @settings WHERE id=1')[0]['body'] ?? null;
        $this->config = $settings ? $config->withSettings(json_decode($settings, true, 10, JSON_THROW_ON_ERROR)) : $config->values;
        if ($this->db instanceof Database) {
            $this->db->configureRetention($this->config['storage']);
        }
    }

    public function registerDetector(string $name, Detector $detector): void
    {
        if (!isset($this->config['detection'][$name])) {
            throw new InvalidArgumentException('Unknown detector slot');
        }
        $this->detectors[$name] = $detector;
    }

    public function registerPolicy(PolicyHandler $policy): void
    {
        $this->policy = $policy;
    }

    public function loadModel(Classifier $model): void
    {
        if ($model instanceof Model) {
            $registry = new Models($this->db);
            $active = $registry->active();
            if (!$active || $active->id !== $model->id || !hash_equals($active->serialize(), $model->serialize())) {
                throw new InvalidArgumentException('Only the active validated model may be loaded');
            }
            // Fetch through the registry on each assessment so deactivation takes effect.
            $this->model = null;

            return;
        }
        $this->model = $model;
    }

    private function challenge(string $sid, int $now, string $purpose, string $path): array
    {
        $nonce = bin2hex(random_bytes(32));
        $this->db->execute('INSERT INTO @challenges (nonce,sid,issued,expires,purpose,route_hash) VALUES (?,?,?,?,?,?)', [$nonce, $sid, $now, $now + $this->config['challenge_seconds'], $purpose, hash('sha256', $path)]);

        return ['version' => 1, 'nonce' => $nonce, 'issued' => $now];
    }

    private function ip(RequestContext $r): string
    {
        return Network::resolve($r->ip, $r->forwarded, $this->config['trusted_proxies']);
    }

    public function analyze(RequestContext $r, bool $consent = false, ?int $now = null): Assessment
    {
        $now ??= time();
        $c = $this->config;
        $ip = $this->ip($r);
        $hits = $this->db->limit('traffic:' . $ip, $c['window'], $now);
        $sid = preg_match('/^[0-9a-f]{64}$/D', $r->session) ? hash('sha256', $r->session) : '';
        $session = $sid ? $this->db->query('SELECT * FROM @sessions WHERE id=? AND last_seen>=?', [$sid, $now - $c['session_seconds']])[0] ?? null : null;
        $token = $r->session;
        if (!$session) {
            $token = bin2hex(random_bytes(32));
            $sid = hash('sha256', $token);
            $this->db->execute('INSERT INTO @sessions (id,created,last_seen) VALUES (?,?,?)', [$sid, $now, $now]);
        } else {
            $this->db->execute('UPDATE @sessions SET last_seen=? WHERE id=? AND last_seen<?', [$now, $sid, $now]);
        }
        $authorized = $consent || !$c['privacy']['consent'];
        if (!$authorized && (isset($session['telemetry']) || ($session['collected'] ?? 0) > 0
            || ($session && $this->db->query('SELECT nonce FROM @challenges WHERE sid=? LIMIT 1', [$sid])))) {
            $this->withdraw($token);
            $session = null;
        }
        // Allow a short refresh grace period, then discard stale observations even
        // when the session is kept alive by navigation or background polling.
        $expires = ($session['collected'] ?? 0) + $c['refresh_seconds'] + $c['challenge_seconds'];
        $data = $authorized && $now <= $expires && isset($session['telemetry']) ? json_decode($session['telemetry'], true, 8, JSON_THROW_ON_ERROR) : [];
        $data = array_intersect_key($data, array_flip($c['privacy']['fields']), array_flip($c['storage']['fields']), array_filter($c['detection'], fn ($d) => $d['enabled']));
        if (isset($data['browser'])) {
            $data['browser'] = array_intersect_key($data['browser'], array_flip($c['privacy']['browser_fields']));
            if (!$data['browser']) {
                unset($data['browser']);
            }
        }
        if (!$authorized || ($session['verified_route'] ?? '') !== hash('sha256', $r->path)) {
            $session['verified'] = 0;
        }
        $session['id'] = $sid;
        $result = $this->assess($r, $ip, $data, $session, $hits, $now, !$data);
        $refresh = $now - ($session['collected'] ?? 0) >= $c['refresh_seconds'];
        $challenge = $authorized && !in_array($result['decision'], ['block', 'rate_limit'], true)
            && ($result['pending'] || $refresh || $result['decision'] === 'challenge')
            ? $this->challenge($sid, $now, $result['decision'] === 'challenge' ? 'verify' : 'collect', $r->path) : null;
        $this->save($sid, $r->path, $ip, $result, $now);
        if (random_int(1, 1000) === 1) {
            $this->db->cleanup($now);
        }

        return new Assessment($result, $token, $challenge);
    }

    public function submit(RequestContext $r, string $json, bool $consent = false, ?int $now = null): Assessment
    {
        $now ??= time();
        $c = $this->config;
        $ip = $this->ip($r);
        if ($c['privacy']['consent'] && !$consent) {
            throw new InvalidArgumentException('Consent required');
        }
        if ($this->db->limit('telemetry:' . $ip, 60, $now) > 30) {
            throw new \OverflowException('Too many submissions');
        }
        if (!preg_match('/^[0-9a-f]{64}$/D', $r->session)) {
            throw new InvalidArgumentException('Invalid session');
        }
        $sid = hash('sha256', $r->session);

        try {
            $p = Telemetry::parse($json, $c);

            return $this->db->transaction(function () use ($p, $sid, $c, $r, $now, $ip) {
                // Acquire the session write lock before reading the challenge. This avoids
                // deferred SQLite lock upgrades and serializes withdrawal with submission.
                $this->db->execute('UPDATE @sessions SET last_seen=last_seen WHERE id=?', [$sid]);
                $challenge = $this->db->query('SELECT purpose,route_hash FROM @challenges WHERE nonce=? AND sid=?', [$p['nonce'], $sid])[0] ?? null;
                if (!$challenge || $this->db->execute('DELETE FROM @challenges WHERE nonce=? AND sid=? AND issued=? AND issued<=? AND expires>?', [$p['nonce'], $sid, $p['issued'], $now, $now]) !== 1) {
                    throw new InvalidArgumentException('Invalid challenge');
                }
                $session = $this->db->query('SELECT * FROM @sessions WHERE id=? AND last_seen>=?', [$sid, $now - $c['session_seconds']])[0] ?? throw new InvalidArgumentException('Invalid session');
                $data = $p['data'];
                if ((int) $session['collected'] > $p['issued']) {
                    throw new InvalidArgumentException('Superseded challenge');
                }
                $stored = $this->retained($data);
                $verified = $challenge['purpose'] === 'verify' && $challenge['route_hash'] && $c['mode'] !== 'monitor' ? $now + $c['challenge_seconds'] : 0;
                if ($verified && (!isset($data['browser']) || !isset($data['canvas']['integrity']))) {
                    throw new InvalidArgumentException('Verification requires browser and challenge rendering evidence');
                }
                if ($verified) {
                    $this->db->execute('DELETE FROM @challenges WHERE sid=?', [$sid]);
                }
                $this->db->execute('UPDATE @sessions SET fingerprint=?,telemetry=?,verified=?,last_seen=?,collected=?,verified_route=? WHERE id=?', [Fingerprint::hash($stored), json_encode($stored, JSON_THROW_ON_ERROR), $verified, $now, $now, $verified ? $challenge['route_hash'] : null, $sid]);
                $session['verified'] = $verified;
                $session['verified_route'] = $verified ? $challenge['route_hash'] : null;
                $result = $this->assess($r, $ip, $data, $session, $this->db->limitCount('traffic:' . $ip, $c['window'], $now), $now, !$data, true);
                // A collector POST is not a navigation, even with a custom endpoint.
                $this->save($sid, '/telemetry', $ip, $result, $now);

                return new Assessment($result, $r->session);
            });
        } catch (InvalidArgumentException|\JsonException $error) {
            // Count only rejected submissions for an existing session, after rollback.
            // No rejected payload, nonce or client-supplied error text is retained.
            if ($c['storage']['logging'] && $c['detection']['behavior']['enabled']
                && $this->db->query('SELECT id FROM @sessions WHERE id=? AND last_seen>=? AND (collected>0 OR EXISTS (SELECT nonce FROM @challenges WHERE sid=? AND expires>?))', [$sid, $now - $c['session_seconds'], $sid, $now])) {
                $this->db->limit('protocol:' . $sid, $c['evidence_seconds'], $now);
            }

            throw $error;
        }
    }

    public function withdraw(string $token): void
    {
        $sid = hash('sha256', $token);
        $this->db->transaction(function () use ($sid) {
            $this->db->execute('UPDATE @sessions SET last_seen=last_seen WHERE id=?', [$sid]);
            $this->db->execute('DELETE FROM @challenges WHERE sid=?', [$sid]);
            $this->db->execute('DELETE FROM @requests WHERE sid=?', [$sid]);
            $this->db->execute('DELETE FROM @limits WHERE id=?', [hash('sha256', 'protocol:' . $sid . ':' . $this->config['evidence_seconds'])]);
            $this->db->execute('DELETE FROM @samples WHERE id=? AND dataset=?', [$sid, 'reviewed']);
            $this->db->execute('UPDATE @sessions SET fingerprint=NULL, telemetry=NULL, verified=0,verified_route=NULL,collected=0,label=? WHERE id=?', ['unknown', $sid]);
        });
    }

    private function retained(array $data): array
    {
        $storage = $this->config['storage'];
        $retained = array_intersect_key($data, array_flip($storage['fields']));
        if (!$storage['raw']) {
            unset($retained['browser']['plugins'], $retained['browser']['mime'], $retained['browser']['permissions'], $retained['gpu']['extensions'], $retained['canvas']['integrity']);
        }

        return $retained;
    }

    private function assess(RequestContext $r, string $ip, array $data, array $session, int $hits, int $now, bool $pending, bool $fresh = false): array
    {
        $c = $this->config;
        $refs = new References($this->db);
        $context = [
            'request' => $r,
            'data' => $data,
            'prior' => $now <= ($session['collected'] ?? 0) + $c['refresh_seconds'] + $c['challenge_seconds'] ? ($session['fingerprint'] ?? null) : null,
            'old' => json_decode($session['telemetry'] ?? '[]', true, 8, JSON_THROW_ON_ERROR),
            'hits' => $hits,
            'network' => $c['detection']['network']['enabled'] ? $refs->network($ip, $now) : 'unknown',
            'profile' => isset($data['cpu']) && $c['detection']['cpu']['enabled'] ? $refs->compare($data['cpu']) : [],
        ];
        $context['fresh'] = $fresh;
        // Compare the same retained fields on both sides. A raw-only attribute
        // must not look like a fingerprint change on every refresh.
        $context['fingerprint'] = Fingerprint::hash($this->retained($data));
        $context['session'] = null;
        if ($c['storage']['logging'] && $c['detection']['behavior']['enabled']) {
            $window = $c['evidence_seconds'];
            $recent = $this->db->query(
                'SELECT at_time,route FROM @requests WHERE sid=? AND route<>? AND at_time>=? AND at_time<=? ORDER BY at_time DESC,recorded DESC LIMIT ' . SessionEvidence::LIMIT,
                [$session['id'], '/telemetry', $now - $window, $now]
            );
            $failures = $this->db->limitCount('protocol:' . $session['id'], $window, $now);
            $context['session'] = SessionEvidence::summarize($recent, $failures, $now, $window);
        }
        $signals = [];
        $times = [];
        foreach ($c['detection'] as $id => $option) {
            if (!$option['enabled']) {
                continue;
            }
            $start = hrtime(true);

            try {
                $signals[$id] = isset($this->detectors[$id]) ? $this->detectors[$id]->detect($context) : Rules::detect($id, $context);
            } catch (\Throwable) {
                $signals[$id] = Signal::missing('failed');
            }
            $times[$id] = (hrtime(true) - $start) / 1000;
        }
        $ai = null;
        $modelId = null;
        // Check the mode at inference time because an operator can change it
        // after activating a model.
        if ($c['ml']['enabled'] && $c['mode'] === 'monitor') {
            try {
                $model = $this->model ?? (new Models($this->db))->active();
                if ($model) {
                    $features = Features::extract($signals);
                    if ($model instanceof Model && $model->schema() === 2) {
                        $features = [...$features, ...Features::session($context['session'])];
                    }
                    $ai = $model->predict($features);
                    $modelId = $model->id ?? 'custom';
                }
            } catch (\Throwable) {
                $this->db->audit('model.fallback');
            }
        }
        $result = (new RiskScoreEngine())->score($c, $signals, $ai);
        foreach ($times as $id => $us) {
            $result['detectors'][$id]['microseconds'] = $us;
        }
        $result['session'] = $context['session'];
        $result['model'] = $result['fallback'] ? null : $modelId;
        $result['automation'] = match (true) {
            Network::matches($ip, $c['allow']) => 'allowlisted',
            $result['detectors']['automation']['outcome'] => 'observed',
            $result['category'] === 'high' => 'suspected',
            default => 'unknown',
        };
        $result['pending'] = $pending;
        $result['decision'] = (new Policy())->decide($c, $result, $ip, $r->path, $hits, ($session['verified'] ?? 0) > $now);
        if ($result['decision'] === 'custom') {
            $result['decision'] = $this->policy?->decide($result) ?? $c['failure'];
        }
        if (!in_array($result['decision'], ['allow', 'monitor', 'block', 'challenge', 'rate_limit'], true)) {
            throw new InvalidArgumentException('Invalid policy result');
        }
        $result['policy'] = $c['mode'] . ' / ' . $result['category'] . ' / ' . $result['decision'];

        return $result;
    }

    private function save(string $sid, string $path, string $ip, array $result, int $now): void
    {
        $s = $this->config['storage'];
        if (!$s['logging']) {
            return;
        }
        $address = match($s['ip']) {
            'raw' => $ip,'truncate' => inet_ntop(substr(inet_pton($ip), 0, str_contains($ip, ':') ? 8 : 3) . str_repeat("\0", str_contains($ip, ':') ? 8 : 1)),default => null
        };
        $this->db->execute('INSERT INTO @requests (id,sid,at_time,route,ip,risk,category,decision,assessment,recorded) VALUES (?,?,?,?,?,?,?,?,?,?)', [bin2hex(random_bytes(16)), $sid, $now, substr(preg_replace('/[^a-zA-Z0-9._\/-]/', '_', $path), 0, 255), $address, $result['risk'], $result['category'], $result['decision'], json_encode($result, JSON_THROW_ON_ERROR), (int) (microtime(true) * 1000000)]);
    }

    public function enforce(Assessment $a): void
    {
        if (!$a->requiresBlocking()) {
            return;
        }
        $limit = $a->result['decision'] === 'rate_limit';
        http_response_code($limit ? 429 : 403);
        if ($limit) {
            header('Retry-After: ' . $this->config['window']);
        }
        echo htmlspecialchars($a->result['decision'] === 'challenge' ? $this->config['challenge_message'] : $this->config['block_message'], ENT_QUOTES, 'UTF-8');
    }

    public function collector(Assessment $a, string $endpoint = '/telemetry'): string
    {
        if (!$a->challenge) {
            return '';
        }
        if (!preg_match('#^/[A-Za-z0-9_/-]+$#D', $endpoint) || str_starts_with($endpoint, '//')) {
            throw new InvalidArgumentException('Collector endpoint must be a local path');
        }
        $c = $this->config;
        $enabled = array_keys(array_filter($c['detection'], fn ($d) => $d['enabled']));
        $options = ['challenge' => $a->challenge, 'endpoint' => $endpoint, 'fields' => array_values(array_intersect($enabled, $c['privacy']['fields'])), 'browser' => $c['privacy']['browser_fields'], 'benchmark' => $c['benchmark']];

        return '<script type="module" src="/outsynth.js" data-options="' . htmlspecialchars(json_encode($options, JSON_THROW_ON_ERROR), ENT_QUOTES, 'UTF-8') . '"></script>';
    }
}
