<?php

declare(strict_types=1);
use OutSynth\Config;
use OutSynth\Engine;
use OutSynth\Http\RequestContext;
use OutSynth\Administration\Dashboard;

require dirname(__DIR__) . '/bootstrap.php';
ini_set('display_errors', '0');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, nosnippet, noimageindex, noarchive');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'; object-src 'none'; script-src 'self' 'wasm-unsafe-eval'");
$req = RequestContext::fromGlobals();
if (PHP_SAPI === 'cli-server' && in_array($req->path, ['/outsynth.js', '/outsynth-benchmark.wasm', '/dashboard.css', '/dashboard.js', '/lab.html', '/lab.js', '/favicon.svg', '/robots.txt'], true)) {
    return false;
}
if (!in_array($req->path, ['/', '/dashboard', '/consent', '/telemetry'], true)) {
    http_response_code(404);

    return;
}
if (($req->path === '/consent' && $req->method !== 'POST') || ($req->path === '/' && $req->method !== 'GET')) {
    http_response_code(405);

    return;
}
$secure = ($_SERVER['HTTPS'] ?? 'off') === 'on';
$local = PHP_SAPI === 'cli-server' && in_array($req->ip, ['127.0.0.1', '::1'], true);
if (!$secure && !$local) {
    http_response_code(403);
    echo 'HTTPS required';

    return;
}
$cookie = ['secure' => $secure, 'httponly' => true, 'samesite' => 'Strict', 'path' => '/'];

try {
    $config = new Config();
    $engine = new Engine($config);
    if ($req->path === '/dashboard') {
        (new Dashboard($engine))->serve($req, $secure);

        return;
    }
    $consent = ($_COOKIE['outsynth_consent'] ?? '') === 'yes';
    if ($req->path === '/consent') {
        $token = $_COOKIE['outsynth_consent_csrf'] ?? '';
        if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin'
            || !is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)
            || !Dashboard::csrf($token, $_POST['csrf'] ?? null)
            || !in_array($_POST['consent'] ?? null, ['yes', 'no'], true)) {
            throw new InvalidArgumentException();
        }
        $consent = $_POST['consent'] === 'yes';
        if (!$consent) {
            $engine->withdraw($req->session);
        }
        setcookie('outsynth_consent', $consent ? 'yes' : 'no', $cookie);
        setcookie('outsynth_consent_csrf', '', $cookie + ['expires' => 1]);
        header('Location: /', true, 303);

        return;
    }
    if ($req->path === '/telemetry') {
        header('Content-Type: application/json');
        if ($req->method !== 'POST' || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin' || strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
            throw new InvalidArgumentException();
        }
        $data = file_get_contents('php://input', false, null, 0, $engine->config['payload_bytes'] + 1);
        $a = $engine->submit($req, $data, $consent);
        echo json_encode(['risk' => $a->result['risk'], 'category' => $a->result['category'], 'decision' => $a->result['decision']], JSON_THROW_ON_ERROR);

        return;
    }
    $a = $engine->analyze($req, $consent);
    setcookie('outsynth', $a->session, $cookie);
    if ($a->requiresBlocking() && $a->result['decision'] !== 'challenge') {
        $engine->enforce($a);

        return;
    }
    if ($a->requiresBlocking()) {
        http_response_code(403);
    }
    $title = $a->requiresBlocking() ? 'Verification required' : 'Detect the synthetic.';
    $token = bin2hex(random_bytes(32));
    setcookie('outsynth_consent_csrf', $token, $cookie);
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<meta name="robots" content="noindex, nofollow, nosnippet, noimageindex, noarchive">';
    echo '<title>OutSynth AI</title><link rel="icon" type="image/svg+xml" href="/favicon.svg"><link rel="stylesheet" href="/dashboard.css"></head>';
    echo '<body><main class="welcome"><strong>OutSynth AI</strong><h1>' . $title . '</h1>';
    if ($engine->config['privacy']['consent']) {
        echo '<p>Browser checks use device, rendering and interaction signals for automated traffic detection.</p><form method="post" action="/consent"><input type="hidden" name="csrf" value="' . $token . '"><button name="consent" value="' . ($consent ? 'no' : 'yes') . '">' . ($consent ? 'Withdraw consent' : 'Allow browser checks') . '</button></form>';
    }
    echo '<a href="/dashboard">OutSynth Dashboard</a>' . $engine->collector($a);
    echo '<footer class="developer-credit">OutSynth AI · Developed by <a href="https://github.com/norsowinski" target="_blank" rel="noopener noreferrer">Norbert Sowinski</a></footer>';
    echo '</main></body></html>';
} catch (InvalidArgumentException|JsonException) {
    http_response_code(400);
    echo 'Invalid request';
} catch (OverflowException) {
    http_response_code(429);
    header('Retry-After: 60');
    echo 'Too many requests';
} catch (Throwable) {
    $open = isset($config) && $config->values['failure'] === 'allow' && !in_array($req->path, ['/dashboard', '/telemetry', '/consent'], true);
    http_response_code($open ? 200 : 503);
    echo $open ? 'OutSynth AI' : 'Service unavailable';
}
