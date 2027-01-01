<?php

declare(strict_types=1);

namespace OutSynth\Simulation;

use OutSynth\MachineLearning\Evaluation;
use OutSynth\MachineLearning\Features;
use OutSynth\MachineLearning\Models;
use OutSynth\MachineLearning\Datasets;
use OutSynth\Contracts\Storage;
use OutSynth\Scoring\RiskScoreEngine;

final class Comparison
{
    public static function trial(array $config, Storage $db, int $count, int $seed): array
    {
        $model = (new Models($db))->active();
        $models = $model ? ['active' => $model] : [];
        $validation = self::run($config, 1000, 2202, $models);
        $selected = array_map(fn ($m) => $m['selected']['threshold'], $validation['metrics']);
        $test = self::run($config, $count, $seed, $models, $selected);
        $groups = [...$validation['groups'], ...$test['groups']];
        if ($model) {
            $training = (new Datasets($db))->export($model->metadata['dataset']);
            if (!hash_equals($model->metadata['digest'], hash('sha256', json_encode($training, JSON_THROW_ON_ERROR)))) {
                throw new \RuntimeException('Original training dataset changed');
            }
            $groups = [...$groups, ...array_unique(array_column($training['samples'], 'group'))];
        }
        if (count(array_unique($groups)) !== count($groups)) {
            throw new \InvalidArgumentException('Overlapping training, validation or test groups');
        }
        unset($test['groups']);

        return $test + ['model' => $model?->id, 'source' => $model->metadata['source'] ?? null, 'validation_seed' => 2202];
    }

    /** The optional thresholds must come from a separate validation run. */
    public static function run(array $config, int $count, int $seed, array $models, ?array $thresholds = null): array
    {
        $score = new RiskScoreEngine();
        $pairs = $timing = $counts = $coverage = $scenarios = $contributions = $byLabel = [];
        memory_reset_peak_usage();
        $start = hrtime(true);
        $run = Traffic::run($config, $count, $seed, null, static function (
            array $signals,
            array $result,
            string $profile,
            string $label,
            array $x
        ) use (&$pairs, &$timing, &$counts, &$coverage, &$scenarios, &$contributions, &$byLabel, $models, $config, $score): void {
            $scenarios[$profile] = ['category' => $result['category'], 'risk' => $result['risk'], 'coverage' => $result['coverage']];
            $coverage[] = $result['coverage'];
            if (!in_array($label, ['human', 'bot'], true)) {
                return;
            }
            $y = (int) ($label === 'bot');
            $eligible = $result['category'] !== 'inconclusive';
            $counts[$label] = ($counts[$label] ?? 0) + 1;
            if (!$eligible) {
                $counts['inconclusive'] = ($counts['inconclusive'] ?? 0) + 1;
            }
            $pairs['rules'][] = [$result['risk'] / 100, $y, $eligible];
            $byLabel[$label][] = $result['coverage'];
            foreach ($result['detectors'] as $key => $detector) {
                $contributions[$key] = ($contributions[$key] ?? 0) + $detector['contribution'];
            }
            foreach ($models as $name => $model) {
                $t = hrtime(true);
                $ai = $model->predict($model->schema() === 2 ? [...$x, ...Features::session(null)] : $x);
                $elapsed = hrtime(true) - $t;
                $timing[$name] = ($timing[$name] ?? 0) + $elapsed;
                $pairs[$name][] = [$ai, $y];
                $hybrid = $score->score($config, $signals, $ai);
                $key = 'hybrid_' . $name;
                $timing[$key] = ($timing[$key] ?? 0) + (hrtime(true) - $t);
                $pairs[$key][] = [$hybrid['risk'] / 100, $y, $eligible];
            }
        });
        $groups = array_column($run['dataset']['samples'], 'group');
        $ruleTime = $run['summary']['mean_scoring_us'];
        unset($run);
        $metrics = [];
        foreach ($pairs as $name => $list) {
            $original = isset($models[$name]) ? .5 : $config['scoring']['high'] / 100;
            $chosen = $thresholds === null ? Evaluation::selectThreshold($list, $original) : $thresholds[$name];
            // Ranking measures the raw scores. Confusion matrices respect the
            // coverage gate and retain both classes of abstention separately.
            $stats = Evaluation::evaluate($list);
            $metrics[$name] = [
                'roc_auc' => $stats['roc_auc'],
                'average_precision' => $stats['average_precision'],
                'operating' => Evaluation::metrics($list, $original),
                'selected' => Evaluation::metrics($list, $chosen),
                'thresholds' => array_map(fn ($t) => Evaluation::metrics($list, $t), [.3, .5, .65, .8]),
                'mean_us' => isset($timing[$name]) ? $timing[$name] / 1000 / count($list) : $ruleTime,
            ];
        }

        return [
            'synthetic' => true, 'seed' => $seed, 'counts' => $counts, 'groups' => $groups,
            'coverage' => array_sum($coverage) / $count,
            'coverage_by_label' => array_map(fn ($v) => array_sum($v) / count($v), $byLabel),
            'scenarios' => $scenarios, 'metrics' => $metrics, 'contributions' => $contributions,
            'peak_bytes' => memory_get_peak_usage(true), 'elapsed_ms' => (hrtime(true) - $start) / 1e6,
        ];
    }
}
