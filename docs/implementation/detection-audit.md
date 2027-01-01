# OutSynth AI 0.1.0-alpha detection audit

This report preserves the Alpha baseline. The [synthetic evaluation](synthetic-evaluation.md) documents the revised evaluation, separate abstention counts and repeated-request stress test.

## Reproducible evaluation

Run `php benchmarks/evaluate.php` in the repository root. Add `--baseline` to disable the new corroboration term. This entry point trains and restores models in memory using native PHP. It never writes to the model registry. The original 0.1.0 score was also reproduced from the pre-change source for comparison.

The unchanged v2 generator cycles through 19 profiles and uses seeded request counts. The labels describe the traffic generator. Ordinary automation and human desktop sessions share signals. Legitimate automation and unknown traffic are excluded from binary metrics. Training used 2,000 generated sessions (seed 1101), of which 1,790 were eligible. Validation used 1,000 (seed 2202), of which 896 were eligible. Group IDs were checked across every split. Repeated scenario families still occur in each split. These are independent draws from a narrow synthetic population.

Both classifiers used Adam, 25 epochs, batch size 32, rate 0.01 and seed 42. The MLP used 16 and 8 hidden units. Preprocessing was fitted only on the training rows. The benchmark does not tune the model on the test sets. The default application has no active model.

| Sessions | Seed | Human | Bot | Inconclusive among labeled | Mean evidence coverage | Human coverage | Bot coverage |
|---:|---:|---:|---:|---:|---:|---:|---:|
| 100 | 3303 | 48 | 42 | 15 | 64.47% | 64.21% | 68.04% |
| 1000 | 4404 | 475 | 421 | 159 | 64.01% | 63.60% | 67.76% |
| 10000 | 42 | 4737 | 4211 | 1578 | 64.03% | 63.64% | 67.80% |

## Results

The rule and hybrid decision threshold is 65/100 with a 0.5 minimum coverage. A pending or inconclusive session is counted as a non-positive in the all-label table. Standalone classifiers use output ≥ 0.5 without the coverage gate. Hybrid scores use the same production scoring code and 50/50 weighting. ROC-AUC and average precision use the raw continuous scores, before the coverage gate. Average precision is the stepwise area under the precision–recall curve. Metrics below are proportions.

| Sessions | Engine | TP / FP / TN / FN | Precision | Recall | F1 | FPR | FNR | Specificity | ROC-AUC | Average precision |
|---:|---|---|---:|---:|---:|---:|---:|---:|---:|---:|
| 100 | Rules | 11 / 0 / 48 / 31 | 1.0000 | 0.2619 | 0.4151 | 0.0000 | 0.7381 | 1.0000 | 0.8366 | 0.8848 |
| 100 | Logistic | 32 / 0 / 48 / 10 | 1.0000 | 0.7619 | 0.8649 | 0.0000 | 0.2381 | 1.0000 | 0.9611 | 0.9627 |
| 100 | Hybrid logistic | 11 / 0 / 48 / 31 | 1.0000 | 0.2619 | 0.4151 | 0.0000 | 0.7381 | 1.0000 | 0.9611 | 0.9627 |
| 100 | Neural | 37 / 5 / 43 / 5 | 0.8810 | 0.8810 | 0.8810 | 0.1042 | 0.1190 | 0.8958 | 0.9621 | 0.9635 |
| 100 | Hybrid neural | 12 / 0 / 48 / 30 | 1.0000 | 0.2857 | 0.4444 | 0.0000 | 0.7143 | 1.0000 | 0.9611 | 0.9627 |
| 1000 | Rules | 106 / 0 / 475 / 315 | 1.0000 | 0.2518 | 0.4023 | 0.0000 | 0.7482 | 1.0000 | 0.8284 | 0.8728 |
| 1000 | Logistic | 333 / 19 / 456 / 88 | 0.9460 | 0.7910 | 0.8616 | 0.0400 | 0.2090 | 0.9600 | 0.9608 | 0.9610 |
| 1000 | Hybrid logistic | 106 / 0 / 475 / 315 | 1.0000 | 0.2518 | 0.4023 | 0.0000 | 0.7482 | 1.0000 | 0.9606 | 0.9609 |
| 1000 | Neural | 369 / 53 / 422 / 52 | 0.8744 | 0.8765 | 0.8754 | 0.1116 | 0.1235 | 0.8884 | 0.9563 | 0.9579 |
| 1000 | Hybrid neural | 112 / 0 / 475 / 309 | 1.0000 | 0.2660 | 0.4203 | 0.0000 | 0.7340 | 1.0000 | 0.9608 | 0.9610 |
| 10000 | Rules | 1054 / 0 / 4737 / 3157 | 1.0000 | 0.2503 | 0.4004 | 0.0000 | 0.7497 | 1.0000 | 0.8261 | 0.8727 |
| 10000 | Logistic | 3327 / 174 / 4563 / 884 | 0.9503 | 0.7901 | 0.8628 | 0.0367 | 0.2099 | 0.9633 | 0.9588 | 0.9596 |
| 10000 | Hybrid logistic | 1054 / 0 / 4737 / 3157 | 1.0000 | 0.2503 | 0.4004 | 0.0000 | 0.7497 | 1.0000 | 0.9585 | 0.9595 |
| 10000 | Neural | 3685 / 526 / 4211 / 526 | 0.8751 | 0.8751 | 0.8751 | 0.1110 | 0.1249 | 0.8890 | 0.9577 | 0.9588 |
| 10000 | Hybrid neural | 1089 / 0 / 4737 / 3122 | 1.0000 | 0.2586 | 0.4109 | 0.0000 | 0.7414 | 1.0000 | 0.9588 | 0.9596 |

