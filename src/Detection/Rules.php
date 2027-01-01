<?php

declare(strict_types=1);

namespace OutSynth\Detection;

use OutSynth\Contracts\Signal;

final class Rules
{
    public static function detect(string $name, array $c): Signal
    {
        $d = $c['data'];
        $b = $d['browser'] ?? [];
        $r = $c['request'];
        $gpu = $d['gpu'] ?? [];
        $behavior = $d['behavior'] ?? [];
        $intervals = $c['intervals'] ?? [];
        $regular = ($c['session']['regular'] ?? false) || count($intervals) >= 8 && min($intervals) > 0 && max($intervals) === min($intervals);
        $ua = $b['ua'] ?? '';
        $headless = preg_match('/HeadlessChrome|PhantomJS|SlimerJS/i', $ua . ' ' . $r->agent);
        $webdriver = $b['webdriver'] ?? false;
        $software = preg_match('/swiftshader|llvmpipe|softpipe|software rasterizer|microsoft basic render/i', $gpu['renderer'] ?? '');
        $platform = $b['platform'] ?? '';
        $mismatch = ($platform !== '' && $ua !== '' && ((str_contains($ua, 'Windows') && !str_contains($platform, 'Win')) || (str_contains($ua, 'Macintosh') && !str_contains($platform, 'Mac') && !($b['touch'] ?? 0))));

        return match($name) {
            'automation' => $headless || isset($b['webdriver']) ? new Signal($headless || $webdriver ? 1 : 0, 'WebDriver or headless signature', 1, ['webdriver' => $b['webdriver'] ?? null, 'headless' => (bool) $headless]) : Signal::missing(),
            'browser' => $b ? new Signal((int) $mismatch + (int) (isset($b['language'],$b['languages'][0]) && $b['language'] !== $b['languages'][0]) + (int) (isset($b['width'],$b['availableWidth']) && $b['width'] < $b['availableWidth']) + (int) (isset($b['features']) && str_contains($ua, 'Chrome/') && !in_array('fetch', $b['features'], true)), 'Platform, language, display and API consistency', 0.8) : Signal::missing(),
            'http' => new Signal((int) ($ua !== '' && $r->agent !== $ua) + (int) ($r->agent === '') + (int) ($r->language !== '' && isset($b['language']) && strtolower(substr($r->language, 0, 2)) !== strtolower(substr($b['language'], 0, 2))) + (int) ($r->platform !== '' && $platform !== '' && !str_contains(strtolower($platform), strtolower(substr($r->platform, 0, 3)))), 'HTTP and browser header agreement', 0.9),
            'network' => new Signal((int) in_array($c['network'], ['hosting', 'datacenter', 'proxy', 'vpn'], true), 'Local range classification', 0.7, ['type' => $c['network']]),
            'frequency' => new Signal($c['hits'], 'Requests in the current window', 1, ['count' => $c['hits']]),
            'canvas' => isset($d['canvas']['consistent']) ? new Signal((int) !$d['canvas']['consistent'], 'Repeated rendering difference', 0.7) : Signal::missing(),
            'gpu' => isset($gpu['renderer']) ? new Signal($software, 'Software renderer indicator', 0.6) : Signal::missing(),
            'cpu' => isset($c['profile']['distance']) ? new Signal($c['profile']['distance'], 'Experimental reference distance', $c['profile']['quality'], $c['profile']) : Signal::missing('inconclusive'),
            'behavior' => self::behavior($behavior, $regular, $c['session']['persistent'] ?? false),
            'fingerprint' => isset($c['prior'],$c['fingerprint']) && ($c['fresh'] ?? false) ? new Signal((int) ($c['prior'] !== $c['fingerprint']), 'Change within session', 0.6) : Signal::missing('inconclusive'),
            'audio' => isset($d['audio']['hash'],$c['old']['audio']['hash']) && ($c['fresh'] ?? false) ? new Signal((int) ($d['audio']['hash'] !== $c['old']['audio']['hash']), 'Offline processing change', 0.5) : Signal::missing('inconclusive'),
            default => Signal::missing()
        };
    }

    private static function behavior(array $behavior, bool $regular, bool $persistent): Signal
    {
        // Keyboard-only, touch and visibility transitions make pointer timing
        // incomparable. Keep request evidence independent of browser interaction.
        $pointer = ($behavior['moves'] ?? 0) >= 12 && !($behavior['visibility'] ?? 0) && !($behavior['touches'] ?? 0);
        if (!$pointer && !$regular) {
            return Signal::missing('inconclusive');
        }
        $repetitive = $pointer && ($behavior['regularity'] ?? 0) > .98 && ($behavior['variance'] ?? 1) < .01;

        return new Signal((int) ($regular || $repetitive), 'Repetitive pointer motion or request intervals', .5, ['persistent' => $persistent, 'regular' => $regular, 'pointer' => $repetitive]);
    }
}
