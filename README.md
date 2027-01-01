# OutSynth AI — Detect the synthetic.

> An open-source, self-hosted, trainable bot detection framework with native PHP machine learning, browser fingerprinting, behavioral analysis, and hardware profiling.

**OutSynth AI ships without pretrained models, empirical datasets, hardware reference measurements or administrator credentials.** Each installation builds its own detection capability. Operators and contributors collect, label, validate and manage their data locally. Synthetic data is exclusively for tests, demonstrations, simulations and development validation.

Version 0.1.0-alpha starts in monitor mode with consent-gated browser collection, rules-only scoring and an empty model registry. Detection depends on configuration, available evidence and the quality of locally collected training data. Automated blocking is experimental and disabled by default. See the [release verification report](docs/implementation/final-release-report.md) for test results and limitations.

![OutSynth AI dashboard showing session counts, seven days of requests and observed risk categories](docs/images/dashboard.png)

*Dashboard overview with synthetic test traffic in monitor mode.*

## Quick start

Use PHP 8.3 or later with PDO, sessions and either pdo_sqlite or pdo_mysql. Use Composer 2 to install the autoloader. The prebuilt collector and WebAssembly module are included. Node, npm, PHPUnit and browser binaries are development tools.

From the repository root, run these commands in order.

```sh
composer install --no-dev --optimize-autoloader
php bin/outsynth install
php bin/outsynth config:validate
php bin/outsynth system:check
php bin/outsynth admin:create operator
php -S 127.0.0.1:8080 -t public public/index.php
```

