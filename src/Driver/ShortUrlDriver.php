<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Driver;

use P5ych0\IdObfuscator\Configuration\ShortUrlOptions;
use P5ych0\IdObfuscator\Contracts\BareVersionDriver;
use P5ych0\IdObfuscator\Exception\InvalidCode;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Exception\MalformedCode;
use P5ych0\IdObfuscator\Exception\NonCanonicalCode;
use P5ych0\IdObfuscator\Exception\OutOfRange;

/** @internal Compact, unprefixed URL format; construct through Registry. */
final readonly class ShortUrlDriver implements BareVersionDriver
{
    private ShortUrlOptions $options;

    public function __construct(
        string $alphabet = ShortUrlOptions::DEFAULT_ALPHABET,
        int $multiplier = 47,
        int $offset = 2341,
    ) {
        $this->options = ShortUrlOptions::fromValues($alphabet, $multiplier, $offset);
    }

    public function maximumId(): int
    {
        return $this->options->maximumId;
    }

    public function encode(int $value): string
    {
        if ($value < 1 || $value > $this->maximumId()) {
            throw new InvalidValue('ID outside the short-url domain.');
        }
        $number = $value * $this->options->multiplier + $this->options->offset;
        $alphabet = $this->options->alphabet;
        $position = 0;
        $encoded = '';
        do {
            $position = ($number % $alphabet->base + $position) % $alphabet->base;
            $encoded .= $alphabet->characters[$position];
            $number = intdiv($number, $alphabet->base);
        } while ($number !== 0);

        return $encoded;
    }

    public function decode(string $encoded): int
    {
        $number = $this->readNumber($encoded);
        if ($number <= $this->options->offset) {
            throw new OutOfRange('Decoded short-url ID must be positive.');
        }
        $unscaled = $number - $this->options->offset;
        if ($unscaled % $this->options->multiplier !== 0) {
            throw new MalformedCode('Code does not represent an integral short-url ID.');
        }
        $value = intdiv($unscaled, $this->options->multiplier);
        if ($this->encode($value) !== $encoded) {
            throw new NonCanonicalCode('Non-canonical short URL.');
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

    private function readNumber(string $encoded): int
    {
        $length = strlen($encoded);
        // Even binary needs at most 63 symbols for the supported integer domain.
        if ($length === 0 || $length > 63) {
            throw new MalformedCode('Invalid short URL length.');
        }
        $alphabet = $this->options->alphabet;
        $previous = 0;
        $digits = [];
        for ($index = 0; $index < $length; ++$index) {
            $position = $alphabet->digit($encoded[$index]);
            if ($position === null) {
                throw new MalformedCode('Character outside the short URL alphabet.');
            }
            $digits[] = ($position - $previous + $alphabet->base) % $alphabet->base;
            $previous = $position;
        }
        if ($length > 1 && $digits[$length - 1] === 0) {
            throw new NonCanonicalCode('Redundant most-significant zero digit.');
        }
        $number = 0;
        for ($index = $length - 1; $index >= 0; --$index) {
            $digit = $digits[$index];
            if ($number > intdiv(PHP_INT_MAX - $digit, $alphabet->base)) {
                throw new OutOfRange('Short URL exceeds the integer domain.');
            }
            $number = $number * $alphabet->base + $digit;
        }

        return $number;
    }
}
