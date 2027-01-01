# Security and threat model

OutSynth AI processes untrusted request headers, browser messages and imported data. A visitor can falsify browser properties and automate JavaScript. A valid nonce confirms a session-bound exchange. Verification is scoped to the initiating route and needs both browser and Canvas integrity fields. It cannot establish human identity. Use independent authentication, application authorization, CSRF controls and abuse prevention.

## Deployment boundaries

- Bind the dashboard to a private administration network or gateway. Require HTTPS and configure the web server to set HTTPS=on for trusted TLS termination. Limit public files to public/. Keep storage, configuration, backups and exports private.
- Configure trusted_proxies only for validated upstream networks. The resolver walks X-Forwarded-For from right to left while the peer is trusted. Strip untrusted forwarding headers at the edge. Verify crawler ownership independently before adding a range to allow.
- The admin account uses password_hash and password_verify, a regenerated strict session, an agent digest, an absolute 30-minute lifetime and a CSRF token. All accounts have administrator authority. Login attempts are limited to eight per address per five-minute window. Restrict access to the CLI.
- Visitor tokens and challenge nonces use random_bytes. Telemetry has a size limit, a versioned allowlist, finite numeric bounds, timestamp checks and a per-address submission limit. Challenge consumption and telemetry writes share a transaction. The rate window uses atomic upserts.
- Keep production error display disabled. Apply upstream request-size and connection limits. Protect against distributed flooding and shared-address lockouts with host-level controls. Review administrative actions in the audit log.
- Treat dataset provenance and local model files as operator-controlled. Imported weights remain quarantined until local training reproduces the artifact and passes validation. A checksum detects accidental corruption. A database administrator can replace both data and checksums. Protect database credentials and verify backups independently.

- Set OUTSYNTH_MODE=monitor to pin monitoring above saved dashboard settings. Keep privileged CLI access private. Use isolated databases for synthetic training and demonstrations.

See the [alpha security audit](docs/implementation/security-audit.md) for verified corrections and residual risk.

## Known limitations

Risk-based blocking requires direct automation evidence, persistent session behavior and a high rule score. Models run only in monitor mode. Explicit administrative policies retain independent effects. In particular, a missing-data policy can deny access even when the evidence is inconclusive. The [repeated-request stress test](docs/implementation/synthetic-evaluation.md) demonstrates false positives among matched human and automated observations.

Challenge mode can be satisfied by scripted clients that implement the protocol. Fixed-window limits allow bursts at boundaries. IP-based decisions can affect users behind shared gateways. Risk can change when a browser updates or restricts APIs. Assessments and audit entries may contain sensitive operational information. The dashboard uses one privilege level. Use secure session storage and remove revoked sessions from the PHP session store.

Report suspected vulnerabilities privately to the deployment owner or repository maintainer. Provide a minimal reproduction, version and impact with sensitive data removed. Avoid publishing live credentials, fingerprints or production logs.
