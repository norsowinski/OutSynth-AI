<?php

declare(strict_types=1);

namespace OutSynth\MachineLearning;

final class Features
{
    public const VERSION = 1;
    public const NAMES = ['automation', 'browser', 'http', 'network', 'frequency', 'canvas', 'gpu', 'cpu', 'behavior', 'fingerprint', 'audio'];
    public const SESSION_NAMES = [...self::NAMES, 'requests', 'mean_interval', 'interval_sd', 'cycle', 'protocol_failures'];

    public static function names(int $version): array
    {
        return match ($version) {
            1 => self::NAMES,
            2 => self::SESSION_NAMES,
            default => throw new \InvalidArgumentException('Unsupported feature schema'),
        };
    }

    public static function session(?array $history): array
    {
        if ($history === null) {
            return array_fill(0, 5, null);
        }

        return [
            $history['requests'],
            $history['mean_interval'] === null ? null : min(1000, $history['mean_interval']),
            $history['interval_sd'] === null ? null : min(1000, $history['interval_sd']),
            $history['requests'] >= 6 ? ($history['cycle'] ?? 0) : null,
            min(1000, $history['protocol_failures']),
        ];
    }

    public static function extract(array $signals): array
    {
        return array_map(fn ($name) => ($signals[$name]->status ?? '') === 'success' ? min(1000, $signals[$name]->value) : null, self::NAMES);
    }

    public static function validate(array $values, int $version = self::VERSION): void
    {
        if (!array_is_list($values) || count($values) !== count(self::names($version))) {
            throw new \InvalidArgumentException('Invalid feature schema');
        }
        foreach ($values as $v) {
            if ($v !== null && (!(is_int($v) || is_float($v)) || !($v >= 0 && $v <= 1000))) {
                throw new \InvalidArgumentException('Invalid feature');
            }
        }
    }

    public static function fit(array $training, int $version = self::VERSION): array
    {
        $mean = [];
        $scale = [];
        $rows = array_column($training, 'x');
        if (!$rows || count($rows) !== count($training)) {
            throw new \InvalidArgumentException('Training features required');
        }
        foreach ($rows as $row) {
            self::validate($row, $version);
        }
        foreach (self::names($version) as $i => $name) {
            $values = array_filter(array_column($rows, $i), fn ($v) => $v !== null);
            $m = $values ? array_sum($values) / count($values) : 0;
            $sd = $values ? sqrt(array_sum(array_map(fn ($v) => ($v - $m) ** 2, $values)) / count($values)) : 0;
            $mean[] = $m;
            $scale[] = $sd < 1e-6 ? 1 : $sd;
        }

        return ['mean' => $mean, 'scale' => $scale];
    }

    public static function transform(array $x, array $params): array
    {
        $version = count($params['mean']) === count(self::SESSION_NAMES) ? 2 : 1;
        self::validate($x, $version);
        if (count($params['scale']) !== count($x)) {
            throw new \InvalidArgumentException('Invalid preprocessing length');
        }
        $z = [];
        $missing = [];
        foreach ($x as $i => $v) {
            $z[] = $v === null ? 0 : max(-8, min(8, ($v - $params['mean'][$i]) / $params['scale'][$i]));
            $missing[] = (int) ($v === null);
        }

        return [...$z, ...$missing];
    }
}
