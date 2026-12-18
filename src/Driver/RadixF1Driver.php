<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Driver;

use P5ych0\IdObfuscator\Contracts\CanonicalBodyDriver;
use P5ych0\IdObfuscator\Exception\InvalidCode;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Exception\MalformedCode;
use P5ych0\IdObfuscator\Exception\NonCanonicalCode;
use P5ych0\IdObfuscator\Exception\OutOfRange;
use P5ych0\IdObfuscator\Exception\WrongProfile;
use P5ych0\IdObfuscator\Permutation\FeistelPermutation;
use P5ych0\IdObfuscator\Radix\RadixCodec;

/** @internal Construct version drivers through Registry. */
final readonly class RadixF1Driver implements CanonicalBodyDriver
{
    private RadixCodec $radix;
    private FeistelPermutation $permutation;
    private string $marker;

    public function __construct(string $prefix, int $tag, int $version)
    {
        if (
            preg_match('/\A[a-z][a-z0-9]{1,11}\z/D', $prefix) !== 1
            || $tag < 1 || $tag > 255 || $version < 1 || $version > 255
        ) {
            throw new InvalidConfiguration('radix-f1: invalid prefix, tag or version.');
        }
        $this->radix = RadixCodec::base62();
        $this->marker = $this->radix->encodeFixed($tag * 256 + $version, 3);
        $this->permutation = FeistelPermutation::f1(63, $prefix . '.' . $version);
    }

    public function maximumId(): int
    {
        return PHP_INT_MAX;
    }

    public function encode(int $value): string
    {
        if ($value < 1) {
            throw new InvalidValue('Public IDs must be positive.');
        }

        return $this->marker . $this->radix->encode($this->permutation->forward($value));
    }

    public function decode(string $encoded): int
    {
        if (strlen($encoded) > 128 || preg_match('/\A[A-Za-z0-9]{4,}\z/D', $encoded) !== 1) {
            throw new MalformedCode('Invalid radix-f1 body.');
        }
        if (substr($encoded, 0, 3) !== $this->marker) {
            throw new WrongProfile('Unexpected type or version marker.');
        }
        $value = $this->permutation->inverse($this->radix->decode(substr($encoded, 3)));
        if ($value < 1) {
            throw new OutOfRange('Decoded ID must be positive.');
        }
        if ($this->encode($value) !== $encoded) {
            throw new NonCanonicalCode('Non-canonical radix-f1 body.');
        }

        return $value;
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
