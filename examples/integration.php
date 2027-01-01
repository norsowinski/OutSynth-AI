<?php

declare(strict_types=1);
use OutSynth\Engine;
use OutSynth\Http\RequestContext;

require dirname(__DIR__) . '/bootstrap.php';

$engine = Engine::fromConfig(dirname(__DIR__) . '/config/outsynth.php');
$request = RequestContext::fromGlobals();
$consent = ($_COOKIE['outsynth_consent'] ?? '') === 'yes';

// The host application supplies its own consent policy and trusted TLS state.
if ($request->path === '/telemetry') {
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    if ($request->method !== 'POST') {
        header('Allow: POST');
        http_response_code(405);

        return;
    }
    if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin'
        || strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
        http_response_code(400);

        return;
    }

    try {
        $body = file_get_contents('php://input', false, null, 0, $engine->config['payload_bytes'] + 1);
        $assessment = $engine->submit($request, $body, $consent);
        echo json_encode(['decision' => $assessment->result['decision']], JSON_THROW_ON_ERROR);
    } catch (InvalidArgumentException|JsonException) {
        http_response_code(400);
    } catch (OverflowException) {
        http_response_code(429);
    }

    return;
}

$assessment = $engine->analyze($request, $consent);
// The response may contain a single-use challenge or a session cookie.
header('Cache-Control: private, no-store');
setcookie('outsynth', $assessment->session, [
    'secure' => true, 'httponly' => true, 'samesite' => 'Strict', 'path' => '/',
]);
if ($assessment->requiresBlocking()) {
    $engine->enforce($assessment);
    if ($assessment->result['decision'] === 'challenge') {
        echo $engine->collector($assessment);
    }

    return;
}

if ($request->path === '/api/orders') {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'allowed']);

    return;
}
echo '<main>Application content</main>' . $engine->collector($assessment);
