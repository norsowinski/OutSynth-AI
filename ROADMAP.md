# OutSynth AI roadmap

## Experimental Alpha

The [release verification report](docs/implementation/final-release-report.md) covers the experimental build. Operators maintain their own empirical data locally using the platform's collection, labeling and training tools.

## Deployment validation and later development

- Operators can evaluate independently reviewed traffic in a lawful test deployment. Measure false positives by environment and evaluate thresholds before using enforcement.
- Validate the bounded sequence detector with independent traffic. Extend concurrent session and endpoint analysis. Add documented network provenance and independent crawler verification.
- Expand dashboard coverage for data management, validated imports, job cancellation and access control. Extend the accessible loss table to the ROC and precision–recall views.
- Validate backup restoration, failed migrations and sustained load. Review the threat model and privacy controls before stable production use.

## Experimental features

Hardware comparisons require measured local profiles. CPU timings depend on timer resolution and load. Synthetic model evaluation supports algorithm verification. Neither establishes real-world detection performance.

## Future work

Support multi-worker CPU tests, optional calibration on independent data, approximate feature attribution, more granular roles and automated job processing. Preserve local-only operation and operator-controlled collection.
