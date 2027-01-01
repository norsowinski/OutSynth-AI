# OutSynth ML

## Train on your own data

Start with an empty registry in monitor mode. Use the [dashboard](../development/dashboard.md) to review consented sessions and label them independently. Keep the synthetic generator in a separate test installation. The software supplies no pretrained weights or empirical datasets.

1. Export `reviewed` to a private directory. Verify the labels against your operator log. Group related visits by device or participant, keeping a separate independent evaluation set. Use an immutable named training snapshot so later reviews cannot change the training digest.
2. Import both sets under distinct names. Dataset imports append to an existing name. Use new names for new snapshots. If the training set lacks both classes in any split, collect more independently labeled groups.
3. Use the same training seed for the logistic and neural models. Compare validation loss and ranking, then review the holdout results. Evaluate both on a separate dataset to check the effects of distribution changes. Select an operating point using validation evidence.

```sh
php bin/outsynth dataset:export reviewed > /private/outsynth/training.json
php bin/outsynth dataset:import training_v1 < /private/outsynth/training.json
php bin/outsynth dataset:import independent < /private/outsynth/independent.json
php bin/outsynth model:train training_v1 '{"type":"logistic","seed":42,"epochs":25}'
php bin/outsynth model:train training_v1 '{"type":"neural_network","hidden":[16,8],"seed":42,"epochs":25}'
php bin/outsynth model:list
php bin/outsynth model:evaluate LOGISTIC_ID independent
php bin/outsynth model:evaluate NETWORK_ID independent
```

Replace the IDs with the values printed by the training commands. Each model starts inactive. Only validated models can be evaluated independently or activated. After reviewing results, activate the chosen ID. Switching to another validated model stores the previous ID for rollback. Deactivation disables inference.

```sh
php bin/outsynth model:activate LOGISTIC_ID
php bin/outsynth model:activate NETWORK_ID
php bin/outsynth model:rollback
php bin/outsynth model:deactivate
```

## Transfer a model

Export both the model and its exact training snapshot. Transfer them through a private, authorized channel to a separate installation. The receiving registry must have a free slot for the original model ID.

```sh
php bin/outsynth dataset:export training_v1 > /private/outsynth/snapshot.json
php bin/outsynth model:export MODEL_ID > /private/outsynth/model.json
```

On the receiving installation, run the following commands. Use an unused dataset name. If the original dataset already exists locally, omit the import and use its name for validation.

```sh
php bin/outsynth dataset:import restored < /private/outsynth/snapshot.json
php bin/outsynth model:import < /private/outsynth/model.json
php bin/outsynth model:validate MODEL_ID restored
php bin/outsynth model:evaluate MODEL_ID
```

Import checks shape and integrity and leaves the model quarantined. Validation checks the dataset digest, reruns the original training settings locally, compares the full inference artifact and replaces uploaded metrics with local measurements. The original weights and preprocessing must reproduce exactly. Different PHP builds or math libraries can cause a mismatch. When reproduction fails, train a new local model from the verified snapshot. Validation never activates a model.

## Data contract

A dataset is JSON with version 1, a nonempty source string and up to 10,000 rows under samples. Each row has a unique 64-character lowercase hex id, a group of up to 64 alphanumeric, dash or underscore characters, a label, and x. The ordered features are automation, browser, http, network, frequency, canvas, gpu, cpu, behavior, fingerprint and audio. Each value is null or a number in [0,1000]. These are raw detector values. Exclude prior scores, decisions, predictions and target-derived fields.

Version 2 retains that order and appends requests, mean_interval, interval_sd, cycle and protocol_failures. Intervals are in seconds. Missing history produces five nulls. A measured zero count is distinct from missing data. New dashboard reviews use schema 2. When combining older and newer reviews, the exporter pads historical rows with nulls. Imported datasets require one schema throughout.

Use human for reviewed ordinary traffic and bot for reviewed unwanted automation. Legitimate automation and unknown labels are excluded from binary training. A group should bind related observations. The reviewed dataset groups sessions by retained fingerprint when available. Choose independent labels and check provenance before importing. A label in the dashboard updates the reviewed sample. A pending session cannot be used as a supervised example.

