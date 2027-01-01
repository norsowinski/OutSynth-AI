# OutSynth AI 0.1.0-alpha

**Detect the synthetic.**

This self-hosted, trainable Alpha starts in monitor mode without pretrained models, empirical datasets, hardware references or default administrator credentials. It includes a PHP engine, a same-origin browser collector, bounded JavaScript and WebAssembly benchmarks, native logistic regression and dense networks, and an authenticated dashboard.

## Changes since the development build

- Operators can collect and label sessions, compare native models, and transfer a model by reproducing training locally. Validation and activation are separate actions.
- Session analysis uses bounded recent evidence. The hardware lab supports voluntary measurement and private export. Environment-pinned monitor mode takes precedence over saved dashboard configuration.
- Schema 3 binds verification to the original protected path. Submission and withdrawal share a session write lock. The sample app checks consent tokens, enforces HTTPS outside local development and rejects unknown paths.
- The model registry verifies local training evidence, integrity and activation. Independent evaluation rejects reused training groups. Validation selects the model and the test set reports performance.
- Rules now expose a configurable corroboration contribution. The simulator reports inconclusive assessments separately. The dashboard displays training and validation loss with a numerical table.
- Expanded automated tests cover authentication, consent, transaction failure, repeated challenges, training math, unsafe imports and browser restrictions.

## Upgrade

Back up the private database and configuration. Stop writers, install with `composer install --no-dev --optimize-autoloader`, run `php bin/outsynth database:migrate` once and check `php bin/outsynth system:check`. Review the active model, routes, consent settings and new scoring behavior before restarting traffic. Earlier verification grants have no route binding and must be renewed.

## Limits

The rules caught 25.03% of synthetic bots at the high threshold. Identical observations can describe a human or automation. Hardware comparisons and automated blocking remain experimental. Review the [final release report](docs/implementation/final-release-report.md) and [security audit](docs/implementation/security-audit.md) before deployment.

Released under the [MIT license](LICENSE). Copyright (c) 2026 Norbert Sowinski.
