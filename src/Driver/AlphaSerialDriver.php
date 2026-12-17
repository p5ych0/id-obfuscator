<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Driver;

use P5ych0\IdObfuscator\Contracts\BareVersionDriver;
use P5ych0\IdObfuscator\Exception\InvalidCode;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Format\AlphaSerialFormat;
use P5ych0\IdObfuscator\Permutation\SerialPermutation;

/** @internal Construct version drivers through Registry. */
final readonly class AlphaSerialDriver implements BareVersionDriver
{
    public const ALPHABET = AlphaSerialFormat::ALPHABET;
    public const MAXIMUM_ID = SerialPermutation::DOMAIN_SIZE;

    private SerialPermutation $permutation;

    public function __construct()
    {
        $this->permutation = new SerialPermutation();
    }

    public function maximumId(): int
    {
        return self::MAXIMUM_ID;
    }

    public function encode(int $value): string
    {
        if ($value < 1 || $value > self::MAXIMUM_ID) {
            throw new InvalidValue('ID outside the serial-a3d7 domain.');
        }

        return AlphaSerialFormat::format($this->permutation->forward($value - 1));
    }

    public function decode(string $encoded): int
    {
        return $this->permutation->inverse(AlphaSerialFormat::parse($encoded)) + 1;
    }

    public function tryDecode(string $encoded): ?int
    {
        try {
            return $this->decode($encoded);
        } catch (InvalidCode) {
            return null;
        }
    }
}
