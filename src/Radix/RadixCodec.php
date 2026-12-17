<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Radix;

use P5ych0\IdObfuscator\Contracts\IntegerCodec;
use P5ych0\IdObfuscator\Exception\InvalidCode;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Exception\MalformedCode;
use P5ych0\IdObfuscator\Exception\NonCanonicalCode;
use P5ych0\IdObfuscator\Exception\OutOfRange;

final readonly class RadixCodec implements IntegerCodec
{
    public function __construct(public Alphabet $alphabet)
    {
        if (PHP_INT_SIZE !== 8) {
            throw new InvalidConfiguration('platform: 64-bit PHP is required.');
        }
    }

    public static function base32(): self
    {
        return new self(Alphabet::fromString(Alphabet::BASE32));
    }

    public static function base58(): self
    {
        return new self(Alphabet::fromString(Alphabet::BASE58));
    }

    public static function base62(): self
    {
        return new self(Alphabet::fromString(Alphabet::BASE62));
    }

    public function encode(int $value): string
    {
        if ($value < 0) {
            throw new InvalidValue('Expected a non-negative integer.');
        }
        $encoded = '';
        do {
            $encoded .= $this->alphabet->characters[$value % $this->alphabet->base];
            $value = intdiv($value, $this->alphabet->base);
        } while ($value !== 0);

        return strrev($encoded);
    }

    public function decode(string $encoded): int
    {
        return $this->read($encoded, false);
    }

    public function tryDecode(string $encoded): ?int
    {
        try {
            return $this->decode($encoded);
        } catch (InvalidCode) {
            return null;
        }
    }

    public function encodeFixed(int $value, int $width): string
    {
        if ($width < 1) {
            throw new InvalidValue('Fixed width must be positive.');
        }
        $encoded = $this->encode($value);
        if (strlen($encoded) > $width) {
            throw new InvalidValue('Integer does not fit the fixed width.');
        }

        return str_pad($encoded, $width, $this->alphabet->characters[0], STR_PAD_LEFT);
    }

    public function decodeFixed(string $encoded, int $width): int
    {
        if ($width < 1 || strlen($encoded) !== $width) {
            throw new MalformedCode('Unexpected fixed field width.');
        }

        return $this->read($encoded, true);
    }

    private function read(string $encoded, bool $fixed): int
    {
        if ($encoded === '') {
            throw new MalformedCode('Empty radix value.');
        }
        $length = strlen($encoded);
        for ($i = 0; $i < $length; ++$i) {
            if ($this->alphabet->digit($encoded[$i]) === null) {
                throw new MalformedCode('Character outside the alphabet.');
            }
        }
        if (!$fixed && $length > 1 && $encoded[0] === $this->alphabet->characters[0]) {
            throw new NonCanonicalCode('Leading zero in a variable-width value.');
        }
        $value = 0;
        for ($i = 0; $i < $length; ++$i) {
            $digit = $this->alphabet->digit($encoded[$i]);
            if ($digit === null) {
                throw new MalformedCode('Character outside the alphabet.');
            }
            if ($value > intdiv(PHP_INT_MAX - $digit, $this->alphabet->base)) {
                throw new OutOfRange('Radix value exceeds the integer range.');
            }
            $value = $value * $this->alphabet->base + $digit;
        }

        return $value;
    }
}
