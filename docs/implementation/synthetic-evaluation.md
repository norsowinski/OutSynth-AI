# OutSynth AI synthetic detection and performance evaluation

**Detect the synthetic.** OutSynth AI 0.1.0-alpha, 30 December 2026.

See the [release verification report](final-release-report.md) for the final test suite results.

The 10,000-session test reproduced **25.03% rule recall**. The separate repeated-request stress test detected three additional bots and flagged one additional human. Both results are synthetic. Keep deployment in monitor mode.

## Baseline and evaluation design

The [baseline evaluation](detection-audit.md) recorded 12.51% rule recall for the original development build and 25.03% for the initial Alpha rules. The comparison below uses the latter baseline.

Run `php benchmarks/evaluate.php` for the fixed-seed evaluation. The v2 generator cycles through 19 profiles. Labels come from the generator. Legitimate automation and unknown traffic remain in coverage statistics and outside binary metrics. Training used 1,790 eligible observations of 2,000 generated with seed 1101. Validation used 896 of 1,000 with seed 2202. The script checks group IDs across splits. Repeated scenario families still occur across splits, so independence is limited to generated observations.

The original high threshold is 0.65, with 0.50 minimum evidence coverage. Raw models use 0.50. Hybrid scores average the rules and model output. Each run fits preprocessing on training rows only. The PHP networks use Adam, class weights, seed 42, batch size 32, rate 0.01 and up to 25 epochs. Model weights survive serialization and restoration. The benchmark leaves the production registry untouched.

| Generated | Seed | Humans | Bots | Abstained | Coverage | Baseline recall | Revised recall | Conclusive recall |
|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| 100 | 3303 | 48 | 42 | 15 | 64.47% | 26.19% | 26.19% | 29.73% |
| 1000 | 4404 | 475 | 421 | 159 | 64.01% | 25.18% | 25.18% | 28.80% |
| 10000 | 42 | 4737 | 4211 | 1578 | 64.03% | 25.03% | 25.03% | 28.60% |

All five shared classifier configurations reproduced the Alpha TP and FP counts at 10,000 sessions. The previous report included abstentions in TN and FN. The revised matrix records 1,052 human and 526 bot abstentions separately. For rules, the earlier 4,737 TN and 3,157 FN become 3,685 TN and 2,631 FN. Both reports count 1,054 TP and zero FP.

## Independent classifier comparisons

| Classifier | Threshold | TP | TN | FP | FN | Abstained | Recall | Conclusive recall | FPR |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| Rules | 0.65 | 1054 | 3685 | 0 | 2631 | 1578 | 25.03% | 28.60% | 0.00% |
| Logistic | 0.5 | 3327 | 4563 | 174 | 884 | 0 | 79.01% | 79.01% | 3.67% |
| Hybrid logistic | 0.65 | 1054 | 3685 | 0 | 2631 | 1578 | 25.03% | 28.60% | 0.00% |
| Small | 0.5 | 3685 | 4211 | 526 | 526 | 0 | 87.51% | 87.51% | 11.10% |
| Hybrid small | 0.65 | 1089 | 3685 | 0 | 2596 | 1578 | 25.86% | 29.55% | 0.00% |
| Medium | 0.5 | 3685 | 4211 | 526 | 526 | 0 | 87.51% | 87.51% | 11.10% |
| Hybrid medium | 0.65 | 1089 | 3685 | 0 | 2596 | 1578 | 25.86% | 29.55% | 0.00% |
| Large | 0.5 | 3685 | 4211 | 526 | 526 | 0 | 87.51% | 87.51% | 11.10% |
| Hybrid large | 0.65 | 1089 | 3685 | 0 | 2596 | 1578 | 25.86% | 29.55% | 0.00% |

| Classifier | Precision | F1 | Specificity | Balanced accuracy | FNR | ROC-AUC | Average precision | Mean µs |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| Rules | 100.00% | 40.04% | 77.79% | 51.41% | 62.48% | 0.8261 | 0.8727 | 5.67 |
| Logistic | 95.03% | 86.28% | 96.33% | 87.67% | 20.99% | 0.9588 | 0.9596 | 5.82 |
| Hybrid logistic | 100.00% | 40.04% | 77.79% | 51.41% | 62.48% | 0.9585 | 0.9595 | 11.16 |
| Small | 87.51% | 87.51% | 88.90% | 88.20% | 12.49% | 0.9577 | 0.9588 | 20.13 |
| Hybrid small | 100.00% | 41.09% | 77.79% | 51.83% | 61.65% | 0.9588 | 0.9596 | 25.67 |
| Medium | 87.51% | 87.51% | 88.90% | 88.20% | 12.49% | 0.9588 | 0.9596 | 39.89 |
| Hybrid medium | 100.00% | 41.09% | 77.79% | 51.83% | 61.65% | 0.9588 | 0.9596 | 45.33 |
| Large | 87.51% | 87.51% | 88.90% | 88.20% | 12.49% | 0.9588 | 0.9596 | 110.19 |
| Hybrid large | 100.00% | 41.09% | 77.79% | 51.83% | 61.65% | 0.9588 | 0.9596 | 115.70 |

