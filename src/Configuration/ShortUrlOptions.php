<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Configuration;

use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Radix\Alphabet;

/** @internal Validates compact URL parameters without constructing a driver. */
final readonly class ShortUrlOptions
{
    public const DEFAULT_ALPHABET = 'CB1Aqayku37HspzE8olFgmxvjhdDw04962frcnbet5i';

    private function __construct(
        public Alphabet $alphabet,
        public int $multiplier,
        public int $offset,
        public int $maximumId,
    ) {
    }

    public static function fromValues(string $alphabet, int $multiplier, int $offset): self
    {
        if (PHP_INT_SIZE !== 8) {
            throw new InvalidConfiguration('platform: 64-bit PHP is required.');
        }
        $alphabet = Alphabet::fromString($alphabet);
        if ($multiplier < 1) {
            throw new InvalidConfiguration('short-url.multiplier: expected a positive integer.');
        }
        if ($offset < 0 || $offset > PHP_INT_MAX - $multiplier) {
            throw new InvalidConfiguration('short-url.offset: expected a nonnegative integer leaving room for an ID.');
        }

        return new self($alphabet, $multiplier, $offset, intdiv(PHP_INT_MAX - $offset, $multiplier));
    }
}
