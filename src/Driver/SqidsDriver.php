<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Driver;

use P5ych0\IdObfuscator\Bridge\Sqids\SqidsSequenceCodec;
use P5ych0\IdObfuscator\Contracts\VersionDriver;
use P5ych0\IdObfuscator\Exception\InvalidCode;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Exception\MalformedCode;
use P5ych0\IdObfuscator\Exception\NonCanonicalCode;
use P5ych0\IdObfuscator\Exception\OutOfRange;
use P5ych0\IdObfuscator\Exception\WrongProfile;

/** @internal Construct version drivers through Registry. */
final readonly class SqidsDriver implements VersionDriver
{
    private SqidsSequenceCodec $codec;

    /** @param list<string> $blocklist */
    public function __construct(private int $tag, private int $version, int $minLength, array $blocklist)
    {
        if ($tag < 1 || $tag > 255 || $version < 1 || $version > 255) {
            throw new InvalidConfiguration('sqids: invalid tag or version.');
        }
        $this->codec = new SqidsSequenceCodec($minLength, $blocklist);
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

        return $this->codec->encode($this->tag, $this->version, $value);
    }

    public function decode(string $encoded): int
    {
        $values = $this->codec->decodeValues($encoded);
        if (count($values) !== 3) {
            throw new MalformedCode('Expected three Sqids fields.');
        }
        if ($values[0] !== $this->tag || $values[1] !== $this->version) {
            throw new WrongProfile('Unexpected Sqids type or version marker.');
        }
        $value = $values[2];
        if ($value < 1) {
            throw new OutOfRange('Decoded ID must be positive.');
        }
        if ($this->encode($value) !== $encoded) {
            throw new NonCanonicalCode('Non-canonical Sqids body.');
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
