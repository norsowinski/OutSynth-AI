# Hardware and traffic measurement lab

Use an authorized local installation or a private HTTPS endpoint. The measurement page at `/lab.html` loads the same rendering and CPU workloads as the visitor collector. It starts only when a contributor selects **Run benchmark**. It does not create an OutSynth visitor session, collect interactions or submit a measurement. The browser fetches local application assets, including the worker and Wasm module. Normal web server access logging may still apply.

## Collect one run

1. Obtain permission for the device and explain how the exported file will be used. Record a study code, date, operating system, browser build, power mode and workload conditions in a private study log. Keep identifiers, hostnames, serial numbers and IP addresses out of the measurement.
2. Verify the CPU and GPU from a device inventory, manufacturer specification or authorized host records. Enter known models in the optional fields and select physical, VM, VPS or unknown. A guest may expose a virtual GPU or CPU. Record that distinction in the study log.
3. Keep the tab visible. Use a consistent power mode, close unrelated workloads and allow the device to cool. Run once and review the result. The worker has a 300 ms budget. The tab cancels collection on hiding, navigation, explicit cancellation or a two-second deadline. Browser scheduling can delay cancellation.
4. Inspect the observed platform, cores, optional memory, graphics API, renderer, Canvas consistency, WebDriver flag and timing summary. Seven rounds follow a warm-up when the budget permits. Three completed rounds are the minimum. The lab marks a missing or zero median insufficient and a median absolute deviation above 25% of the median variable. A usable run still needs independent review. A zero deviation can reflect a coarse clock.
5. Export JSON or CSV and review it before sharing through an authorized channel. The version 1 file carries one random run ID, source, manual metadata, observed fields, quality and an unverified flag. CSV encodes the complete record in one quoted JSON field. Browser observations can be spoofed and do not establish device ownership.

## Match the environment

| Group | Independent source and conditions |
|---|---|
| Intel Core and AMD Ryzen | Confirm the exact model and generation from the host inventory. Separate desktop and laptop power profiles. |
| Intel Xeon and AMD EPYC | Confirm host model, socket configuration and assigned cores. Separate bare metal from guest observations. |
| Apple Silicon | Record the chip generation, browser build and power mode. Separate native and translated browser processes. |
| Mobile ARM | Use the device model and manufacturer specifications. Record battery state, thermal conditions and browser version. Separate phone and tablet results. |
| Server ARM | Verify the instance or board model and CPU allocation through authorized records. Record any throttling or shared load. |
| VPS and virtual machines | Record virtual CPU allocation, hypervisor or provider class, graphics acceleration and workload contention. Leave underlying hardware unknown when the operator cannot verify it. |

Use the same procedure across groups. Repeat on different days and independent devices. Keep repeated runs of one device together during analysis. Measure separate distributions for benchmark version, Wasm versus JavaScript, worker versus main thread, browser build and power state. Preserve failed, variable and interrupted run counts in the study log.

## Import and review

```sh
php bin/outsynth hardware:record < measurement.json
php bin/outsynth hardware:record csv < measurement.csv
php bin/outsynth hardware:measurements > private-measurements.json
```

The authenticated Hardware lab also accepts one JSON measurement at a time. The server checks the field allowlist, workload summary, run ID and recomputed quality. It rejects duplicate IDs and self-verified records. Imports are bounded to 1,000 records and the configured import byte limit. Lab records occupy a separate private collection. They persist until operator removal. Apply the study retention policy to this collection and its backups.

The operator must separately verify provenance and build aggregate reference profiles. Use a representative per-device median and the median absolute deviation across independent devices. Record the count of independent observations and the inclusion criteria. Require at least ten compatible samples per profile. Use a versioned source description and supply the benchmark version, Wasm flag, worker mode, family, median, mad, samples, provenance and verification status. Keep synthetic profiles isolated. Review the replacement file before running `php bin/outsynth hardware:import < profiles.json`. Re-importing replaces the entire reference collection. A reported match is experimental evidence of timing overlap.

## Collect labeled traffic

In an isolated monitor deployment, recruit consenting human participants and run authorized scripts against your own test routes. Keep a separate operator log of the expected activity, session boundaries and device group. Include accessibility tools, legitimate automation, slow and bursty requests, privacy restrictions and failed collection. Review the session timeline in the dashboard and assign human, bot, legitimate or unknown labels from the operator log. Keep unknown and legitimate cases for separate analysis. Do not use the detector prediction as the label.

Export the reviewed dataset privately. Group related sessions by participant or device before splitting. Hold out entire devices and time periods for independent evaluation. Report false positives and abstentions per environment and review misses against the operator log. The synthetic benchmark and automated browser tests cannot establish those rates.