On the 10,000-session run, 1,578 labeled sessions were inconclusive. Among the 7,370 classified sessions, rule recall was 28.60% and F1 was 0.4448. The all-label calculation counts the 526 inconclusive bots as missed. The 1,052 inconclusive humans contribute to the negative count. The simulator also reports classified-only metrics so abstention is visible.

## Before and after

| Engine | Baseline recall | Alpha recall | Baseline FPR | Alpha FPR |
|---|---:|---:|---:|---:|
| Rules | 12.51% | 25.03% | 0.00% | 0.00% |
| Logistic | 79.01% | 79.01% | 3.67% | 3.67% |
| Hybrid logistic | 25.03% | 25.03% | 0.00% | 0.00% |
| Neural | 87.51% | 87.51% | 11.10% | 11.10% |
| Hybrid neural | 25.86% | 25.86% | 0.00% | 0.00% |

The original rule engine counted 527 of 4,211 bots at high risk. The enabled denominator was 126. A full automation signal contributed 30 points before normalization. The automation correlation group capped its combined contribution at 35. A software GPU added 4.8 points. Missing detectors remained in the denominator, lowering coverage and limiting scores. The high threshold required 81.9 weighted points. The header mismatch and renderer alone could not bring a typical headless profile there. Single bursts and repetitive pointer activity were too weak to reach high risk. The coverage guard abstained on HTTP-only profiles. Monitor mode had no effect on the score.

The original normalization and group caps agreed with hand calculations. The alpha change adds a bounded interaction when WebDriver and a headless signature occur together with an independent contextual signal. The strongest supporting detector contributes a fraction of the remaining risk range. The threshold stays 65. In this experiment, the headless profile moved from 32.25 to 72.90 in the last sampled session. This accounts for all 527 additional high-risk cases. The change did not improve ROC-AUC. The hybrid results at the operating threshold stayed the same.

## Threshold sensitivity

Each cell gives recall / FPR for the 10,000-session test. The threshold applies to normalized scores, with the evidence gate retained for rules and hybrids.

| Engine | 0.30 | 0.50 | 0.65 | 0.80 |
|---|---:|---:|---:|---:|
| Rules | 25.86% / 0.00% | 25.03% / 0.00% | 25.03% / 0.00% | 12.51% / 0.00% |
| Logistic | 88.67% / 13.55% | 79.01% / 3.67% | 75.02% / 0.00% | 75.02% / 0.00% |
| Hybrid logistic | 75.02% / 0.00% | 75.02% / 0.00% | 25.03% / 0.00% | 25.03% / 0.00% |
| Neural | 87.51% / 11.10% | 87.51% / 11.10% | 75.02% / 0.00% | 75.02% / 0.00% |
| Hybrid neural | 75.02% / 0.00% | 75.02% / 0.00% | 25.86% / 0.00% | 25.03% / 0.00% |

## Matched observations

A separate stress check assigned opposite labels to identical observations for desktop, VM, headless, restricted and burst profiles. All five pairs had identical scores within each pair. The headless pair scored high for both labels. The restricted pair was inconclusive. The desktop, VM and burst pairs remained low under rules. This counterexample demonstrates a false positive outside the primary distribution. A reported zero false-positive count on the main test set is specific to those generated profiles.

Logistic regression produced fewer false positives than the neural network at 0.5. The neural network found more bots. Both models assigned high scores to some patterns shared by human and automated traffic. No model is calibrated. Real-world labeling, stress testing and review of error costs are required before enforcement.
