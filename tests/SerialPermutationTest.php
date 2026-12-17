<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Tests;

use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Permutation\SerialPermutation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SerialPermutationTest extends TestCase
{
    public function testBothInversePropertiesAndCollisionsAcross100000SeededSamples(): void
    {
        $seed = 'serial-a3d7-acceptance-1';
        $permutation = new SerialPermutation();
        $outputs = [];
        for ($index = 0; $index < 100000; ++$index) {
            $parts = unpack('Nhigh/Nlow', substr(hash('sha256', $seed . '|' . $index, true), 0, 8));
            $number = ((($parts['high'] & 0x7fffffff) << 32) | $parts['low']) % 175760000000;
            $message = "seed=$seed index=$index rank=$number";
            $forward = $permutation->forward($number);
            self::assertSame($number, $permutation->inverse($forward), $message);
            self::assertSame($number, $permutation->forward($permutation->inverse($number)), $message);
            self::assertSame($number, $outputs[$forward] ?? $number, 'Collision: ' . $message);
            $outputs[$forward] = $number;
        }
        self::assertGreaterThan(99990, count($outputs));
    }

    public function testMixedRadixBoundariesAndExactFrozenPermutationRanks(): void
    {
        $permutation = new SerialPermutation();
        foreach ([0, 1, 17575, 17576, 9999999, 10000000, 10000001, 175750000000, 175759999999] as $number) {
            $forward = $permutation->forward($number);
            $inverse = $permutation->inverse($number);
            self::assertGreaterThanOrEqual(0, $forward);
            self::assertLessThan(175760000000, $forward);
            self::assertGreaterThanOrEqual(0, $inverse);
            self::assertLessThan(175760000000, $inverse);
            self::assertSame($number, $permutation->inverse($forward));
            self::assertSame($number, $permutation->forward($inverse));
        }
        self::assertSame(104722522816, $permutation->inverse(0));
        self::assertSame(109710789237, $permutation->inverse(175759999999));
        self::assertSame(0, $permutation->forward(104722522816));
        self::assertSame(175759999999, $permutation->forward(109710789237));
    }

    public static function invalidRanks(): iterable
    {
        foreach ([-1, PHP_INT_MIN, 175760000000, PHP_INT_MAX] as $rank) {
            foreach (['forward', 'inverse'] as $method) {
                yield $method . '-' . $rank => [$method, $rank];
            }
        }
    }

    #[DataProvider('invalidRanks')]
    public function testOutOfDomainPermutationValuesAreRejected(string $method, int $rank): void
    {
        $this->expectException(InvalidValue::class);
        (new SerialPermutation())->$method($rank);
    }
}
