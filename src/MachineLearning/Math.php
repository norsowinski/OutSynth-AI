<?php

declare(strict_types=1);

namespace OutSynth\MachineLearning;

use InvalidArgumentException;

final class Math
{
    public static function vector(array $values, int $size): array
    {
        if (!array_is_list($values) || count($values) !== $size || !$size) {
            throw new InvalidArgumentException('Invalid shape');
        }
        foreach ($values as $v) {
            if ((!is_float($v) && !is_int($v)) || !is_finite($v) || abs($v) > 1e12) {
                throw new InvalidArgumentException('Invalid number');
            }
        }

        return $values;
    }

    public static function dot(array $a, array $b): float
    {
        self::vector($a, count($b));
        self::vector($b, count($a));
        $sum = 0;
        foreach ($a as $i => $v) {
            $sum += $v * $b[$i];
        }

        return $sum;
    }

    public static function transpose(array $a): array
    {
        if (!$a || !array_is_list($a) || !is_array($a[0])) {
            throw new InvalidArgumentException('Invalid matrix');
        }
        $result = [];
        foreach ($a as $row) {
            foreach (self::vector($row, count($a[0])) as $i => $n) {
                $result[$i][] = $n;
            }
        }

        return $result;
    }

    public static function multiply(array $a, array $b): array
    {
        $columns = self::transpose($b);
        self::transpose($a);

        return array_map(fn ($row) => array_map(fn ($col) => self::dot($row, $col), $columns), $a);
    }

    public static function sigmoid(float $x): float
    {
        $e = exp(-abs($x));

        return $x >= 0 ? 1 / (1 + $e) : $e / (1 + $e);
    }

    public static function loss(float $logit, int $y): float
    {
        if (!is_finite($logit) || ($y !== 0 && $y !== 1)) {
            throw new InvalidArgumentException('Invalid loss input');
        }

        return max($logit, 0) - $y * $logit + log1p(exp(-abs($logit)));
    }

    public static function activate(string $name, float $x): float
    {
        return match($name) {
            'relu' => max(0, $x),'leaky_relu' => max(.01 * $x, $x),'tanh' => tanh($x),'sigmoid' => self::sigmoid($x),default => throw new InvalidArgumentException('Unknown activation')
        };
    }

    public static function derivative(string $name, float $x): float
    {
        return match($name) {
            'relu' => $x > 0 ? 1 : 0,'leaky_relu' => $x > 0 ? 1 : .01,'tanh' => 1 - tanh($x) ** 2,'sigmoid' => self::sigmoid($x) * (1 - self::sigmoid($x)),default => throw new InvalidArgumentException('Unknown activation')
        };
    }
}
