<?php

declare(strict_types=1);

namespace OutSynth\MachineLearning;

final class Evaluation
{
    public static function metrics(array $pairs, float $threshold = .5): array
    {
        $tp = $tn = $fp = $fn = $abstainedBot = $abstainedHuman = 0;
        if (!($threshold >= 0 && $threshold <= 1)) {
            throw new \InvalidArgumentException('Invalid threshold');
        }
        foreach ($pairs as $pair) {
            [$score, $y] = $pair;
            $eligible = $pair[2] ?? true;
            if ((!is_float($score) && !is_int($score)) || !($score >= 0 && $score <= 1) || !in_array($y, [0, 1], true)) {
                throw new \InvalidArgumentException('Invalid evaluation sample');
            }
            if (!is_bool($eligible)) {
                throw new \InvalidArgumentException('Invalid eligibility');
            }
            if (!$eligible) {
                $y ? $abstainedBot++ : $abstainedHuman++;
                continue;
            }
            if ($score >= $threshold) {
                if ($y) {
                    $tp++;
                } else {
                    $fp++;
                }
            } else {
                if ($y) {
                    $fn++;
                } else {
                    $tn++;
                }
            }
        }
        $ratio = fn ($a, $b) => $b ? $a / $b : null;

        $recall = $ratio($tp, $tp + $fn + $abstainedBot);
        $specificity = $ratio($tn, $tn + $fp + $abstainedHuman);
        $conditional = $ratio($tp, $tp + $fn);
        $abstained = $abstainedBot + $abstainedHuman;

        return compact('threshold', 'tp', 'tn', 'fp', 'fn', 'recall', 'specificity', 'abstained') + [
            'abstained_bot' => $abstainedBot,
            'abstained_human' => $abstainedHuman,
            'inconclusive_rate' => $ratio($abstained, count($pairs)),
            'accuracy' => $ratio($tp + $tn, count($pairs)),
            'precision' => $ratio($tp, $tp + $fp),
            'conclusive_recall' => $conditional,
            'conclusive_specificity' => $ratio($tn, $tn + $fp),
            'f1' => $ratio(2 * $tp, 2 * $tp + $fp + $fn + $abstainedBot),
            'balanced_accuracy' => $recall === null || $specificity === null ? null : ($recall + $specificity) / 2,
            'fpr' => $ratio($fp, $tn + $fp + $abstainedHuman),
            'fnr' => $ratio($fn, $tp + $fn + $abstainedBot),
        ];
    }

    public static function selectThreshold(array $validation, float $original): float
    {
        $best = self::metrics($validation, $original);
        foreach ([.3, .5, .65, .8] as $threshold) {
            $candidate = self::metrics($validation, $threshold);
            // A strict improvement preserves the original threshold on ties.
            if ($candidate['balanced_accuracy'] > $best['balanced_accuracy']) {
                $best = $candidate;
            }
        }

        return $best['threshold'];
    }

    public static function evaluate(array $pairs): array
    {
        $metrics = self::metrics($pairs);
        usort($pairs, fn ($a, $b) => $b[0] <=> $a[0]);
        $positive = array_sum(array_column($pairs, 1));
        $negative = count($pairs) - $positive;
        $tp = $fp = 0;
        $auc = $ap = $lastX = $lastY = 0;
        $curve = [[0, 0, 1]];
        foreach ($pairs as $i => [$score,$y]) {
            if ($y) {
                $tp++;
            } else {
                $fp++;
            }
            if (isset($pairs[$i + 1]) && (float) $pairs[$i + 1][0] === (float) $score) {
                continue;
            }
            $x = $negative ? $fp / $negative : 0;
            $recall = $positive ? $tp / $positive : 0;
            $precision = $tp / ($tp + $fp);
            $auc += ($x - $lastX) * ($recall + $lastY) / 2;
            $ap += ($recall - $lastY) * $precision;
            $lastX = $x;
            $lastY = $recall;
            if (count($curve) < 199 && ($i % max(1, intdiv(count($pairs), 180)) === 0) || $i === count($pairs) - 1) {
                $curve[] = [$x, $recall, $precision];
            }
        }

        return $metrics + ['roc_auc' => $positive && $negative ? $auc : null, 'average_precision' => $positive ? $ap : null, 'curve' => $curve, 'thresholds' => array_map(fn ($t) => self::metrics($pairs, $t), [.25, .5, .75])];
    }
}
