# OutSynth AI — Detect the synthetic.

## Release verification

**Release** `v0.1.0-alpha` · **Local verification** 30 December 2026

> An open-source, self-hosted, trainable bot detection framework with native PHP machine learning, browser fingerprinting, behavioral analysis, and hardware profiling.

The public experimental Alpha provides a complete local collection, review, training and monitoring workflow. It ships with an empty model registry, no empirical datasets, no hardware reference measurements and no default credentials. Operators own their evidence, labels, models and evaluation. These distribution defaults meet the intended scope. Synthetic scenarios are for testing, demonstrations, simulation and development validation.

The project is distributed under the [MIT license](../../LICENSE). Copyright (c) 2026 Norbert Sowinski.

## Installation

Use PHP 8.3 or later in the PHP 8 series, PDO with SQLite or MySQL support, sessions and Composer 2. Run the following in a fresh private installation.

```sh
composer install --no-dev --optimize-autoloader
php bin/outsynth install
php bin/outsynth config:validate
php bin/outsynth system:check
php bin/outsynth admin:create operator
php -S 127.0.0.1:8080 -t public public/index.php
```

Provide a unique 14–72 byte administrator password on standard input. The built-in server is for local evaluation. For deployment, use HTTPS, private database storage and restricted dashboard access. Configure the same absolute DSN for CLI and HTTP. See the [installation and integration guide](../../README.md), [deployment guide](../development/deployment.md) and [PHP example](../../examples/integration.php).

## Operator workflow

| Area | Verified behavior |
|---|---|
| Configuration | Schema 3 initializes private storage. Monitor mode, consent and rules-only scoring are the defaults. Environment overrides take precedence over dashboard settings. |
| Collection | Same-origin, consent-gated telemetry covers browser properties, Canvas, WebGL, CPU workloads and interaction summaries. The voluntary lab supports local JSON and CSV exports. |
| Detection | Operators can change detector weights, thresholds, caps and enablement. The dashboard exposes session timelines, evidence coverage, decisions and contributions. |
| Data ownership | Operators label completed assessments and export reviewed data. Named datasets support validated JSON imports and exports. Local hardware collections support JSON and CSV round trips, including empty collections. |
| Training | Native PHP logistic and dense models use grouped splits, training-only preprocessing, missingness masks, bounded training and explicit validation. Operators can compare both on a separate dataset. |
| Model management | Training leaves the registry inactive. Exported models enter quarantine on import. Local reproduction checks the dataset digest and inference artifact, then replaces uploaded metrics. Activation, rollback and deactivation are separate actions. |
| Integration | The framework-independent API exposes analysis, collection, submission, response handling and withdrawal. The example protects the telemetry route and sends private, non-cacheable responses. |

Use the [dashboard guide](../development/dashboard.md), [training and transfer tutorial](../machine-learning/training.md), [hardware procedure](../architecture/hardware-lab.md) and [architecture](../../ARCHITECTURE.md) for the detailed workflows.

## Verification

The [synthetic evaluation](synthetic-evaluation.md) includes results from an earlier build. The following table covers the release candidate.

| Check | Local result |
|---|---|
| PHP 8.3.30, 8.4.15 and 8.5.0 | Each passed 78 PHPUnit tests with 517 assertions on Windows x64. |
| PHP coverage | Xdebug 3.5.3 measured 1,474 of 1,623 source lines (90.82%). Scoring 100%, ML 94.95%, detection 98.51%, HTTP/policy/engine 93.75%, hardware 93.66%, configuration 94.52%, administration 75% and storage 88.30%. |
| Browser checks | Chromium, Firefox and WebKit passed 39 checks with zero failures, retries or skips. The JS and Wasm build reproduced the existing artifacts byte for byte. |
| Storage | SQLite and isolated MySQL 8.4.7 and MariaDB 11.4.9 passed. The concurrency test accepted one challenge, rejected seven replays and accounted for all increments. |
| Quality | Strict Composer validation, PHP CS Fixer, PHPStan and the PHPUnit suite passed. Composer and npm reported zero vulnerability advisories at verification time. |
| Production installation | A clean Composer no-dev installation exercised two isolated databases, admin creation, dataset and hardware transfer, independent evaluation, activation, rollback, deactivation and local reproduction of an imported model. |

The four-model benchmark used fixed training, validation and test seeds. A rules-only replay with seed 42 reproduced 1,054 detections among 4,211 synthetic bots at the 65-point high threshold, or 25.03% recall. There were 1,578 abstentions among labeled observations. The repeated-request stress test detected three additional bots and flagged one additional human. Matched human and bot observations can produce identical high scores. These measurements describe the generator only.

## Dependencies and licensing

Composer production requirements are PHP and PDO. The production lock contains zero library packages. The 61 Composer development packages and six npm development entries, including optional macOS fsevents, match the version and license inventory in [THIRD_PARTY_NOTICES.md](../../THIRD_PARTY_NOTICES.md). PHPUnit, browser tooling, build utilities and coverage instrumentation are development-only. Training and inference use native PHP. The production browser loads local assets.

The release excludes installed dependencies, private storage, credentials, logs, local databases, model files and datasets. Keep operator exports outside the repository. The GitHub workflow includes checks for PHP, databases, browsers and dependencies. The results above come from local runs.

## Limits and readiness

Detection effectiveness depends on operator configuration, evidence availability and local training quality. Browser claims can be forged. A successful challenge confirms a protocol exchange. Shared IPs, privacy controls, accessibility tools and timing variance can distort evidence. Hardware similarity is experimental. A model checksum detects corruption, while local reproduction checks consistency with the supplied dataset. Neither establishes the truth of labels.

Automated blocking is disabled by default. Models run only in monitor mode. Explicit deny lists, challenge, missing-data and custom policies can still deny access. The [security notes](../../SECURITY.md), [privacy guide](../../PRIVACY.md) and [disclaimer](../../DISCLAIMER.md) describe operator responsibilities.

| Use | Assessment |
|---|---|
| Public experimental Alpha | Suitable for local development and controlled operator evaluation. |
| Controlled monitoring | Suitable for independent operator trials with appropriate access, privacy and retention controls. |
| Production monitoring | Requires deployment-specific testing, independent labels, load and recovery checks. |
| Automated blocking | Safety remains unverified. Keep disabled pending independent validation. |
| Stable release | Requires broader security, operational and platform validation. |

Interrupted training jobs require manual review. The dashboard has a single administrator role. See the [roadmap](../../ROADMAP.md) for future work.
