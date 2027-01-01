<?php

declare(strict_types=1);

namespace OutSynth\Detection;

final class SessionEvidence
{
    public const LIMIT = 24;

    /** Newest first. Keep route strings local to this calculation. */
    public static function summarize(array $recent, int $failures, int $now, int $window): array
    {
        $times = [];
        $routes = [];
        foreach (array_slice($recent, 0, self::LIMIT) as $row) {
            $time = (int) $row['at_time'];
            if ($time > $now || $time < $now - $window) {
                continue;
            }
            $times[] = $time;
            $routes[] = $row['route'];
        }
        $count = count($times);
        $intervals = [];
        for ($i = 1; $i < $count; $i++) {
            $intervals[] = $times[$i - 1] - $times[$i];
        }
        $mean = $intervals ? array_sum($intervals) / count($intervals) : null;
        $deviation = $mean === null ? null : sqrt(array_sum(array_map(
            static fn ($value) => ($value - $mean) ** 2,
            $intervals
        )) / count($intervals));
        // Second-resolution timestamps cannot establish cadence for concurrent requests.
        $regular = count($intervals) >= 8 && min($intervals) > 0 && $deviation === 0.0;
        $cycle = null;
        for ($size = 2; $size <= 4 && $count >= 3 * $size; $size++) {
            $sequence = array_slice($routes, 0, $size);
            if (count(array_unique($sequence)) > 1 && array_slice($routes, 0, 3 * $size) === [...$sequence, ...$sequence, ...$sequence]) {
                $cycle = $size;
                break;
            }
        }
        // Require independent support for cadence so ordinary polling stays weak.
        $persistent = $regular && $mean <= 10 && ($cycle !== null || $failures >= 3);

        return [
            'window_seconds' => $window,
            'requests' => $count,
            'mean_interval' => $mean,
            'interval_sd' => $deviation,
            'regular' => $regular,
            'cycle' => $cycle,
            'protocol_failures' => $failures,
            'persistent' => $persistent,
        ];
    }
}
