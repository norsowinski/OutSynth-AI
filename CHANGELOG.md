# Changelog

## 0.1.0-alpha — Experimental release candidate

The Alpha ships with empty model and reference collections. Operators can collect and label their own data, train native PHP models, and transfer validated models through local reproduction. Imported weights remain quarantined pending validation. Deployment environment overrides take precedence over dashboard settings. Empty hardware collections now round-trip through CSV. The PHP integration example checks the telemetry method, origin context and content type.

The dashboard adds a supervised training workflow, voluntary hardware lab, session summaries and synthetic comparisons. Schema 2 extends the feature vector with five session fields while preserving schema 1. Models run only in monitor mode. Risk-based blocking requires direct and persistent evidence. See [final verification](docs/implementation/final-release-report.md).

Schema 3 introduces route-scoped verification. Local model loading checks the registry. Evaluation rejects training group overlap. The dashboard adds loss charts and accessible tables. Scoring exposes configurable corroboration and the simulator reports abstention. See the [release notes](RELEASE_NOTES.md) and [synthetic evaluation](docs/implementation/synthetic-evaluation.md).

## 0.1.0 — Development build

Initial local PHP engine, two schema migrations, consent-gated telemetry, rendering and CPU workloads, experimental hardware references, network classification, policy modes, native logistic regression and dense networks, CLI, dashboard and automated tests.
