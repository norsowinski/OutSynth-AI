# Deployment, recovery and troubleshooting

Install Composer dependencies in a private application directory. The alpha requires schema 3. Back up the database before upgrading and keep the CLI and web processes on the same version. Set an absolute DSN for the web and CLI processes. Run database:migrate once before starting workers. If the private database is missing, verify the DSN and run system:check. SQLite suits low-write installations. For multiple workers with frequent writes, use InnoDB. The SQLite database directory needs private read and write access for the service account.

Serve only public/ and route /, /dashboard, /telemetry and /consent through index.php. The standalone router rejects unknown paths. Use the integration example for host application routes. Serve the JS module with a JavaScript MIME type and the binary as application/wasm. Restrict dashboard access, enable HTTPS and disable public error output. Check PHP session storage and HTTPS indicators when cookies fail. Set post_max_size and upstream limits to match approved import and payload budgets.

The standalone visitor page, dashboard and hardware lab request exclusion from search results. The PHP router also sends an X-Robots-Tag header. Serve public/robots.txt at the root of a dedicated OutSynth host. On a shared website, merge only the rules appropriate to that site. Keep pages accessible to search engines that need to read the noindex directive. Crawler preferences depend on cooperation. Protect administrative routes with authentication and network access controls.

If a session stays pending, check consent, same-origin cookies, the module URL, the CSP worker policy, the nonce lifetime and the collector response. Missing GPU or audio can be normal. Check benchmark budgets before increasing workloads. Inspect the active model's checksum and feature schema if inference falls back.

Schedule storage:cleanup daily. Review queued jobs and explicitly run model:run with a job ID. Use a single deployment process for schema changes. Keep configuration overrides and environment secrets under separate access controls. Pin OUTSYNTH_MODE=monitor to prevent dashboard settings from enabling enforcement. Keep private datasets and exported models outside the source tree. Use the [operator tutorial](../machine-learning/training.md) for transfers.

## Backup and restore

Pause writers before copying an SQLite database, including any associated journal files. Use a consistent native dump for InnoDB. Back up the application version and private configuration separately. Encrypt backups and restrict their access. Restore to a separate private database first, point a test process at the restored DSN and run database:migrate and system:check. Verify account access, active model, session records and retention settings before switching production traffic.

## Release verification

Run composer validate --strict, composer check, composer audit --locked, npm audit, npm run build and npm test. Run php benchmarks/evaluate.php and inspect the synthetic metrics. Check the rebuilt assets against the repository. Run the separate concurrency and database scripts against disposable installations. Review actual coverage, dependency notices, the threat model, secrets and the file list. Confirm a fresh production installation with Composer --no-dev. Document any unexecuted tests. A release needs explicit publication authorization.
