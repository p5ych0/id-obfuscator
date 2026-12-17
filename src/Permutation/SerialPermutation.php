<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Permutation;

use P5ych0\IdObfuscator\Contracts\IntegerPermutation;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Exception\InvalidValue;

/** @internal Fixed mixed-radix permutation for serial-a3d7 format version 1. */
final readonly class SerialPermutation implements IntegerPermutation
{
    public const LETTER_BASE = 17576;
    public const DIGIT_BASE = 10000000;
    public const DOMAIN_SIZE = self::LETTER_BASE * self::DIGIT_BASE;

    public function __construct()
    {
        if (PHP_INT_SIZE !== 8) {
            throw new InvalidConfiguration('platform: 64-bit PHP is required.');
        }
    }

    public function forward(int $value): int
    {
        return $this->permute($value, false);
    }

    public function inverse(int $value): int
    {
        return $this->permute($value, true);
    }

    private function permute(int $value, bool $inverse): int
    {
        if ($value < 0 || $value >= self::DOMAIN_SIZE) {
            throw new InvalidValue('Value outside the serial-a3d7 permutation domain.');
        }

        $left = intdiv($value, self::DIGIT_BASE);
        $right = $value % self::DIGIT_BASE;
        for ($step = 0; $step < 8; ++$step) {
            $round = $inverse ? 7 - $step : $step;
            $even = $round % 2 === 0;
            $input = $even ? $right : $left;
            $modulus = $even ? self::LETTER_BASE : self::DIGIT_BASE;
            $digest = hash('sha256', 'p5id/a3d7|1|' . $round . '|' . $input, true);
            $hash = (ord($digest[0]) << 24) | (ord($digest[1]) << 16)
                | (ord($digest[2]) << 8) | ord($digest[3]);
            $offset = $hash % $modulus;
            $change = $inverse ? -$offset : $offset;
            // Adding the modulus keeps inverse subtraction nonnegative in PHP.
            if ($even) {
                $left = ($left + $modulus + $change) % $modulus;
            } else {
                $right = ($right + $modulus + $change) % $modulus;
            }
        }

        return $left * self::DIGIT_BASE + $right;
    }
}
