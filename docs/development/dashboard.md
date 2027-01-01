# OutSynth Dashboard

Install the schema and create an operator with `php bin/outsynth admin:create operator`. Supply the password through standard input. Restrict `/dashboard` to an administrative network over HTTPS. The local demo uses loopback HTTP. Every account has administrator authority. Sessions expire after 30 minutes.

## Review traffic

**Overview** shows request counts, decisions, activity over seven days and the active model. The observed risk counts include every category a session reached, so a session can appear in more than one category. **Session explorer** filters by risk and session ID prefix. Select an ID to review the timeline, retained fields, detector contributions, coverage and policy decisions. Treat exports as private.

Use the selection boxes and **Label selected** to assign labels from your independent operator log. Only human and bot labels on completed assessments create supervised samples. Legitimate automation and unknown labels remove a previous supervised sample. If a batch includes a pending session, human and bot labeling rejects the entire batch. Deleting a session removes its history and reviewed sample. Copies in exports or other datasets require separate handling.

Lists show 20 records per page. **Previous** and **Next** preserve filters and the selected session. The session list, timeline, training datasets, jobs, models, hardware comparisons, reference profiles and audit log have independent page controls. Session and timeline exports retain their 1,000-record limits.

## Adjust detection

Use **Detectors** to enable or disable individual rules and adjust weights, thresholds and maximum contributions. Use **Security policies** for coverage, high and medium risk thresholds, response modes and protected routes. The deployment environment can pin the operating mode. **Risk simulator** previews inputs and settings without saving them. Compare the simulated result with recent evidence before saving changes. Preserve monitor mode during evaluation.

## Train and review

**OutSynth ML** lists datasets and exports, provides a JSON import form and queues training. Enter a dataset name and training options, then run `php bin/outsynth model:run JOB_ID` in the same installation. Inspect the loss chart, numerical values, validation results and holdout metrics. Use **Activate** only after reviewing the training and evaluation. **Roll back** restores the previous model when available. **Deactivate** returns to rules-only scoring. Imported models require local reproduction through the CLI.

**Run comparison** uses generated sessions for a diagnostic comparison. It does not evaluate real traffic. See the [operator tutorial](../machine-learning/training.md) for comparing two models on the same independent data.

## Maintain the installation

**Hardware lab** links to the voluntary benchmark and offers measurement and profile imports. The lab shares the dashboard theme. Signed-in operators can use the sidebar and **Sign out** from the lab. Visitors can run the benchmark without signing in. Single measurements remain unverified. Reference imports replace the selected collection. **Privacy & storage** controls collection, retention and logging. **System** displays the audit log and database information. Review the [deployment guide](deployment.md) and [measurement procedure](../architecture/hardware-lab.md) before operating a shared installation.
