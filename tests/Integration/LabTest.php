<?php

declare(strict_types=1);

namespace OutSynth\Tests;

use OutSynth\Config;
use OutSynth\Hardware\Measurements;
use OutSynth\Hardware\References;
use OutSynth\Storage\Database;
use PHPUnit\Framework\TestCase;
use InvalidArgumentException;

final class LabTest extends TestCase
{
    private Database $db;
    private Measurements $lab;

    protected function setUp(): void
    {
        $config = (new Config(['storage' => ['dsn' => 'sqlite::memory:']], false))->values;
        $this->db = new Database($config['storage']);
        $this->db->migrate();
        $this->lab = new Measurements($this->db, $config);
    }

    private function record(): array
    {
        return [
            'version' => 1,
            'id' => '01234567-abcd-4123-8123-0123456789ab',
            'source' => 'voluntary-lab',
            'verified' => false,
            'quality' => 'usable',
            'manual' => ['cpu' => 'Known model', 'gpu' => 'Known graphics', 'environment' => 'vm'],
            'observed' => [
                'browser' => ['platform' => 'Linux', 'webdriver' => true],
                'canvas' => ['consistent' => true, 'version' => 1],
                'gpu' => ['api' => 'webgl2', 'version' => 1, 'renderer' => 'LLVMpipe'],
                'cpu' => ['version' => 1, 'median' => 4, 'min' => 3, 'max' => 5, 'mad' => .1, 'p90' => 5, 'samples' => 7, 'wasm' => true, 'workers' => 1, 'simd' => .1],
            ],
        ];
    }

    public function testVoluntaryImportDoesNotPromoteReferences(): void
    {
        $record = $this->record();
        $csv = "version,measurement_json\r\n1,\"" . str_replace('"', '""', json_encode($record)) . "\"\r\n";
        $this->lab->import(Measurements::fromCsv($csv));
        self::assertSame([$record], $this->lab->read()['records']);
        self::assertSame(1, $this->lab->summary()['webdriver']);
        self::assertSame(0, $this->lab->summary()['verified']);
        self::assertSame([], (new References($this->db))->read('hardware')['profiles']);
        $this->expectException(InvalidArgumentException::class);
        $this->lab->import($record);
    }

    public function testRejectsUntrustedFieldsAndQualityClaims(): void
    {
        $record = $this->record();
        foreach ([
            ['verified' => true], ['source' => 'synthetic'], ['quality' => 'variable'],
            ['manual' => ['cpu' => 'a', 'gpu' => '', 'environment' => 'other']],
            ['observed' => ['browser' => ['ua' => 'private']]],
            ['observed' => ['browser' => ['cores' => 4], 'cpu' => ['p90' => 1] + $record['observed']['cpu']]],
            ['observed' => ['browser' => ['cores' => 4], 'cpu' => ['mad' => 1.5] + $record['observed']['cpu']]],
            ['observed' => ['browser' => ['cores' => 4], 'behavior' => ['keys' => 1]]],
        ] as $invalid) {
            try {
                $this->lab->import($invalid + $record);
                self::fail('Accepted an invalid lab record');
            } catch (InvalidArgumentException) {
                self::assertSame(0, $this->lab->summary()['total']);
            }
        }
        $this->expectException(InvalidArgumentException::class);
        Measurements::fromCsv("version,measurement_json\n1,{}\n1,{}\n");
    }

    public function testComparisonRequiresMatchedWorkloadAndStableTiming(): void
    {
        $refs = new References($this->db);
        $profile = ['family' => 'Test group', 'median' => 4, 'mad' => .1, 'samples' => 10, 'verified' => true, 'benchmark' => 1, 'provenance' => 'measured', 'wasm' => true, 'workers' => 1];
        $refs->save('hardware', ['version' => 1, 'source' => 'test fixture', 'profiles' => [$profile]]);
        $cpu = $this->record()['observed']['cpu'];
        self::assertSame('experimental', $refs->compare($cpu)['status']);
        foreach ([['mad' => 1.1], ['workers' => 0], ['wasm' => false], ['samples' => 2], ['version' => 2]] as $mismatch) {
            self::assertSame('insufficient', $refs->compare($mismatch + $cpu)['status']);
        }
        $this->expectException(InvalidArgumentException::class);
        $refs->save('hardware', ['version' => 1, 'source' => 'test fixture', 'profiles' => [['wasm' => 'yes'] + $profile]]);
    }
}
