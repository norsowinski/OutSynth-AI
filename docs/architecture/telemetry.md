# OutSynth Telemetry Protocol v1

The initial request can be pending. With consent, the engine creates a random 256-bit session token and a separate random 256-bit challenge nonce. The session cookie is HTTP-only and SameSite Strict. The server stores its digest. The collector posts JSON to the local endpoint with version, nonce, issued and data. The timestamp is the exact server issue second. The server checks its own clock and atomically deletes the matching unused nonce within the submission transaction. A mismatch, expired challenge, replay or superseded submission fails. Verification requires browser data and an integrity rendering field. The grant is scoped to the issuing route. The default lifetime is 90 seconds.

The collector runs when telemetry is pending or verification is requested. It refreshes after 900 seconds on the next page. It uses a five-second cancellation deadline. An application can dispatch outsynth:withdraw on document to abort active collection, then invoke its server withdrawal hook. A submission reports outsynth:complete or outsynth:error. Individual unavailable capabilities can emit outsynth:unavailable. Browser security restrictions can suppress any of these signals.

## Rendering and identity

The deterministic 280 × 100 Canvas challenge draws Unicode text in two fonts, a gradient, translucent compositing, shadow and a fractional circle. Two pixel buffers are hashed independently with SHA-256. A separate nonce-dependent rendering is diagnostic. Pixel moments and timing stay outside the identity hash. WebGL prefers WebGL2 and falls back to WebGL. It renders a bounded shader, hashes the pixel buffer, reads capabilities and releases resources. Software rendering can occur on ordinary devices.

Optional offline audio processes an oscillator through a filter, hashes the output and summarizes its distribution. It requires OfflineAudioContext. The browser never requests a microphone.

The server sorts object keys, preserves list order, trims strings and hashes canonical JSON with an outsynth/v1 domain prefix. The identity uses retained browser fields and selected rendering hashes, excluding permissions, WebDriver and timings. It is a contextual identifier. Changes can reflect updates, privacy settings or device changes.

## Hardware profiling

Run `npm ci --ignore-scripts` followed by `npm run build` with Node 22+ and the pinned WABT.js 1.0.39. The build parses client/wasm/source/benchmark.wat with SIMD enabled, validates it and emits canonical LEB encodings without debug names. It verifies integer, float and SIMD outputs before copying artifacts. The production browser loads the committed binary. Unsupported Wasm uses JavaScript.

A worker runs one warm-up and up to seven timed rounds of eight repetitions per workload. Wasm covers integer, floating-point and vector arithmetic. JavaScript measures math, sequential and strided memory access, cache and branch workloads. A single worker keeps the load bounded. The collector omits background-tab CPU tests and cancels workers after the configured budget. It records median, min, max, p90, median absolute deviation and approximate sequential bandwidth. Browser scheduling, privacy timers, power settings and thermal conditions can dominate these small measurements.

Reference input is a JSON object with integer version, descriptive source and profiles. A hardware profile requires family, benchmark version, median, mad, samples, verified and provenance (measured or synthetic). Optional metadata includes manufacturer, model, architecture, cores, operating system, browser, renderer, virtualization and wasm. Use matching workloads and runtime modes. A network profile requires range, type (hosting, datacenter, vpn, proxy or asn) and expires as Unix seconds.

Import a local file using `php bin/outsynth hardware:import < profiles.json`. Export with `php bin/outsynth hardware:export > profiles.json`. The optional csv argument uses version, source and profile_json columns with JSON-escaped fields. An empty collection has one row with a null profile and the collection metadata. Network collections use network:import and network:export. Imports replace the collection. All comparisons are local.

Only verified, compatible profiles with at least ten samples enter the comparison. Measured profiles require matching Wasm and worker modes, a positive median and median absolute deviation of at most 25% of the median. The client must supply at least three timed rounds and meet the same dispersion bound. Distance is the absolute median difference divided by max(0.1, 1.4826 × hypot(reference MAD, observed MAD)). Multiple families within three units indicate overlap. An empty match list is out-of-distribution. Quality is capped at 0.35. Synthetic profiles require explicit simulation mode. The installation ships with no measured profiles. See the [voluntary measurement procedure](hardware-lab.md).
