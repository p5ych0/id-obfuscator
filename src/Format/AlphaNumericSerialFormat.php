<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Format;

use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Exception\MalformedCode;

/** @internal Fixed-width base-26 letters and decimal digits for a nonnegative rank. */
final readonly class AlphaNumericSerialFormat
{
    public const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    public int $digitBase;
    public int $capacity;

    public function __construct(public int $letterCount = 3, public int $digitCount = 7)
    {
        if (!in_array($letterCount, [2, 3], true) || !in_array($digitCount, [6, 7], true)) {
            throw new InvalidConfiguration('Serial format requires 2 or 3 letters and 6 or 7 digits.');
        }
        $this->digitBase = 10 ** $digitCount;
        $this->capacity = (26 ** $letterCount) * $this->digitBase;
    }

    public function format(int $rank): string
    {
        if ($rank < 0 || $rank >= $this->capacity) {
            throw new InvalidValue('Rank outside the configured serial format domain.');
        }
        $prefix = intdiv($rank, $this->digitBase);
        $letters = '';
        for ($index = 0; $index < $this->letterCount; ++$index) {
            $letters = self::ALPHABET[$prefix % 26] . $letters;
            $prefix = intdiv($prefix, 26);
        }

        return $letters . ' ' . str_pad((string) ($rank % $this->digitBase), $this->digitCount, '0', STR_PAD_LEFT);
    }

    public function parse(string $code): int
    {
        if (preg_match('/\A[A-Z]{' . $this->letterCount . '} [0-9]{' . $this->digitCount . '}\z/D', $code) !== 1) {
            throw new MalformedCode('Expected the configured uppercase ASCII letter and decimal digit widths.');
        }
        $prefix = 0;
        for ($index = 0; $index < $this->letterCount; ++$index) {
            $prefix = $prefix * 26 + ord($code[$index]) - 65;
        }

        return $prefix * $this->digitBase + (int) substr($code, $this->letterCount + 1);
    }
}
