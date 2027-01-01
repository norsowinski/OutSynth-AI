# Contributing to OutSynth AI

Read the [architecture guide](ARCHITECTURE.md) and [security policy](SECURITY.md). Install development tools with `composer install` and `npm ci --ignore-scripts`. Use a disposable database for every experiment. Run `composer check` for PHP style, static analysis and tests. Use `php benchmarks/evaluate.php` for synthetic evaluation. Rebuild the collector with `npm run build`, install Playwright browsers with `npx playwright install chromium firefox webkit` and run `npm test`. The browser test server creates a separate SQLite file in storage/.

Provide a focused patch, reproduction instructions, regression cases and the observed results. Update the relevant English documentation and include attribution for dependency changes. Use synthetic fixtures with explicit provenance. Operators and contributors can run the [voluntary measurement procedure](docs/architecture/hardware-lab.md) in their own installations. Keep datasets, measurements, trained models, visitor data and credentials private. Follow SECURITY.md for sensitive issues.

Contributions to original source are licensed under MIT.
