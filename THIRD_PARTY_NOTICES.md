# OutSynth AI third-party notices

The production package requires PHP 8.3+ and PDO with a supported local database driver. Composer generates the loader. No third-party PHP library, JavaScript framework, model, font or browser binary is shipped with the application. The Wasm binary is compiled from the project's own WAT.

This inventory covers development tools. The final Alpha review checked 61 Composer development packages and six npm lockfile entries, including the optional macOS dependency. Versions and project links come from the installed package metadata and lockfiles. The copyright column reproduces the attribution from each package's LICENSE. The package license and any accompanying NOTICE govern redistribution. Keep those files with any redistributed dependencies. MIT requires copyright and permission notices. BSD-3-Clause requires the copyright, terms and disclaimer, including in binary distribution materials, and restricts endorsement. Apache-2.0 requires the license, applicable notices and identification of modified files.

## PHP tooling

PHPUnit, Sebastian, Phar-IO, Theseer, and the coverage libraries provide test execution and reporting. PHPStan performs static analysis. PHP CS Fixer formats source. Composer helpers, Symfony components, PSR interfaces, ReactPHP, and supporting packages provide process, filesystem, console, parser and configuration utilities. The actual dependency graph is in composer.lock.

| Package | Version | License | Copyright |
|---|---|---|---|
| [clue/ndjson-react](https://github.com/clue/reactphp-ndjson) | v1.3.0 | MIT | 2016 Christian Lück |
| [composer/pcre](https://github.com/composer/pcre) | 3.4.0 | MIT | 2021 Composer |
| [composer/semver](https://github.com/composer/semver) | 3.6.2 | MIT | 2015 Composer |
| [composer/xdebug-handler](https://github.com/composer/xdebug-handler) | 3.1.1 | MIT | 2017 Composer |
| [ergebnis/agent-detector](https://github.com/ergebnis/agent-detector) | 3.0.0 | MIT | 2026 Andreas Möller |
| [evenement/evenement](https://github.com/igorw/evenement) | v3.0.2 | MIT | 2011 Igor Wiedler |
| [fidry/cpu-core-counter](https://github.com/theofidry/cpu-core-counter) | 1.5.0 | MIT | 2022 Théo FIDRY &lt;theo.fidry@gmail.com&gt; |
| [friendsofphp/php-cs-fixer](https://github.com/PHP-CS-Fixer/PHP-CS-Fixer) | v3.95.33 | MIT | 2012+ Fabien Potencier, Dariusz Rumiński |
| [nikic/php-parser](https://github.com/nikic/PHP-Parser) | v5.10.0 | BSD-3-Clause | 2011, Nikita Popov |
| [phar-io/manifest](https://github.com/phar-io/manifest) | 2.0.4 | BSD-3-Clause | 2016-2019 Arne Blankerts &lt;arne@blankerts.de&gt;, Sebastian Heuer &lt;sebastian@phpeople.de&gt;, Sebastian Bergmann &lt;sebastian@phpunit.de&gt;, and contributors |
| [phar-io/version](https://github.com/phar-io/version) | 3.2.1 | BSD-3-Clause | 2016-2017 Arne Blankerts &lt;arne@blankerts.de&gt;, Sebastian Heuer &lt;sebastian@phpeople.de&gt; and contributors |
| [phpstan/phpstan](https://phpstan.org/) | 2.4.1 | MIT | 2016 Ondřej Mirtes / 2025 PHPStan s.r.o. |
| [phpunit/php-code-coverage](https://github.com/sebastianbergmann/php-code-coverage) | 12.5.12 | BSD-3-Clause | 2009-2026, Sebastian Bergmann |
| [phpunit/php-file-iterator](https://github.com/sebastianbergmann/php-file-iterator) | 6.0.2 | BSD-3-Clause | 2009-2026, Sebastian Bergmann |
| [phpunit/php-invoker](https://github.com/sebastianbergmann/php-invoker) | 6.0.0 | BSD-3-Clause | 2011-2025, Sebastian Bergmann |
| [phpunit/php-text-template](https://github.com/sebastianbergmann/php-text-template) | 5.0.1 | BSD-3-Clause | 2009-2026, Sebastian Bergmann |
| [phpunit/php-timer](https://github.com/sebastianbergmann/php-timer) | 8.0.0 | BSD-3-Clause | 2010-2025, Sebastian Bergmann |
| [phpunit/phpunit](https://github.com/sebastianbergmann/phpunit) | 12.5.52 | BSD-3-Clause | 2001-2026, Sebastian Bergmann |
| [psr/container](https://github.com/php-fig/container) | 2.0.2 | MIT | 2013-2016 container-interop / 2016 PHP Framework Interoperability Group |
| [psr/event-dispatcher](https://github.com/php-fig/event-dispatcher) | 1.0.0 | MIT | 2018 PHP-FIG |
| [psr/log](https://github.com/php-fig/log) | 3.0.2 | MIT | 2012 PHP Framework Interoperability Group |
| [react/cache](https://github.com/reactphp/cache) | v1.2.0 | MIT | 2012 Christian Lück, Cees-Jan Kiewiet, Jan Sorgalla, Chris Boden, Igor Wiedler |
| [react/child-process](https://github.com/reactphp/child-process) | v0.6.7 | MIT | 2012 Christian Lück, Cees-Jan Kiewiet, Jan Sorgalla, Chris Boden, Igor Wiedler |
| [react/dns](https://github.com/reactphp/dns) | v1.14.0 | MIT | 2012 Christian Lück, Cees-Jan Kiewiet, Jan Sorgalla, Chris Boden, Igor Wiedler |
| [react/event-loop](https://github.com/reactphp/event-loop) | v1.6.0 | MIT | 2012 Christian Lück, Cees-Jan Kiewiet, Jan Sorgalla, Chris Boden, Igor Wiedler |
| [react/promise](https://github.com/reactphp/promise) | v3.3.0 | MIT | 2012 Jan Sorgalla, Christian Lück, Cees-Jan Kiewiet, Chris Boden |
| [react/socket](https://github.com/reactphp/socket) | v1.17.0 | MIT | 2012 Christian Lück, Cees-Jan Kiewiet, Jan Sorgalla, Chris Boden, Igor Wiedler |
| [react/stream](https://github.com/reactphp/stream) | v1.4.0 | MIT | 2012 Christian Lück, Cees-Jan Kiewiet, Jan Sorgalla, Chris Boden, Igor Wiedler |
| [sebastian/cli-parser](https://github.com/sebastianbergmann/cli-parser) | 4.2.1 | BSD-3-Clause | 2020-2026, Sebastian Bergmann |
| [sebastian/comparator](https://github.com/sebastianbergmann/comparator) | 7.1.9 | BSD-3-Clause | 2002-2026, Sebastian Bergmann |
| [sebastian/complexity](https://github.com/sebastianbergmann/complexity) | 5.0.1 | BSD-3-Clause | 2020-2026, Sebastian Bergmann |
| [sebastian/diff](https://github.com/sebastianbergmann/diff) | 7.0.2 | BSD-3-Clause | 2002-2026, Sebastian Bergmann |
| [sebastian/environment](https://github.com/sebastianbergmann/environment) | 8.1.2 | BSD-3-Clause | 2014-2026, Sebastian Bergmann |
| [sebastian/exporter](https://github.com/sebastianbergmann/exporter) | 7.0.3 | BSD-3-Clause | 2002-2026, Sebastian Bergmann |
| [sebastian/global-state](https://github.com/sebastianbergmann/global-state) | 8.0.5 | BSD-3-Clause | 2001-2026, Sebastian Bergmann |
| [sebastian/lines-of-code](https://github.com/sebastianbergmann/lines-of-code) | 4.0.1 | BSD-3-Clause | 2020-2026, Sebastian Bergmann |
| [sebastian/object-enumerator](https://github.com/sebastianbergmann/object-enumerator) | 7.0.0 | BSD-3-Clause | 2016-2025, Sebastian Bergmann |
| [sebastian/object-reflector](https://github.com/sebastianbergmann/object-reflector) | 5.0.0 | BSD-3-Clause | 2017-2025, Sebastian Bergmann |
| [sebastian/recursion-context](https://github.com/sebastianbergmann/recursion-context) | 7.0.1 | BSD-3-Clause | 2002-2025, Sebastian Bergmann |
| [sebastian/type](https://github.com/sebastianbergmann/type) | 6.0.4 | BSD-3-Clause | 2019-2026, Sebastian Bergmann |
| [sebastian/version](https://github.com/sebastianbergmann/version) | 6.0.2 | BSD-3-Clause | 2013-2026, Sebastian Bergmann |
| [staabm/side-effects-detector](https://github.com/staabm/side-effects-detector) | 1.0.6 | MIT | 2024 Markus Staab |
| [symfony/console](https://github.com/symfony/console) | v7.4.28 | MIT | 2004-present Fabien Potencier |
| [symfony/deprecation-contracts](https://github.com/symfony/deprecation-contracts) | v3.8.1 | MIT | 2020-present Fabien Potencier |
| [symfony/event-dispatcher](https://github.com/symfony/event-dispatcher) | v7.4.17 | MIT | 2004-present Fabien Potencier |
| [symfony/event-dispatcher-contracts](https://github.com/symfony/event-dispatcher-contracts) | v3.8.1 | MIT | 2018-present Fabien Potencier |
| [symfony/filesystem](https://github.com/symfony/filesystem) | v7.4.28 | MIT | 2004-present Fabien Potencier |
| [symfony/finder](https://github.com/symfony/finder) | v7.4.28 | MIT | 2004-present Fabien Potencier |
| [symfony/options-resolver](https://github.com/symfony/options-resolver) | v7.4.22 | MIT | 2004-present Fabien Potencier |
| [symfony/polyfill-ctype](https://github.com/symfony/polyfill-ctype) | v1.37.0 | MIT | 2018-present Fabien Potencier |
| [symfony/polyfill-intl-grapheme](https://github.com/symfony/polyfill-intl-grapheme) | v1.44.1 | MIT | 2015-present Fabien Potencier |
| [symfony/polyfill-intl-normalizer](https://github.com/symfony/polyfill-intl-normalizer) | v1.43.0 | MIT | 2015-present Fabien Potencier |
| [symfony/polyfill-mbstring](https://github.com/symfony/polyfill-mbstring) | v1.44.1 | MIT | 2015-present Fabien Potencier |
| [symfony/polyfill-php80](https://github.com/symfony/polyfill-php80) | v1.43.0 | MIT | 2020-present Fabien Potencier |
| [symfony/polyfill-php81](https://github.com/symfony/polyfill-php81) | v1.38.1 | MIT | 2021-present Fabien Potencier |
| [symfony/polyfill-php84](https://github.com/symfony/polyfill-php84) | v1.43.0 | MIT | 2024-present Fabien Potencier |
| [symfony/process](https://github.com/symfony/process) | v7.4.28 | MIT | 2004-present Fabien Potencier |
| [symfony/service-contracts](https://github.com/symfony/service-contracts) | v3.8.1 | MIT | 2018-present Fabien Potencier |
| [symfony/stopwatch](https://github.com/symfony/stopwatch) | v7.4.25 | MIT | 2004-present Fabien Potencier |
| [symfony/string](https://github.com/symfony/string) | v7.4.28 | MIT | 2019-present Fabien Potencier |
| [theseer/tokenizer](https://github.com/theseer/tokenizer) | 2.0.1 | BSD-3-Clause | 2017 Arne Blankerts &lt;arne@blankerts.de&gt; and contributors |

## JavaScript and optional development tools

- [Playwright](https://github.com/microsoft/playwright), @playwright/test, playwright and playwright-core 1.58.2, Apache-2.0. Copyright Microsoft Corporation. Browser automation. The package NOTICE credits Puppeteer-derived code. Browser binaries are separate downloads with their own notices.
- [Prettier](https://github.com/prettier/prettier) 3.8.1, MIT. Copyright James Long and contributors. Development formatting.
- [WABT.js](https://github.com/AssemblyScript/wabt.js) 1.0.39, Apache-2.0. WebAssembly Binary Toolkit compilation and validation. See node_modules/wabt/LICENSE.
- [fsevents](https://github.com/fsevents/fsevents/blob/v2.3.2/LICENSE) 2.3.2, MIT. Optional macOS filesystem notifications. Copyright 2010–2020 Philipp Dunkel, Ben Noordhuis, Elan Shankar and Paul Miller.
- [Xdebug](https://github.com/xdebug/xdebug/blob/3.5.3/LICENSE) 3.5.3, Xdebug License 1.03. Copyright 2003–2022 Derick Rethans. Local coverage driver. Preserve its license and attribution if redistributing the driver.

The repository excludes development tools and caches. Review the installed package license files again after updates and before bundling any dependencies.
