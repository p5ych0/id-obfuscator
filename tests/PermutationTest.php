<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Tests;

use P5ych0\IdObfuscator\Permutation\FeistelPermutation;
use PHPUnit\Framework\TestCase;

final class PermutationTest extends TestCase
{
    public function test_both_inverse_properties_for_100000_deterministic_samples_per_width(): void
    {
        $seed = 'p5id-acceptance-1';
        foreach ([36, 63] as $width) {
            $maximum = $width === 63 ? PHP_INT_MAX : (1 << 36) - 1;
            $permutation = FeistelPermutation::f1($width, 'test.1');
            for ($index = 0; $index < 100000; ++$index) {
                $bytes = hash('sha256', $seed.'|'.$index, true);
                $parts = unpack('Nhigh/Nlow', substr($bytes, 0, 8));
                $number = ((($parts['high'] & 0x7fffffff) << 32) | $parts['low']) & $maximum;
                $message = "seed=$seed width=$width index=$index id=$number";
                self::assertSame($number, $permutation->inverse($permutation->forward($number)), $message);
                self::assertSame($number, $permutation->forward($permutation->inverse($number)), $message);
            }
        }
    }
}
