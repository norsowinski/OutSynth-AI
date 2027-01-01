<?php

declare(strict_types=1);

namespace OutSynth\Tests;

use PHPUnit\Framework\TestCase;
use OutSynth\MachineLearning\Evaluation;
use OutSynth\MachineLearning\NeuralNetwork;
use OutSynth\MachineLearning\LogisticRegression;
use OutSynth\MachineLearning\Math;
use OutSynth\Scoring\RiskScoreEngine;
use OutSynth\Contracts\Signal;
use OutSynth\Config;
use InvalidArgumentException;

final class AuditMathTest extends TestCase
{
    public function testOneStepGradientDescentWithL2ExcludesBias(): void
    {
        $n = new LogisticRegression(1, weights:[[[.5, -.5]]]);
        $sample = [['x' => [1], 'y' => 1]];
        $n->train($sample, $sample, ['optimizer' => 'sgd', 'epochs' => 1, 'l2' => .1, 'rate' => .2, 'balance' => false]);
        self::assertEqualsWithDelta(.59, $n->layers[0][0][0], 1e-12);
        self::assertEqualsWithDelta(-.4, $n->layers[0][0][1], 1e-12);
    }

    public function testAdamUpdateWithBiasCorrection(): void
    {
        $n = new LogisticRegression(1, weights:[[[0, 0]]]);
        $sample = [['x' => [2], 'y' => 1]];
        $n->train($sample, $sample, ['optimizer' => 'adam', 'epochs' => 1, 'rate' => .01, 'l2' => 0, 'balance' => false]);
        self::assertEqualsWithDelta(.01 / (1 + 1e-8), $n->layers[0][0][0], 1e-12);
        self::assertEqualsWithDelta(.005 / (.5 + 1e-8), $n->layers[0][0][1], 1e-12);
    }

    public function testGradientAtSaturationAndExtremeProjections(): void
    {
        $n = new LogisticRegression(1, weights:[[[1000, 0]]]);
        self::assertSame(1., $n->predict([1]));
        self::assertSame(0., $n->predict([-1]));
        self::assertSame(1000., $n->loss([1], 0));
        self::assertSame(1., $n->gradient([1], 0)[0][0][0]);
        self::assertSame(-1., $n->gradient([-1], 1)[0][0][1]);
    }

    public function testNumericTiesAreOrderInvariant(): void
    {
        $a = Evaluation::evaluate([[1, 0], [1., 1], [.2, 0]]);
        $b = Evaluation::evaluate([[1., 1], [1, 0], [.2, 0]]);
        self::assertSame($a['roc_auc'], $b['roc_auc']);
        self::assertSame(.75, $a['roc_auc']);
        self::assertSame(.5, $a['average_precision']);
        $this->expectException(InvalidArgumentException::class);
        Evaluation::metrics([[NAN, 1]]);
    }

    public function testNonFiniteTrainingAndInvalidTargetsAreRejected(): void
    {
        $n = new NeuralNetwork(2);
        foreach ([['x' => [INF, 1], 'y' => 1], ['x' => [1, 2], 'y' => 2], ['x' => [1], 'y' => 0]] as $s) {
            try {
                $n->train([$s], [$s]);
                self::fail('Invalid input accepted');
            } catch (InvalidArgumentException) {
                self::assertSame(0, $n->layers[0][0][2]);
            }
        }
        $this->expectException(InvalidArgumentException::class);
        Math::loss(INF, 1);
    }

    public function testCorroborationNeedsIndependentSupportAndRespectsLimits(): void
    {
        $c = (new Config([], false))->values;
        $engine = new RiskScoreEngine();
        $direct = new Signal(1, 'Observed', 1, ['headless' => true, 'webdriver' => true]);
        $weak = new Signal(1, 'Observed', 1, ['headless' => true, 'webdriver' => false]);
        $software = new Signal(1, 'Software', .6);
        $base = ['http' => new Signal(0, 'ok'), 'frequency' => new Signal(1, 'low'), 'network' => new Signal(0, 'unknown'), 'browser' => new Signal(0, 'ok')];
        foreach ([['automation' => $direct], ['gpu' => $software], ['automation' => $weak, 'gpu' => $software]] as $signals) {
            $result = $engine->score($c, $signals + $base);
            self::assertSame(0., $result['corroboration']);
            self::assertNotSame('high', $result['category']);
        }
        $signals = ['automation' => $direct, 'gpu' => $software] + $base;
        $a = $engine->score($c, $signals);
        self::assertGreaterThan(0, $a['corroboration']);
        self::assertLessThanOrEqual(100, $a['risk']);
        $c['detection']['gpu']['weight'] = 0;
        self::assertSame(0., $engine->score($c, $signals)['corroboration']);
        $c['detection']['gpu']['weight'] = 8;
        $c['scoring']['corroboration'] = 0;
        self::assertEqualsWithDelta($a['rule'] - $a['corroboration'], $engine->score($c, $signals)['rule'], 1e-10);
    }

    public function testNormalizedRulesAndAiWeights(): void
    {
        $c = (new Config(['scoring' => ['rule' => .2, 'ai' => .6]], false))->values;
        $s = new RiskScoreEngine();
        $a = $s->score($c, ['automation' => new Signal(1, 'test')], .75);
        self::assertEqualsWithDelta(.25 * $a['rule'] + 56.25, $a['risk'], 1e-10);
        self::assertSame('inconclusive', $a['category']);
        self::assertTrue($s->score($c, [], .9)['fallback']);
        $this->expectException(InvalidArgumentException::class);
        new Config(['scoring' => ['corroboration' => 2]], false);
    }
}
