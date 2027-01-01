<?php

declare(strict_types=1);

namespace OutSynth\Fingerprinting;

final class Fingerprint
{
    public static function canonical(array $value): string
    {
        $normalize = function (array $items) use (&$normalize): array {
            if (!array_is_list($items)) {
                ksort($items, SORT_STRING);
            }
            foreach ($items as $key => $v) {
                $items[$key] = is_array($v) ? $normalize($v) : (is_string($v) ? trim($v) : $v);
            }

            return $items;
        };

        return json_encode($normalize($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function hash(array $data): ?string
    {
        $stable = array_intersect_key($data, array_flip(['browser', 'canvas', 'gpu', 'audio']));
        foreach (['canvas', 'gpu', 'audio'] as $name) {
            if (isset($stable[$name])) {
                $stable[$name] = array_intersect_key($stable[$name], array_flip(['hash', 'renderer', 'version']));
            }
        }
        if (isset($stable['browser'])) {
            unset($stable['browser']['permissions'],$stable['browser']['webdriver']);
        }

        return $stable ? hash('sha256', 'outsynth/v1:' . self::canonical($stable)) : null;
    }
}