The account command reads one password line from standard input. Supply a unique 14–72 byte password using a password manager or a secret pipe. Interactive terminals may echo stdin. There is no default administrator. Open [the local visitor page](http://127.0.0.1:8080/) and select **Allow browser checks**. Sign in to [OutSynth Dashboard](http://127.0.0.1:8080/dashboard) and open **Session explorer**. Expand the timeline to see the initial pending request and subsequent assessment.

Use the built-in server only for local testing. For deployment, serve only public/ over HTTPS. See [deployment and recovery](docs/development/deployment.md).

## Configuration and storage

SQLite uses storage/outsynth.sqlite by default. For MySQL or MariaDB, create a private database and set the following process environment variables before installation.

```text
OUTSYNTH_DSN=mysql:host=127.0.0.1;dbname=outsynth;charset=utf8mb4
OUTSYNTH_USER=outsynth
OUTSYNTH_PREFIX=outsynth_
```

Supply `OUTSYNTH_PASSWORD` through the deployment's secret manager. The .env.example file documents variables. PHP reads the process environment directly. Defaults in config/outsynth.php are merged with application overrides, saved dashboard settings and finally environment overrides. Lists replace earlier lists. Use OUTSYNTH_MODE to pin an operating mode. Run `php bin/outsynth config:validate` and `php bin/outsynth system:check` after migration.

## PHP integration

In an existing Composer application, use `outsynth/outsynth-ai` with a local Composer path repository. Load your application's vendor/autoload.php and import the classes below. The package includes a CLI under vendor/bin/outsynth. Use an absolute private DSN shared by CLI and HTTP.

```php
use OutSynth\Engine;
use OutSynth\Http\RequestContext;

$engine = Engine::fromConfig(__DIR__ . '/config/outsynth.php');
$assessment = $engine->analyze(RequestContext::fromGlobals(), $hasConsent);
setcookie('outsynth', $assessment->session, [
    'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict',
]);
if ($assessment->requiresBlocking()) {
    $engine->enforce($assessment);
    if ($assessment->result['decision'] === 'challenge') {
        echo $engine->collector($assessment);
    }
    return;
}
echo $engine->collector($assessment);
```

Pass a server-side consent decision as $hasConsent. Expose the bounded POST endpoint and same-origin collector assets shown in [the integration example](examples/integration.php). Make policy decisions before protected operations. For monitor mode, inspect $assessment->result and continue. See [architecture and the public API](ARCHITECTURE.md) for login, registration, contact forms, API and checkout patterns.

## Detection and response

The collector measures browser properties, Canvas, WebGL, CPU workloads and aggregate interactions. Offline audio is opt-in. The server combines independent evidence with HTTP, local network data and request frequency. Per-detector settings cover enablement, weight, threshold, maximum and correlation group. Coverage below 50% is inconclusive. The default medium and high thresholds are 30 and 65. These are illustrative settings. The optional corroboration term combines WebDriver, a headless signature and contextual evidence. The [detection audit](docs/implementation/detection-audit.md) reports synthetic recall and a matched-profile false positive.

Monitor, block, challenge, rate_limit and custom modes operate on the server. Missing telemetry has its own policy. Challenge completion validates a protocol exchange. Use the dashboard simulator to inspect how weights and coverage affect scores. See [telemetry and hardware](docs/architecture/telemetry.md) and [security](SECURITY.md).

The default 120-second window considers at most 24 prior navigations. Risk-based blocking requires direct automation evidence, persistent session behavior and a high rule score. Models run only in monitor mode. Explicit deny lists, challenge and missing-data settings can independently deny access. The [synthetic evaluation](docs/implementation/synthetic-evaluation.md) documents the measured trade-offs.

## Voluntary hardware measurements

Open `/lab.html` on a local or HTTPS installation. The contributor chooses when to run the production workloads, reviews the results and exports a file manually. Use `php bin/outsynth hardware:record < measurement.json` or `php bin/outsynth hardware:record csv < measurement.csv` to import one unverified run. See the [lab procedure](docs/architecture/hardware-lab.md) before collecting samples.

## OutSynth ML

The pure PHP engine trains a logistic baseline or a configurable dense network with 64, 32 and 16 default hidden units. It standardizes training-only features, adds missing-value masks and evaluates grouped holdouts. With a validated active model, the default hybrid gives equal weight to rules and model output. Unavailable or corrupt models trigger rule fallback.

```sh
php bin/outsynth dataset:export reviewed > /private/outsynth/reviewed.json
php bin/outsynth model:train reviewed '{"type":"logistic","epochs":25}'
php bin/outsynth model:train reviewed '{"type":"neural_network","hidden":[16,8],"epochs":25}'
php bin/outsynth model:list
php bin/outsynth model:evaluate LOGISTIC_ID
php bin/outsynth model:evaluate NETWORK_ID
php bin/outsynth model:activate LOGISTIC_ID
php bin/outsynth model:activate NETWORK_ID
php bin/outsynth model:rollback
php bin/outsynth model:deactivate
```

Use [OutSynth Dashboard](docs/development/dashboard.md) to review sessions and label them from independent observations before training. Replace the IDs with the values printed by each training command. Each split requires both classes. Only locally validated models can be activated. The dashboard queues training for `php bin/outsynth model:run JOB_ID`. See the [operator tutorial](docs/machine-learning/training.md) for grouped training, independent evaluation and model transfer.

## Tests and benchmarks

Use a disposable installation for synthetic exercises. For a demonstration, run `php bin/outsynth dataset:generate demo 1000 42` and substitute `demo` for `reviewed` in the training commands.

```sh
composer install
composer check
php tests/Integration/concurrency.php
npm ci --ignore-scripts
npm run build
npx playwright install chromium firefox webkit
npm test
php bin/outsynth simulate 10000 42
php bin/outsynth benchmark 500
php benchmarks/evaluate.php
php benchmarks/sessions.php
php bin/outsynth compare 1000 4404
```

The test server uses a separate SQLite file and port 8765. The benchmark uses an in-memory database. The [roadmap](ROADMAP.md) tracks limitations. Hardware comparisons remain experimental and require independently verified measurements. Automation can evade detection, and genuine visitors can produce suspicious signals.

## Privacy and license

Website operators are responsible for lawful processing, applicable disclosures and consent, retention, data rights and automated decisions. The software is provided AS IS under the [MIT license](LICENSE). See [privacy](PRIVACY.md), [disclaimer](DISCLAIMER.md), [third-party notices](THIRD_PARTY_NOTICES.md) and [contributing](CONTRIBUTING.md).

OutSynth AI is developed by [Norbert Sowinski](https://github.com/norsowinski).

Copyright (c) 2027 Norbert Sowinski
