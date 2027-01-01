# OutSynth AI 0.1.0-alpha security audit

This review covered first-party code, local configuration, browser behavior, storage and dependency metadata. It used synthetic requests and isolated databases. No production service was targeted.

| Finding | Correction | Verification |
|---|---|---|
| A direct Model object could bypass registry checks. | Engine::loadModel requires the active, validated registry entry and matching serialization. Inference reloads that entry so deactivation takes effect. | ReleaseRegressionTest rejects untrained and modified objects and checks deactivation. |
| A challenge grant could apply to unrelated protected paths. Minimal submissions could satisfy verification. | Schema 3 stores the issuing path digest. Verification requires browser data and the randomized Canvas output field. | ReleaseRegressionTest checks incomplete evidence, expiry and cross-route access. |
| A deferred read could race a concurrent session change. | Submission and withdrawal lock the session before nonce use. The transaction rolls back failed writes. Older challenges cannot overwrite a later collection. | Eight concurrent writers, replay checks, forced insert failure and superseded submissions. |
| Consent actions lacked a dedicated token. | The sample endpoint validates a SameSite cookie and form token, method and origin metadata. Withdrawal invalidates outstanding challenges. | Browser tests check forged consent and withdrawal. |
| The fallback collector could run after cancellation or post to an external URL. | The collector verifies origin, rejects redirects, checks cancellation and bounds worker and fallback execution. | Browser tests cover cancellation, a rejected external endpoint, worker timeout and restricted APIs. |
| Private files could be placed under a public document root. | SQLite rejects public paths and URI-style file names. The example router restricts exposed routes and requires HTTPS except on loopback development. | Storage tests and browser requests for private paths. |
| Administrative session reuse and revocation needed checks. | Strict sessions, rotation after login, revocation on account removal or agent changes, expired cookies on logout, CSRF and per-address throttling. | DashboardTest and browser session checks. |
| Administrative storage settings could retain connection metadata during a merge. | Persist only explicitly allowed storage controls. Export endpoints require login. | DashboardTest checks the saved settings and rendered HTML for a private fixture value. |
| Dataset imports allowed incompatible provenance and the reserved review name. | Reserve reviewed, check source and size under a transaction, reject duplicate IDs and invalid labels, and exclude pending samples. | Rollback, provenance and pending-label tests. |
| Independent evaluation could reuse training data. | Check the original dataset digest and reject overlap by group. Use validation for selection and test data for reporting. | Model lifecycle tests and a clean CLI installation. |
| Model metadata, shapes and input ranges needed stronger checks. | Validate model layout, tensor dimensions, metadata required for activation, finite input and bounded counters. | Malformed model and telemetry regressions. |
| An invalid entry could interrupt dashboard model history. | Render an integrity error for the affected entry and continue rendering other sections. | DashboardTest checks corrupt history and absence of an activation button. |
| Equivalent IPv6 spellings and overly broad proxy settings could undermine address checks. | Canonicalize addresses and reject trusted proxy /0 ranges. Keep ingress address selection independent of arbitrary forwarding headers. | Proxy chain and canonical address rate tests. |
| A table prefix could reach PDO without Config validation. | Validate the identifier at the database boundary. Bind data with prepared statements. | Invalid direct prefix, transactional import and query tests. |

## Residual risk

JavaScript, browser hashes and origin claims are under client control. A challenge establishes protocol continuity. It cannot prove the identity of a visitor or independently verify the rendering. A stolen cookie can still be reused until expiry. The administration system has one privilege level. Log access and TLS termination need separate deployment validation.

The IP counter uses fixed windows, so traffic can burst at window boundaries. Shared addresses can cause collateral throttling. Distributed rate limiting, independent crawler identity, adversarial ML testing, sustained resource exhaustion and production penetration testing remain open. Local model integrity checks assume control of the database and application files. A malicious administrator could falsify labels or evidence.

Run behind a private administrative gateway and retain application authentication and authorization. Keep private storage, backups, logs, exports and secrets outside the web root. No public security claim follows from the local test results.