Recall and specificity divide correct decisions by all labeled bots and humans respectively. Balanced accuracy averages those rates. FNR counts explicit negatives among all bots. F1 includes missed and abstained bots. Conclusive recall excludes abstentions. Ranking measures raw scores before the coverage gate. Average precision is the stepwise precision–recall integral with tied scores grouped. Raw model predictions have no rules coverage gate and are diagnostic only. The rules and hybrids abstained on 17.64% of labeled observations.

| Model | Hidden units | Epochs | Training and restoration ms | Peak MiB | Validation ROC-AUC |
|---|---|---:|---:|---:|---:|
| Logistic | None | 25 | 490.4 | 8 | 0.9599 |
| Small | 16, 8 | 25 | 4598.6 | 8 | 0.9565 |
| Medium | 32, 16 | 22 | 9225.4 | 10 | 0.9599 |
| Large | 64, 32, 16 | 20 | 26667.0 | 10 | 0.9599 |

The three networks produced identical confusion matrices at 0.50. The large model took about 5.5 times as long per prediction as the small model. Logistic regression had fewer false positives and lower recall. The larger architectures showed no operating-point improvement. The 10,000-session comparison took 2.17 seconds and peaked at 40 MiB of PHP allocations.

## Threshold sweep

Each cell gives TP / FP on the final 10,000-session test. The validation set selected the threshold with highest balanced accuracy among the four candidates, retaining the original on ties. The selected thresholds are diagnostic. Application defaults remain unchanged.

| Classifier | 0.30 | 0.50 | 0.65 | 0.80 | Selected | Selected recall | Selected FPR |
|---|---:|---:|---:|---:|---:|---:|---:|
| Rules | 1089 / 0 | 1054 / 0 | 1054 / 0 | 527 / 0 | 0.3 | 25.86% | 0.00% |
| Logistic | 3734 / 642 | 3327 / 174 | 3159 / 0 | 3159 / 0 | 0.3 | 88.67% | 13.55% |
| Hybrid logistic | 3159 / 0 | 3159 / 0 | 1054 / 0 | 1054 / 0 | 0.3 | 75.02% | 0.00% |
| Small | 3685 / 526 | 3685 / 526 | 3159 / 0 | 3159 / 0 | 0.5 | 87.51% | 11.10% |
| Hybrid small | 3159 / 0 | 3159 / 0 | 1089 / 0 | 1054 / 0 | 0.3 | 75.02% | 0.00% |
| Medium | 3685 / 526 | 3685 / 526 | 3159 / 0 | 3159 / 0 | 0.5 | 87.51% | 11.10% |
| Hybrid medium | 3159 / 0 | 3159 / 0 | 1089 / 0 | 1054 / 0 | 0.3 | 75.02% | 0.00% |
| Large | 3685 / 526 | 3685 / 526 | 3159 / 0 | 3159 / 0 | 0.5 | 87.51% | 11.10% |
| Hybrid large | 3159 / 0 | 3159 / 0 | 1089 / 0 | 1054 / 0 | 0.3 | 75.02% | 0.00% |

The lower rule threshold recovered only 35 additional bots. The validation-selected logistic threshold increased false positives from 174 to 642. The hybrid threshold of 0.30 recovered 3,159 bots but retained 1,578 abstentions. The apparent zero hybrid FPR depends on the limited generator. The matched cases show why this cannot support enforcement.

## Why detections were missed

Default scoring divides quality-weighted, group-capped contributions by 126 enabled weight units. WebDriver alone contributes at most 30 units. The frequency detector contributes at most 20 and measures shared address traffic. Together they still fall short of 65 points without corroboration. Across the labeled test, frequency contributed 51,213 units and automation 47,430. CPU and audio contributed zero. The generator lacks verified hardware references and audio is disabled.

The automation group cap limits overlap between HTTP, browser and automation evidence. A shared IP, VPN, virtual machine or software renderer carries limited contextual information. HTTP-only clients can miss the coverage floor. Average coverage was 63.64% for labeled humans and 67.80% for bots. The generator assigns ordinary automation and desktop humans overlapping features. Human and bot headless inputs in the matched test both scored 73.75. The logistic and neural outputs also agreed within each pair.

Raw model performance is sensitive to missing-value masks and repeated generator profiles. The absence of telemetry can correlate with a synthetic label. The actual prevalence, bias and cost of these associations remain unknown. Group separation and training-only normalization prevent specific leakage paths while leaving generator bias intact.

