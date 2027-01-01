# Privacy and data handling

OutSynth AI runs on the operator's infrastructure. Browser checks require affirmative consent by default. The example uses a session consent cookie, a separate CSRF token and an explicit withdrawal form. Integrators should supply the consent decision from their own policy and check it on both analysis and submission. A missing decision disables browser collection. The server still handles request metadata and security counters.

| Category | Purpose | Default storage |
|---|---|---|
| Request headers and path | Header consistency and routing | Sanitized path, detector outcomes, risk and decision |
| IP and forwarding | Network classification and request frequency | Hashed window key, no raw IP in requests |
| Browser | UA, client hints, platform, language, timezone, screen, touch, CPU count, memory and API support | Selected browser fields and fingerprint digest |
| Plugins, MIME types and permissions | API consistency | Excluded from stored browser data unless raw is enabled |
| Canvas and fonts | Rendering stability | Assessment outcome |
| WebGL | Renderer and shader compatibility | Selected GPU data, excluding extensions by default |
| CPU | Timing and workload comparison | Aggregate benchmark results |
| Interaction | Pointer motion, click and touch counts, scroll and keyboard timing, visibility and navigation | Aggregates only |
| Session evidence | Request cadence, navigation patterns and protocol failures | Windowed summary in the assessment and hashed rejection buckets |
| Voluntary lab | Local performance measurements and independently supplied device metadata | Manual export and operator import only. Separate study retention applies. |
| Offline audio | Signal processing consistency | Disabled by default |
| Administrative activity | Account and configuration auditing | Action, time and subject |
| Reviewed samples and models | Local supervised training | Feature rows, labels, metadata and weights |

The collector rejects cross-origin endpoints and redirects. It never reads typed characters, form values, clipboard data, authentication tokens or private messages. It uses no microphone. It sends telemetry only to the configured same-origin deployment endpoint. Browser hashes, session identifiers and IP-derived keys can still be personal data.

privacy.fields controls categories. privacy.browser_fields controls browser properties. storage.fields selects persisted categories. storage.raw retains additional diagnostics within those categories. storage.ip supports omit, truncate (IPv4 /24 and IPv6 /64) and raw. storage.logging controls request and audit writes. Disabling logging still permits session state and counters. The browser consent flag is independent of these settings.

Default retention is 30 days for sessions and requests, 90 for audit and 180 for samples. Expired challenges and counters are eligible for cleanup immediately. Run `php bin/outsynth storage:cleanup` on a schedule. Opportunistic cleanup also runs during traffic. Jobs, model history, exports and backups need operator review. Withdrawal clears the related session telemetry, requests, challenges and reviewed sample. Copies in named datasets, exports, backups and trained weights require separate handling. Model validation on another installation requires a private copy of the original dataset. Apply the same access and retention rules to that copy.

Operators should document their lawful basis, purposes, recipients, consent requirements, retention and rights procedures. Review applicable GDPR, ePrivacy and other obligations based on the processing and people affected. Provide access, correction, erasure and objection mechanisms as applicable. Assess automated decisions and the need for human review. See the [disclaimer](DISCLAIMER.md).
