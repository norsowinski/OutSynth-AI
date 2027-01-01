<?php

declare(strict_types=1);

namespace OutSynth\Tests;

use PHPUnit\Framework\TestCase;
use OutSynth\MachineLearning\Math;
use OutSynth\MachineLearning\NeuralNetwork;
use OutSynth\MachineLearning\LogisticRegression;
use OutSynth\MachineLearning\Evaluation;
use OutSynth\MachineLearning\Features;
use InvalidArgumentException;

final class MathTest extends TestCase
{
    public function testMatrixOperations(): void
    {
        self::assertSame([[1, 4], [2, 5], [3, 6]], Math::transpose([[1, 2, 3], [4, 5, 6]]));
        self::assertSame([[58., 64.], [139., 154.]], Math::multiply([[1, 2, 3], [4, 5, 6]], [[7, 8], [9, 10], [11, 12]]));
        self::assertSame(32., Math::dot([1, 2, 3], [4, 5, 6]));
        self::assertSame(0., Math::sigmoid(-1000));
        self::assertSame(1., Math::sigmoid(1000));
        self::assertSame(1000., Math::loss(-1000, 1));
        self::assertSame(0., Math::loss(1000, 1));
    }

    public function testInvalidVector(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Math::dot([1, INF], [1, 1]);
    }

    public function testInvalidShape(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Math::multiply([[1, 2]], [[1, 2]]);
    }

    public function testGradientAgainstFiniteDifferences(): void
    {
        foreach (['relu', 'leaky_relu', 'sigmoid', 'tanh'] as $activation) {
            $net = new NeuralNetwork(2, [3, 2], $activation, 7);
            $x = [.4, -.7];
            $g = $net->gradient($x, 1);
            $h = 1e-5;
            foreach ($net->layers as $i => $layer) {
                foreach ($layer as $j => $row) {
                    foreach ($row as $k => $w) {
                        $net->layers[$i][$j][$k] = $w + $h;
                        $plus = $net->loss($x, 1);
                        $net->layers[$i][$j][$k] = $w - $h;
                        $minus = $net->loss($x, 1);
                        $net->layers[$i][$j][$k] = $w;
                        self::assertEqualsWithDelta(($plus - $minus) / (2 * $h), $g[$i][$j][$k], 1e-7);
                    }
                }
            }
        }
    }

    public function testXorAndReproducibility(): void
    {
        $set = [['x' => [0, 0], 'y' => 0], ['x' => [0, 1], 'y' => 1], ['x' => [1, 0], 'y' => 1], ['x' => [1, 1], 'y' => 0]];
        $a = new NeuralNetwork(2, [8], 'tanh');
        $b = new NeuralNetwork(2, [8], 'tanh');
        self::assertSame($a->layers, $b->layers);
        self::assertSame(0, $a->layers[0][0][2]);
        $opts = ['epochs' => 150, 'rate' => .05];
        $history = $a->train($set, $set, $opts);
        $b->train($set, $set, $opts);
        self::assertSame($a->layers, $b->layers);
        self::assertLessThan($history[0]['train'], end($history)['train']);
        foreach ($set as $s) {
            self::assertEqualsWithDelta($s['y'], $a->predict($s['x']), .02);
        }
    }

    public function testLogisticSgd(): void
    {
        $a = new LogisticRegression(1);
        $data = [['x' => [-2], 'y' => 0], ['x' => [2], 'y' => 1]];
        $a->train($data, $data, ['epochs' => 60, 'optimizer' => 'sgd', 'batch' => 1, 'rate' => .1]);
        self::assertLessThan(.05, $a->predict([-2]));
        self::assertGreaterThan(.95, $a->predict([2]));
    }

    public function testFeatureMasks(): void
    {
        $x = array_fill(0, 11, null);
        $x[0] = 1;
        $y = $x;
        $y[0] = 3;
        $params = Features::fit([['x' => $x], ['x' => $y]]);
        self::assertSame(2, $params['mean'][0]);
        self::assertSame(1., $params['scale'][0]);
        $z = Features::transform($x, $params);
        self::assertSame(-1., $z[0]);
        self::assertSame(0, $z[11]);
        self::assertSame(1, $z[12]);
    }

    public function testMetricsTiesAndMissingClass(): void
    {
        $m = Evaluation::evaluate([[.9, 1], [.6, 0], [.6, 1], [.1, 0]]);
        self::assertSame(.875, $m['roc_auc']);
        self::assertEqualsWithDelta(5 / 6, $m['average_precision'], 1e-10);
        self::assertSame(2, $m['tp']);
        self::assertSame(1, $m['fp']);
        self::assertSame(1, $m['tn']);
        self::assertNull(Evaluation::evaluate([[.5, 1]])['roc_auc']);
        self::assertNull(Evaluation::metrics([])['precision']);
    }

    public function testAbstentionsAndThresholdSelection(): void
    {
        $rows = [[.8, 1], [.2, 0], [.9, 0, false], [.1, 1, false]];
        $m = Evaluation::metrics($rows);
        self::assertSame([1, 1, 0, 0], [$m['tp'], $m['tn'], $m['fp'], $m['fn']]);
        self::assertSame(.5, $m['recall']);
        self::assertSame(.5, $m['specificity']);
        self::assertSame(.5, $m['balanced_accuracy']);
        self::assertEquals(1, $m['conclusive_recall']);
        self::assertSame(.5, $m['inconclusive_rate']);
        self::assertSame(.65, Evaluation::selectThreshold($rows, .65));
        self::assertSame(.8, Evaluation::selectThreshold([[.82, 1], [.73, 0]], .5));
        self::assertNull(Evaluation::metrics([[.1, 0]])['balanced_accuracy']);
    }

    public function testEarlyStopping(): void
    {
        $n = new LogisticRegression(1);
        $s = [['x' => [0], 'y' => 0], ['x' => [0], 'y' => 1]];
        self::assertCount(3, $n->train($s, $s, ['epochs' => 15, 'patience' => 2]));
    }
}