For queued training, run `php bin/outsynth model:queue training_v1 '{"type":"neural_network","hidden":[16,8],"epochs":25}'` followed by `php bin/outsynth model:run JOB_ID`.

Imports append transactionally and reject duplicate IDs, mixed provenance and the reserved reviewed dataset name. Use a fresh private dataset for experiments. Never combine synthetic rows with reviewed sessions. The split uses the first 32 bits of SHA-256 over seed and group modulo 100. Buckets 0–69 train, 70–84 validate and 85–99 test. Every split needs both classes. Grouping prevents a group crossing splits. It cannot infer an unrecorded relationship between groups.

## Math

Fit population mean and standard deviation on observed training values only. Replace near-zero scale with one. Clip standardized values to ±8. Map missing values to zero and append one missingness flag for each feature. Schema 1 has 22 inputs and schema 2 has 32. The model envelope remains version 1 and identifies the feature schema and ordered names separately.

For each dense layer compute z = W a + b. ReLU uses max(0,z), leaky ReLU uses max(0.01z,z), tanh and sigmoid are selectable. The output is a single sigmoid, computed with exp(−|z|) to avoid overflow. Logistic regression uses an empty hidden stack. Xavier uniform uses bounds ±sqrt(6/(fan-in + fan-out)). ReLU variants use He uniform bounds ±sqrt(6/fan-in). Biases start at zero.

Binary cross-entropy is max(z,0) − yz + log1p(exp(−|z|)). Its output derivative is sigmoid(z) − y. Propagate the error with the transpose of the next weight matrix and the local activation derivative. Multiply by prior activations for weight gradients. The bias gradient is the error itself. Average each mini-batch, optionally weight labels by N/(2 × class count), then add L2 × weight for non-bias entries.

SGD subtracts learning rate × gradient. Adam tracks exponential moving averages of gradient and squared gradient with decay 0.9 and 0.999. Divide each by 1 − decay^step, then subtract learning rate times the corrected first moment divided by the square root of the corrected second moment plus 1e−8. Training restores the lowest-validation-loss weights. The test set is evaluated after training.

Options include type, hidden (up to five layers of 1–128 units), activation, seed, epochs (1–500), batch (1–1024), rate, l2, patience, optimizer and balance. The seeded generator controls initialization and shuffling. Training checks a 120-second deadline between batches. Jobs are claimed with a conditional update and cancellation checks run between epochs. A saved model and job completion commit together.

## Evaluation and activation

Scores at 0.5 produce TP, FP, TN and FN. Precision is TP/(TP+FP), recall is TP/(TP+FN), specificity is TN/(TN+FP) and F1 is 2TP/(2TP+FP+FN). Undefined ratios are null. ROC-AUC integrates the true-positive rate versus false-positive rate by trapezoids. Average precision sums precision times the increase in recall. Tied scores enter together. Stored chart points are sampled after computing the full integrals. Thresholds 0.25, 0.5 and 0.75 are reported.

The CLI comparison and dashboard use synthetic validation seed 2202 to select among 0.30, 0.50, 0.65 and 0.80 by balanced accuracy. Ties retain the original operating point. The test seed must be disjoint from validation and the active model's training dataset. Selection is diagnostic and leaves application settings intact. Raw model scores and coverage-gated hybrid scores are reported separately. Unconditional recall includes all labeled bots in its denominator. Conclusive recall excludes abstentions. Ranking metrics use raw scores.

Model JSON version 1 contains id, schema, names, hidden, activation, weights, preprocessing and metadata. Rows end with the bias. Metadata includes creation time, data digest, training options, split counts, loss history and evaluation results. The database stores a SHA-256 integrity checksum. Restore checks size, schema, shapes, bounds and finite values. Imported models are quarantined as unvalidated. Only monitor mode uses model output, including custom classifiers.

Local validation requires validation ROC-AUC above 0.5 and best validation loss below ln(2). This is a minimal training sanity check. Activation requires an explicit operator action. Review data quality, false positives and deployment-specific costs first. The default `model:evaluate MODEL_ID` reports the held-out results. Supplying a dataset evaluates all eligible rows in it. The CLI checks the original training dataset digest and rejects any evaluation group that appeared in the original dataset.
