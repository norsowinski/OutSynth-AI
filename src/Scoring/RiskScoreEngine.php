<?php

declare(strict_types=1);

namespace OutSynth\Scoring;

use OutSynth\Contracts\Signal;

final class RiskScoreEngine
{
    public function score(array $settings, array $signals, ?float $ai = null): array
    {
        $r = $settings['scoring'];
        $breakdown = [];
        $groups = [];
        $weight = 0;
        $covered = 0;
        foreach ($settings['detection'] as $id => $option) {
            $signal = $option['enabled'] ? ($signals[$id] ?? Signal::missing()) : Signal::missing('disabled');
            if (!$signal instanceof Signal) {
                $signal = Signal::missing('failed');
            }
            $w = $option['enabled'] ? min($option['weight'], $option['max']) : 0;
            $q = $signal->status === 'success' ? $signal->quality : 0;
            $weight += $w;
            $covered += $w * $q;
            $value = min(1, $signal->value / $option['threshold']);
            $amount = $w * $value * $q;
            $groups[$option['group']][$id] = $amount;
            $breakdown[$id] = [
                'id' => $id,
                'version' => 1,
                'status' => $signal->status,
                'value' => $signal->value,
                'outcome' => $value >= 1 && $q > 0,
                'quality' => $q,
                'explanation' => $signal->explanation,
                'evidence' => $signal->evidence,
                'contribution' => $amount,
            ];
        }
        $total = 0;
        foreach ($groups as $group => $amounts) {
            $sum = array_sum($amounts);
            $factor = $sum > 0 ? min(1, ($r['groups'][$group] ?? $sum) / $sum) : 1;
            foreach ($amounts as $id => $amount) {
                $breakdown[$id]['contribution'] = $amount * $factor;
                $total += $amount * $factor;
            }
        }
        $coverage = $weight ? $covered / $weight : 0;
        $rule = $weight ? 100 * $total / $weight : 0;
        // A single automation indicator, shared IP or software renderer is weak
        // evidence. Only a joint observation can add the interaction term.
        $corroboration = 0.0;
        $automation = $breakdown['automation'] ?? [];
        if (($automation['outcome'] ?? false)
            && ($automation['evidence']['webdriver'] ?? false) === true
            && ($automation['evidence']['headless'] ?? false) === true
        ) {
            $support = 0.0;
            foreach (['gpu', 'canvas', 'behavior', 'frequency'] as $name) {
                if (($breakdown[$name]['outcome'] ?? false) && $breakdown[$name]['contribution'] > 0) {
                    $support = max($support, $breakdown[$name]['contribution'] / $settings['detection'][$name]['max']);
                }
            }
            $strength = $automation['contribution'] / max(1, $settings['detection']['automation']['max']);
            $corroboration = (100 - $rule) * ($r['corroboration'] ?? 0) * $strength * $support;
            $rule += $corroboration;
        }
        // Repeated navigation at a measured cadence independently supports a
        // direct automation signal. Apply the interaction once, even when the
        // browser also exposes a headless signature and a software renderer.
        $behavior = $breakdown['behavior'] ?? [];
        if (($automation['outcome'] ?? false) && ($behavior['outcome'] ?? false)
            && ($behavior['evidence']['persistent'] ?? false)) {
            $strength = $automation['contribution'] / max(1, $settings['detection']['automation']['max']);
            $support = $behavior['contribution'] / max(1, $settings['detection']['behavior']['max']);
            $joint = (100 - $rule + $corroboration) * ($r['corroboration'] ?? 0) * $strength * $support;
            $rule += max(0, $joint - $corroboration);
            $corroboration = max($joint, $corroboration);
        }
        $mix = $r['rule'] + $r['ai'];
        $hybrid = $covered > 0 && $ai !== null && $ai >= 0 && $ai <= 1 && $mix > 0 && $r['ai'] > 0;
        $risk = $hybrid ? ($rule * $r['rule'] + 100 * $ai * $r['ai']) / $mix : $rule;
        $category = $covered === 0 || $coverage < $r['coverage'] ? 'inconclusive' : ($risk >= $r['high'] ? 'high' : ($risk >= $r['medium'] ? 'medium' : 'low'));

        return ['rule' => $rule, 'corroboration' => $corroboration, 'ai' => $hybrid ? $ai : null, 'fallback' => !$hybrid, 'risk' => $risk, 'coverage' => $coverage, 'category' => $category, 'detectors' => $breakdown];
    }
}
