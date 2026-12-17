<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Format;

use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Exception\MalformedCode;

/** @internal Canonical three-letter/seven-digit representation of a nonnegative rank. */
final readonly class AlphaSerialFormat
{
    public const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    public const DIGIT_BASE = 10000000;
    public const MAXIMUM_RANK = 175760000000 - 1;

    public static function format(int $rank): string
    {
        if ($rank < 0 || $rank > self::MAXIMUM_RANK) {
            throw new InvalidValue('Rank outside the three-letter serial format domain.');
        }
        $prefix = intdiv($rank, self::DIGIT_BASE);

        return self::ALPHABET[intdiv($prefix, 676)]
            . self::ALPHABET[intdiv($prefix, 26) % 26]
            . self::ALPHABET[$prefix % 26]
            . ' ' . str_pad((string) ($rank % self::DIGIT_BASE), 7, '0', STR_PAD_LEFT);
    }

    public static function parse(string $code): int
    {
        if (preg_match('/\A[A-Z]{3} [0-9]{7}\z/D', $code) !== 1) {
            throw new MalformedCode('Expected three uppercase ASCII letters, one space and seven digits.');
        }
        $prefix = (ord($code[0]) - 65) * 676 + (ord($code[1]) - 65) * 26 + ord($code[2]) - 65;

        return $prefix * self::DIGIT_BASE + (int) substr($code, 4);
    }
}
