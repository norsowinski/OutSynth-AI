<?php

declare(strict_types=1);

namespace OutSynth\Administration;

use OutSynth\Engine;
use OutSynth\Config;
use OutSynth\Http\RequestContext;
use OutSynth\Http\Network;
use OutSynth\MachineLearning\Datasets;
use OutSynth\MachineLearning\Models;
use OutSynth\Hardware\References;
use OutSynth\Hardware\Measurements;
use OutSynth\Simulation\Comparison;
use OutSynth\Scoring\RiskScoreEngine;
use OutSynth\Contracts\Signal;
use OutSynth\Policy\Policy;

final readonly class Dashboard
{
    public const NAVIGATION = [
        'overview' => 'Overview',
        'sessions' => 'Session explorer',
        'detectors' => 'Detectors',
        'hardware' => 'Hardware lab',
        'ml' => 'OutSynth ML',
        'policies' => 'Security policies',
        'simulator' => 'Risk simulator',
        'privacy' => 'Privacy & storage',
        'system' => 'System',
    ];

    public function __construct(private Engine $engine)
    {
    }

    public static function escape(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function csrf(string $expected, mixed $provided): bool
    {
        return is_string($provided) && $expected !== '' && hash_equals($expected, $provided);
    }

    public function serve(RequestContext $r, bool $secure): void
    {
        if (!$secure && !(PHP_SAPI === 'cli-server' && in_array($r->ip, ['127.0.0.1', '::1'], true))) {
            http_response_code(403);

            return;
        }
        $labMenu = $r->method === 'GET' && ($_GET['view'] ?? null) === 'lab-menu';
        if ($labMenu && !isset($_COOKIE['outsynth_admin'])) {
            http_response_code(204);

            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('outsynth_admin');
        session_set_cookie_params(['secure' => $secure, 'httponly' => true, 'samesite' => 'Strict', 'path' => '/dashboard']);
        if (!session_start()) {
            throw new \RuntimeException('Session storage unavailable');
        }
        $db = $this->engine->db;
        $c = $this->engine->config;
        $agent = hash('sha256', $r->agent);
        if (isset($_SESSION['admin']) && ($_SESSION['expires'] <= time() || !hash_equals($_SESSION['agent'], $agent)
            || !$db->query('SELECT name FROM @admins WHERE name=?', [$_SESSION['admin']]))) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        $csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
        $logged = isset($_SESSION['admin']);
        if ($labMenu) {
            header('Cache-Control: no-store');
            if (!$logged) {
                http_response_code(204);

                return;
            }
            header('Content-Type: application/json');
            echo json_encode(['navigation' => self::NAVIGATION, 'csrf' => $csrf], JSON_THROW_ON_ERROR);

            return;
        }
        $view = is_string($_GET['view'] ?? null) && isset(self::NAVIGATION[$_GET['view']]) ? $_GET['view'] : 'overview';
        $queryState = ['view' => $view];
        $keys = match ($view) {
            'sessions' => ['page', 'q', 'risk', 'sort', 'id', 'timeline'],
            'ml' => ['datasets', 'jobs', 'models'],
            'hardware' => ['comparisons', 'hardware', 'network'],
            'system' => ['audit'],
            default => [],
        };
        foreach ($keys as $key) {
            if (is_string($_GET[$key] ?? null)) {
                $queryState[$key] = substr($_GET[$key], 0, 64);
            }
        }
        $models = new Models($db);
        $sets = new Datasets($db);
        $refs = new References($db);
        $measurements = new Measurements($db, $c);
        $comparison = null;
        $error = '';
        $preview = null;
        if ($r->method === 'POST') {
            if (!self::csrf($csrf, $_POST['csrf'] ?? null)) {
                http_response_code(403);
                echo 'Invalid session token';

                return;
            }
            $action = $_POST['action'] ?? '';
            if (!$logged) {
                if ($action === 'login' && (new Admin($db))->login($_POST['name'] ?? '', $_POST['password'] ?? '', Network::resolve($r->ip, $r->forwarded, $c['trusted_proxies']))) {
                    if (!session_regenerate_id(true)) {
                        throw new \RuntimeException('Unable to rotate session');
                    }
                    $_SESSION = ['admin' => $_POST['name'], 'agent' => $agent, 'csrf' => bin2hex(random_bytes(32)), 'expires' => time() + 1800];
                    header('Location: /dashboard', true, 303);

                    return;
                }
                $error = 'Sign-in failed. Check your credentials or try again later.';
            } else {
                try {
                    $id = $_POST['id'] ?? '';
                    $body = $_POST['body'] ?? '';
                    if (strlen($body) > $c['import_bytes']) {
                        throw new \InvalidArgumentException();
                    }
                    switch ($action) {
                        case 'logout':
                            $_SESSION = [];
                            setcookie(session_name(), '', ['expires' => 1, 'path' => '/dashboard', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Strict']);
                            session_destroy();
                            header('Location: /dashboard', true, 303);

                            return;
                        case 'label':
                            if (!is_array($_POST['ids'] ?? null) || !$_POST['ids'] || count($_POST['ids']) > 100) {
                                throw new \InvalidArgumentException('Invalid selection');
                            }
                            $db->transaction(function () use ($sets) {
                                foreach ((array) $_POST['ids'] as $sid) {
                                    $sets->label($sid, $_POST['label']);
                                }
                            });
                            break;
                        case 'delete':
                            if (!is_string($id) || !preg_match('/^[a-f0-9]{64}$/D', $id)) {
                                throw new \InvalidArgumentException('Invalid session');
                            }
                            $db->transaction(function () use ($db, $id, $c) {
                                $db->execute('DELETE FROM @limits WHERE id=?', [hash('sha256', 'protocol:' . $id . ':' . $c['evidence_seconds'])]);
                                $db->execute('DELETE FROM @samples WHERE id=? AND dataset=?', [$id, 'reviewed']);
                                $db->execute('DELETE FROM @sessions WHERE id=?', [$id]);
                            });
                            break;
                        case 'cleanup':
                            $db->cleanup(time());
                            break;
                        case 'activate':
                            $models->promote($id);
                            break;
                        case 'deactivate':
                            $models->promote(null);
                            break;
                        case 'rollback':
                            $models->promote(null, true);
                            break;
                        case 'queue':
                            $models->queue($_POST['dataset'], json_decode($body, true, 8, JSON_THROW_ON_ERROR));
                            break;
                        case 'cancel':
                            $db->execute("UPDATE @jobs SET status='cancelled' WHERE id=? AND status IN ('queued','running')", [$id]);
                            break;
                        case 'model':
                            $models->import($body);
                            break;
                        case 'dataset':
                            $sets->import($_POST['dataset'], json_decode($body, true, 8, JSON_THROW_ON_ERROR));
                            break;
                        case 'measurement':
                            $measurements->import(json_decode($body, true, 12, JSON_THROW_ON_ERROR));
                            break;
                        case 'compare':
                            $comparison = Comparison::trial($c, $db, 1000, 4404);
                            break;
                        case 'hardware':
                        case 'network':
                            $refs->save($action, json_decode($body, true, 12, JSON_THROW_ON_ERROR));
                            break;
                        case 'preview':
                        case 'settings':
                        case 'simulate':
                            $settings = json_decode($body, true, 10, JSON_THROW_ON_ERROR);
                            if (!is_array($settings) || array_diff_key($settings, array_flip(['mode', 'missing', 'failure', 'challenge_pass', 'protected', 'excluded', 'allow', 'deny', 'trusted_proxies', 'session_seconds', 'refresh_seconds', 'evidence_seconds', 'challenge_seconds', 'limit', 'window', 'detection', 'scoring', 'ml', 'privacy', 'benchmark', 'storage']))) {
                                throw new \InvalidArgumentException();
                            }
                            if (isset($settings['storage']) && array_diff_key($settings['storage'], array_flip(['logging', 'raw', 'days', 'audit_days', 'sample_days', 'ip', 'fields']))) {
                                throw new \InvalidArgumentException();
                            }
                            $updated = (new Config(Config::merge($c, $settings), false))->values;
                            if ($action === 'settings') {
                                $db->transaction(function () use ($db, $settings, $updated) {
                                    $db->execute('UPDATE @settings SET id=1 WHERE id=1');
                                    $current = json_decode($db->query('SELECT body FROM @settings WHERE id=1')[0]['body'] ?? '[]', true, 10, JSON_THROW_ON_ERROR);
                                    $merged = array_replace($current, array_intersect_key($updated, $settings));
                                    // Keep credentials and connection metadata outside stored settings.
                                    if (isset($merged['storage'])) {
                                        $merged['storage'] = array_intersect_key($merged['storage'], array_flip(['logging', 'raw', 'days', 'audit_days', 'sample_days', 'ip', 'fields']));
                                    }
                                    if ($db->query('SELECT id FROM @settings WHERE id=1')) {
                                        $db->execute('UPDATE @settings SET body=? WHERE id=1', [json_encode($merged, JSON_THROW_ON_ERROR)]);
                                    } else {
                                        $db->execute('INSERT INTO @settings VALUES (1,?)', [json_encode($merged, JSON_THROW_ON_ERROR)]);
                                    }
                                });
                            } else {
                                $signals = [];
                                $ai = null;
                                if ($action === 'preview') {
                                    $row = $db->query('SELECT assessment FROM @requests ORDER BY at_time DESC,recorded DESC LIMIT 1')[0] ?? throw new \InvalidArgumentException();
                                    $assessment = json_decode($row['assessment'], true, 12, JSON_THROW_ON_ERROR);
                                    foreach ($assessment['detectors'] as $key => $d) {
                                        $signals[$key] = new Signal($d['value'], $d['explanation'], $d['quality'], $d['evidence'], $d['status']);
                                    }
                                    $ai = $assessment['ai'];
                                } else {
                                    foreach ($_POST['value'] as $key => $value) {
                                        if (is_numeric($value)) {
                                            $evidence = $key === 'automation' ? [
                                                'headless' => ($_POST['headless'] ?? '') === '1',
                                                'webdriver' => ($_POST['webdriver'] ?? '') === '1'
                                            ] : [];
                                            $signals[$key] = new Signal((float) $value, 'Simulated', (float) $_POST['quality'][$key], $evidence);
                                        }
                                    }
                                    $ai = $_POST['ai'] === '' ? null : (float) $_POST['ai'];
                                }
                                $preview = (new RiskScoreEngine())->score($updated, $signals, $ai) + ['pending' => false];
                                $preview['decision'] = (new Policy())->decide($updated, $preview, '192.0.2.1', '/', (int) ($signals['frequency']->value ?? 0));
                                $c = $updated;
                            }
                            break;
                        default:
                            throw new \InvalidArgumentException();
                    }
                    if (!$preview && !$comparison) {
                        $db->audit('dashboard.' . $action, $_SESSION['admin']);
                        $_SESSION['notice'] = 'Changes saved.';
                        if ($action === 'delete') {
                            unset($queryState['id'], $queryState['timeline']);
                        }
                        header('Location: /dashboard?' . http_build_query($queryState), true, 303);

                        return;
                    }
                } catch (\Throwable $failure) {
                    $error = 'Unable to apply changes. Check the fields, limits and current records.';
                    if ($action === 'label' && $failure instanceof \InvalidArgumentException) {
                        $error = match ($failure->getMessage()) {
                            'Invalid selection' => 'Select 1 to 100 sessions to label.',
                            'Pending assessment' => 'Select only completed sessions for human or bot labels. No labels were changed.',
                            'Missing session', 'Missing assessment' => 'A selected session or assessment is unavailable. Refresh the list and try again.',
                            'Invalid label' => 'Choose a valid label for the selected sessions.',
                            default => $error,
                        };
                    }
                }
            }
        }
        if (!$logged && isset($_GET['export'])) {
            http_response_code(403);

            return;
        }
        if ($logged && isset($_GET['export'])) {
            $id = $_GET['id'] ?? '';
            $output = match($_GET['export']) {
                'sessions' => $db->query('SELECT id,created,last_seen,label,fingerprint,telemetry FROM @sessions ORDER BY last_seen DESC LIMIT 1000'),
                'session' => $db->query('SELECT at_time,route,category,decision,assessment FROM @requests WHERE sid=? ORDER BY at_time DESC LIMIT 1000', [$id]),
                'dataset' => $sets->export($id),
                'model' => json_decode($models->get($id)->serialize(), true, 16, JSON_THROW_ON_ERROR),
                'hardware','network' => $refs->read($_GET['export']),
                'measurements' => $measurements->read(),
                default => throw new \InvalidArgumentException()
            };
            header('Content-Type: application/json');
            header('Content-Disposition: attachment; filename="outsynth.json"');
            echo json_encode($output, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);

            return;
        }
        $notice = $_SESSION['notice'] ?? '';
        unset($_SESSION['notice']);
        require dirname(__DIR__, 2) . '/dashboard/views/layout.php';
    }
}
