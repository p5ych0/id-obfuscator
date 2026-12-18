<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Format;

/** @internal Canonical three-letter/seven-digit representation of a nonnegative rank. */
final readonly class AlphaSerialFormat
{
    public const ALPHABET = AlphaNumericSerialFormat::ALPHABET;
    public const DIGIT_BASE = 10000000;
    public const MAXIMUM_RANK = 175760000000 - 1;

    public static function format(int $rank): string
    {
        return (new AlphaNumericSerialFormat())->format($rank);
    }

    public static function parse(string $code): int
    {
        return (new AlphaNumericSerialFormat())->parse($code);
    }
}
