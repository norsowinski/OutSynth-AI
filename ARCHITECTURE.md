# OutSynth AI architecture

```mermaid
flowchart LR
    Request --> Engine
    Engine --> Session
    Session --> Challenge
    Challenge --> Collector
    Collector --> Telemetry
    Telemetry --> Engine
    Engine --> Detectors
    Detectors --> Rules
    Detectors --> Features
    Features --> Model
    Rules --> Hybrid
    Model --> Hybrid
    Hybrid --> Policy
    Policy --> Application
    Engine --> PDO
    PDO --> Dashboard
    Dashboard --> Reviewed
    Reviewed --> CLI
    CLI --> Model
```

The repository uses PSR-4 under src/. Contracts define extension points. Small related detectors share Detection/Rules.php. Engine coordinates request analysis and browser submissions. Storage/Database.php owns transactions and prefix expansion. MachineLearning contains mathematical operations, training, evaluation and persistence. The dashboard has a controller in Administration and a server-rendered view under dashboard/views. Public assets are built from client/src and client/wasm/source. Private state lives in a PDO database outside public/.

## Public integration

Construct Engine with Config and an optional Storage implementation, or call Engine::fromConfig with an operator-owned file. RequestContext::fromGlobals reads network and header metadata, the path without query parameters, and the visitor cookie. Pass an application-normalized route when routing uses rewritten paths.

Engine::analyze returns an Assessment with session, challenge and result. Analysis records state but leaves HTTP output to the host. Call pending() for missing telemetry and requiresBlocking() for a block, challenge or rate limit. enforce() renders the configured response. A challenge also needs collector() on the response page. The grant applies only to the issuing route. collector() renders a same-origin script tag when a challenge exists. submit() validates a bounded JSON body and returns the fresh assessment. withdraw() removes the session's telemetry, challenges, assessment history and corresponding sample.

- Login and registration should check the decision before checking credentials or creating a user. Protect the corresponding route prefixes.
- Contact and checkout forms should run the policy before sending mail or writing an order. Use the host's authentication, CSRF and transaction controls.
- For an API, use the same analysis and enforce 429 or 403 in the API's response format. Configure missing telemetry for clients that cannot execute scripts.
- For existing applications, initialize once per request and set the session cookie before headers are sent. Serve /outsynth.js and /outsynth-benchmark.wasm locally. The sample front controller includes the full browser endpoint and consent hooks.

registerDetector replaces an existing slot with a Detector returning Signal. See [custom detector](examples/custom-detector.php). A handler receives request, data, old, fresh, fingerprint, prior, network, hits, session and profile. Keep evidence limited to safe summaries. Detector exceptions produce a failed signal. Register a PolicyHandler for custom high-risk decisions. A trusted application can supply a custom Classifier through loadModel. Built-in Model objects must match the validated active registry record. Its predict method receives the ordered nullable feature vector and returns a finite score in [0,1]. External classifiers are the integrating application's responsibility.

The registry starts empty. The operator owns data collection and labeling. Native training and import verification run from the CLI. Local reproduction checks the dataset digest, model architecture, preprocessing and weights before replacing imported metrics. A separate operator action promotes a validated model. See [training and transfer](docs/machine-learning/training.md).

## Scoring

For each enabled detector let w = min(weight, max), q = quality for successful results and zero otherwise, and v = min(1, observed value / threshold). The raw contribution is w × q × v. For each group with positive total S, scale its members by min(1, group cap / S). Unconfigured groups have no cap.

Base risk = 100 × sum of scaled contributions / sum of enabled weights. Coverage = sum of w × q / sum of enabled weights. Both are zero when total weight is zero. A missing signal earns zero contribution. Coverage below the configured minimum or absence of evidence yields inconclusive.

When both WebDriver and a headless signature are observed, the corroboration term adds (100 − base risk) × scoring.corroboration × automation fraction × support. The automation fraction is the scaled automation contribution divided by its maximum. Support is the largest equivalent fraction among positive GPU, Canvas, behavior and frequency outcomes. A direct automation outcome plus persistent session behavior can also qualify, using the behavior fraction as support. The engine applies the larger adjustment once. Set scoring.corroboration to zero to disable the interaction.

In monitor mode with a valid active model and positive AI weight, risk = (rules × rule weight + 100 × output × AI weight) / (rule weight + AI weight). Otherwise use rules. The result includes raw value, status, threshold outcome, contribution, quality, explanation, evidence and detector duration. The model output is uncalibrated. Low, medium and high thresholds apply after coverage checks.

## Session evidence

With logging and behavior enabled, the engine reads up to 24 earlier navigation records within evidence_seconds (default 120, valid range 1–3600). Collector submissions are excluded. The summary contains request count, mean interval and population standard deviation in seconds, regularity, cycle length and rejected submissions. Route sequences stay in the local calculation. A cycle needs three repeats of a two- to four-route pattern with at least two distinct routes. Persistent evidence requires at least eight identical positive intervals of at most ten seconds plus a cycle or at least three rejected submissions. Rejections use a fixed bucket of the same duration. A bucket boundary can split a sequence.

Single-page polling alone lacks the additional support. Pointer timing requires at least 12 moves and excludes touch and visibility transitions. The session summary is absent when logging or behavior is disabled. Browser evidence expires after refresh_seconds plus challenge_seconds. The server compares fingerprints over the same retained fields and cancels outstanding challenges when consent is withdrawn.

## Policy order

Excluded paths, unprotected paths and allowlisted networks take precedence. Monitor records without interference. In enforcement modes, denylisted addresses block first. Rate limiting checks the fixed-window counter. Challenge mode honors a recent verification according to challenge_pass. Pending or inconclusive results use missing. Risk-based block mode requires a high rule score and positive automation and persistent behavior contributions. High-risk assessments without that support fall back to monitoring. Operators control custom policies separately.

## Storage

Tables use the validated outsynth_ prefix by default. Schema migrations 001, 002 and 003 track versions in schema_version. Sessions store the token digest, activity clocks, current fingerprint, selected telemetry and review label. Requests hold assessment JSON, decision, category and risk. The recorded column breaks ties between requests in the same second. Schema 3 binds challenges and verification grants to the issuing route digest. Challenges and requests cascade on session deletion. Limits use a composite bucket key. Audit, admins and settings hold operational state. Reference_data stores local collections. Samples carry dataset membership. Models hold JSON and checksums, active_model tracks promotion and rollback, and jobs track training state.

Request writes and telemetry submission use prepared statements. SQLite has a five-second busy timeout. MySQL and MariaDB use InnoDB. Migrations should run under one deployment process because MySQL DDL commits implicitly.
