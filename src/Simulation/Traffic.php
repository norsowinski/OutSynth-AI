<?php

declare(strict_types=1);

namespace OutSynth\Simulation;

use OutSynth\MachineLearning\Evaluation;
use OutSynth\Detection\Rules;
use OutSynth\Http\RequestContext;
use OutSynth\Scoring\RiskScoreEngine;
use OutSynth\Policy\Policy;
use OutSynth\MachineLearning\Features;
use OutSynth\Contracts\Classifier;
use Random\Randomizer;
use Random\Engine\Mt19937;

final class Traffic
{
    public static function scenarios(): array
    {
        // Ground truth describes the generator, including automation with ordinary signals.
        return [
            'desktop' => ['human'],
            'mobile' => ['human', ['browser' => ['ua' => 'Android', 'touch' => 5, 'platform' => 'Linux', 'webdriver' => false]]],
            'server' => ['human', ['cpu' => ['median' => 5, 'version' => 1]]],
            'consumer_automation' => ['bot', ['browser' => ['webdriver' => true]]],
            'headless' => ['bot', ['browser' => ['ua' => 'HeadlessChrome', 'webdriver' => true], 'gpu' => ['renderer' => 'SwiftShader']]],
            'automated_burst' => ['bot', [
                'browser' => ['ua' => 'HeadlessChrome', 'webdriver' => true],
                'gpu' => ['renderer' => 'SwiftShader'],
                'canvas' => ['consistent' => false],
                'behavior' => ['moves' => 100, 'variance' => 0, 'regularity' => 1],
            ], false, 120, 'datacenter'],
            'http_client' => ['bot', [], true],
            'burst' => ['bot', [], false, 90],
            'datacenter' => ['human', [], false, 1, 'datacenter'],
            'privacy' => ['human', ['browser' => [], 'gpu' => []]],
            'vpn' => ['human', [], false, 1, 'vpn'],
            'restricted' => ['human', [], true],
            'vm' => ['human', ['gpu' => ['renderer' => 'LLVMpipe']]],
            'accessibility' => ['human', ['behavior' => ['keys' => 20]]],
            'crawler' => ['legitimate', ['browser' => ['webdriver' => true]]],
            'conflict' => ['bot', ['browser' => ['ua' => 'Windows', 'platform' => 'Linux', 'language' => 'de', 'languages' => ['en'], 'webdriver' => false]]],
            'ordinary_automation' => ['bot'],
            'repetitive' => ['bot', ['behavior' => ['moves' => 45, 'regularity' => 1, 'variance' => 0]]],
            'unknown' => ['unknown', [], true]
        ];
    }

    public static function run(array $config, int $count, int $seed, ?Classifier $model = null, ?callable $observe = null): array
    {
        if ($count < 1 || $count > 10000 || $seed < 1 || $seed > 2147483647) {
            throw new \InvalidArgumentException('Invalid simulation limits');
        }
        $rng = new Randomizer(new Mt19937($seed));
        $scoring = new RiskScoreEngine();
        $policyEngine = new Policy();
        $scenarios = self::scenarios();
        $names = array_keys($scenarios);
        $samples = [];
        $results = [];
        $pairs = [];
        $eligible = [];
        $coverage = 0;
        $distribution = [];
        $inference = 0;
        $ruleTime = 0;
        $start = hrtime(true);
        for ($i = 0; $i < $count; $i++) {
            $name = $names[$i % count($names)];
            [$label,$overrides,$pending,$hits,$network] = $scenarios[$name] + [1 => [], 2 => false, 3 => $rng->getInt(1, 12), 4 => 'unknown'];
            $data = $pending ? [] : $overrides + ['browser' => ['ua' => 'Windows', 'platform' => 'Win32', 'webdriver' => false], 'gpu' => ['renderer' => 'Physical'], 'canvas' => ['consistent' => true], 'behavior' => ['moves' => 20, 'regularity' => .7, 'variance' => 1]];
            $agent = $name === 'mobile' ? 'Android' : 'Windows';
            $ctx = ['data' => $data, 'request' => new RequestContext('192.0.2.1', agent:$agent), 'hits' => $hits, 'network' => $network, 'profile' => [], 'old' => []];
            if ($name === 'automated_burst') {
                $ctx['fresh'] = true;
                $ctx['prior'] = hash('sha256', 'synthetic prior render');
                $ctx['fingerprint'] = hash('sha256', 'synthetic new render');
            }
            $signals = [];
            foreach ($config['detection'] as $key => $option) {
                if ($option['enabled']) {
                    $signals[$key] = Rules::detect($key, $ctx);
                }
            }
            $x = Features::extract($signals);
            $inputs = $model instanceof \OutSynth\MachineLearning\Model && $model->schema() === 2
                ? [...$x, ...Features::session(null)] : $x;
            $id = hash('sha256', 'synthetic/v2:' . $seed . ':' . $i);
            $samples[] = compact('id', 'label', 'x') + ['group' => $id];
            $t = hrtime(true);
            $ai = $config['ml']['enabled'] ? $model?->predict($inputs) : null;
            $inference += hrtime(true) - $t;
            $t = hrtime(true);
            $result = $scoring->score($config, $signals, $ai) + ['pending' => $pending];
            $ruleTime += hrtime(true) - $t;
            if ($observe !== null) {
                $observe($signals, $result, $name, $label, $x);
            }
            $policy = $policyEngine->decide($config, $result, '192.0.2.1', '/', $hits);
            $category = $result['category'];
            $coverage += $result['coverage'];
            $distribution[$category] = ($distribution[$category] ?? 0) + 1;
            $results[$name] = ['expected' => $label, 'category' => $category, 'decision' => $policy, 'risk' => $result['risk']];
            if (in_array($label, ['human', 'bot'], true)) {
                $pairs[] = [(int) ($category === 'high'), (int) ($label === 'bot'), $category !== 'inconclusive'];
                if ($category !== 'inconclusive') {
                    $eligible[] = end($pairs);
                }
            }
        }

        return [
            'dataset' => ['version' => 1, 'source' => 'synthetic/v2', 'samples' => $samples],
            'summary' => [
                'synthetic' => true,
                'seed' => $seed,
                'sessions' => $count,
                'distribution' => $distribution,
                'scenarios' => $results,
                'metrics' => Evaluation::metrics($pairs),
                'classified_metrics' => Evaluation::metrics($eligible),
                'abstained' => count($pairs) - count($eligible),
                'mean_coverage' => $coverage / $count,
                'mean_scoring_us' => $ruleTime / 1000 / $count,
                'mean_us' => (hrtime(true) - $start) / 1000 / $count,
                'mean_inference_us' => $model && $config['ml']['enabled'] ? $inference / 1000 / $count : null,
            ],
        ];
    }
}
