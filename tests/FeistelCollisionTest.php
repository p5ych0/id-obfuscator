<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Tests;

use P5ych0\IdObfuscator\Driver\FeistelSerialDriver;
use P5ych0\IdObfuscator\Permutation\ConfigurableFeistelPermutation;
use PHPUnit\Framework\TestCase;

final class FeistelCollisionTest extends TestCase
{
    public function testEveryValueInSmallBinaryDomainsHasAUniqueImage(): void
    {
        // Min/max keys exercise two, four and eight rounds, including complemented keys.
        foreach (range(2, 8) as $bits) {
            $mask = (1 << $bits) - 1;
            $maximum = (1 << ($bits * 2)) - 1;
            foreach ([1 << ($bits - 1), 0xDC1FA093, 0xFFFFFFFF] as $key) {
                $permutation = new ConfigurableFeistelPermutation($key, $mask);
                $seen = [];
                for ($value = 0; $value <= $maximum; ++$value) {
                    $encoded = $permutation->forward($value);
                    self::assertSame($value, $permutation->inverse($encoded));
                    self::assertArrayNotHasKey($encoded, $seen, "bits=$bits key=$key value=$value");
                    $seen[$encoded] = true;
                }
                self::assertCount($maximum + 1, $seen);
                self::assertSame(0, min(array_keys($seen)));
                self::assertSame($maximum, max(array_keys($seen)));
            }
        }
    }

    public function testEverySupportedMaskWidthAndKeyBoundaryIsExactlyReversible(): void
    {
        foreach (range(2, 31) as $bits) {
            $mask = (1 << $bits) - 1;
            $maximum = (1 << ($bits * 2)) - 1;
            $minimumKey = 1 << ($bits - 1);
            foreach (array_unique([$minimumKey, $minimumKey + 1, 0xDC1FA093, 0xFFFFFFFF]) as $key) {
                $permutation = new ConfigurableFeistelPermutation($key, $mask);
                $values = [0, 1, $mask - 1, $mask, $mask + 1, $maximum - 1, $maximum];
                if ($bits >= 27) {
                    $values = [...$values, (1 << 53) - 1, 1 << 53, (1 << 53) + 1];
                }
                for ($index = 0; $index < 128; ++$index) {
                    $bytes = unpack('Nhigh/Nlow', substr(hash('sha256', "all-feistel-widths|$bits|$index", true), 0, 8));
                    $values[] = ((($bytes['high'] & 0x3FFFFFFF) << 32) | $bytes['low']) & $maximum;
                }
                foreach (array_unique($values) as $value) {
                    $encoded = $permutation->forward($value);
                    self::assertGreaterThanOrEqual(0, $encoded);
                    self::assertLessThanOrEqual($maximum, $encoded);
                    self::assertSame($value, $permutation->inverse($encoded), "bits=$bits key=$key id=$value");
                    self::assertSame($value, $permutation->forward($permutation->inverse($value)));
                }
            }
        }
    }

    public function testPrintedSerialsRemainUniqueWithinEachImmutableConfiguration(): void
    {
        foreach ([[2, 6, 14], [2, 7, 16], [3, 6, 17], [3, 7, 18]] as [$letters, $digits, $bits]) {
            $mask = (1 << $bits) - 1;
            $maximum = (1 << ($bits * 2)) - 1;
            $samples = [1 => true, 7 => true, 42 => true, $mask => true, $mask + 1 => true, $maximum - 1 => true, $maximum => true];
            // Multiplication by an odd number is injective modulo the binary domain.
            for ($index = 0; $index < 100000; ++$index) {
                $value = ($index * 65537 + 12345) & $maximum;
                if ($value !== 0) {
                    $samples[$value] = true;
                }
            }
            self::assertGreaterThanOrEqual(100000, count($samples));
            foreach ([1 << ($bits - 1), 0xDC1FA093, 0xFFFFFFFF] as $key) {
                $driver = new FeistelSerialDriver($key, $mask, true, $letters, $digits);
                $seen = [];
                foreach (array_keys($samples) as $value) {
                    $code = $driver->encode($value);
                    self::assertArrayNotHasKey($code, $seen, "layout=$letters/$digits key=$key id=$value");
                    self::assertSame($value, $driver->decode($code));
                    self::assertSame($letters + 1 + $digits, strlen($code));
                    $seen[$code] = true;
                }
                self::assertCount(count($samples), $seen);
            }
        }
    }
}