## Repeated-request stress test

Run `php benchmarks/sessions.php`. Sixteen hand-defined sequences exercise polling, accessibility, retries, restricted clients, repeated navigation and two matched human/bot pairs. Both versions use the same observations and fixed thresholds. The Alpha path uses the original interval condition. The revised path adds bounded history. This targeted test is separate from the unchanged v2 benchmark.

| Rules | TP | TN | FP | FN | Abstained | Recall | Conclusive recall | FPR |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| Alpha | 1 | 6 | 1 | 6 | 2 | 12.50% | 14.29% | 12.50% |
| Revised | 4 | 5 | 2 | 3 | 2 | 50.00% | 57.14% | 25.00% |

Repeated scripted navigation and scripted retries moved from 35.45 to 67.72. The matched pair with WebDriver and a navigation cycle made the same move, creating one extra false positive. Both matched headless cases stayed high at 75.70. Unmarked automation, single-page automation and an irregular script remained below the high threshold. The HTTP client and restricted human abstained. The eight bots and eight humans form a stress test with deliberately overlapping evidence.

## Detection and security

- The engine summarizes up to 24 earlier navigation records within a configurable 120-second window. Exact cadence needs eight positive intervals. A repeated multi-route cycle or three protocol failures adds corroboration only alongside direct automation evidence. Protocol counts use fixed buckets. Collector submissions are excluded.
- Touch and visibility transitions suppress pointer timing. A delayed or missing refresh expires cached hardware and browser evidence. Fingerprints compare retained fields consistently. Withdrawal clears pending challenges, history, reviewed samples and the current protocol counter.
- Risk-based blocking requires an independently high rule score plus direct automation and persistent session evidence. All model inference is restricted to monitor mode, including custom classifiers. Imported weights remain quarantined. Explicit missing-data, deny-list, challenge, rate-limit and custom policies retain their separate effects. The dashboard and CLI warn about experimental enforcement.
- Feature schema 2 adds five session fields to the original eleven. Missing observations retain their masks. Legacy models and datasets remain readable. The benchmark preserves schema 1 for comparison. Schema 2 has round-trip and live inference tests but lacks an independently labeled performance estimate.
- The dashboard exposes session summaries, contributions, provenance, coverage, abstentions, confusion matrices and threshold sweeps. The CLI comparison checks group overlap and the original training digest. Neither interface automatically promotes a model or changes thresholds.

## Hardware laboratory and performance

The [measurement procedure](../architecture/hardware-lab.md) covers physical, virtual, mobile and server systems. The voluntary page uses the production renderer and workloads, with manual export and separate metadata. Imports validate and deduplicate unverified records. Measured references require independently reviewed provenance, at least ten compatible samples, matching workloads and acceptable dispersion.

Two browser suite executions produced six automated lab runs across three engines on one host. These test results are separate from operator-owned reference data. The second run recorded the following timings.

| Browser | Lab rounds | Median ms | MAD ms | Collector navigation to completion ms |
|---|---:|---:|---:|---:|
| Chromium | 7 | 0.90 | 0.10 | 607.8 |
| Firefox | 7 | 3.00 | 0.00 | 741.0 |
| WebKit | 7 | 1.00 | 0.00 | 654.0 |

All three reported WebGL2 and usable lab timing. Zero MAD may reflect timer quantization. These values do not identify a CPU or establish family-level accuracy. The collector time includes navigation and the interaction observation period.

The 1,000-iteration in-memory SQLite benchmark on Windows PHP 8.5 measured median analysis of 156 µs and p95 of 213.9 µs, with 4 MiB peak PHP memory. Eight concurrent writers accepted one challenge and rejected seven replays. The test accounted for all seven failures and all rate increments. The final concurrent median was 49.61 ms. These are local measurements, with no sustained production load test.

## Test results at the time of measurement

- PHP 8.3.30, 8.4.15 and 8.5.0 each passed 76 PHPUnit tests with 499 assertions. Composer strict validation, formatting, PHPStan and the production-only installation passed.
- SQLite, MySQL 8.4.7 and MariaDB 11.4.9 passed isolated integration checks. Schema 3 remains in use.
- The browser build passed Wasm output checks. Chromium, Firefox and WebKit passed 39 checks in the final run with zero skips, retries or failures.
- Xdebug 3.5.3 measured 1,438 of 1,582 PHP source lines covered (90.90%). Scoring reached 100%, ML 95.30%, detection 98.51%, HTTP/policy/engine 93.75%, hardware 94.81% and simulation 98.81%. Administration reached 75% and storage 88.30%. Coverage does not establish accuracy or security.

## Applying the results

Evaluate the session features against independently labeled traffic from a controlled deployment before changing thresholds. Hold out entire device groups and review false positives, missed detections and abstentions by environment. Hardware reference verification remains an operator responsibility.
