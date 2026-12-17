<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Checksum;

use P5ych0\IdObfuscator\Contracts\Checksum;
use P5ych0\IdObfuscator\Radix\RadixCodec;

final readonly class CrockfordChecksum implements Checksum
{
    public const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ*~$=U';

    public function calculate(string $value): string
    {
        return self::ALPHABET[RadixCodec::base32()->decodeFixed($value, 8) % 37];
    }

    public function verify(string $value, string $check): bool
    {
        return $this->calculate($value) === $check;
    }
}
