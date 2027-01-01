<?php

declare(strict_types=1);

namespace OutSynth\Policy;

final class Policy
{
    public function decide(array $c, array $result, string $ip, string $path, int $hits, bool $verified = false): string
    {
        $matches = static function (array $routes) use ($path): bool {
            foreach ($routes as $route) {
                if ($path === $route || str_starts_with($path, rtrim($route, '/') . '/')) {
                    return true;
                }
            }

            return false;
        };
        if ($matches($c['excluded']) || !$matches($c['protected']) || \OutSynth\Http\Network::matches($ip, $c['allow'])) {
            return 'allow';
        }
        if ($c['mode'] === 'monitor') {
            return 'monitor';
        }
        if (\OutSynth\Http\Network::matches($ip, $c['deny'])) {
            return 'block';
        }
        if ($c['mode'] === 'rate_limit' && $hits > $c['limit']) {
            return 'rate_limit';
        }
        if ($verified && ($c['mode'] === 'challenge' || ($c['missing'] === 'challenge' && ($result['pending'] || $result['category'] === 'inconclusive')))) {
            return $c['challenge_pass'];
        }
        if ($result['pending'] || $result['category'] === 'inconclusive') {
            return $c['missing'];
        }
        if ($result['category'] !== 'high') {
            return 'allow';
        }

        if ($c['mode'] === 'block' && isset($result['detectors'])) {
            $direct = $result['detectors']['automation'];
            $behavior = $result['detectors']['behavior'];
            if (($result['rule'] ?? 0) < $c['scoring']['high'] || !$direct['outcome'] || !$behavior['outcome'] || !($behavior['evidence']['persistent'] ?? false)
                || $direct['contribution'] <= 0 || $behavior['contribution'] <= 0) {
                return 'monitor';
            }
        }

        return $c['mode'] === 'rate_limit' ? 'monitor' : $c['mode'];
    }
}
