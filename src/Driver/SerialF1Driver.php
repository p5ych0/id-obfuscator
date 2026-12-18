<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Driver;

use P5ych0\IdObfuscator\Checksum\CrockfordChecksum;
use P5ych0\IdObfuscator\Contracts\CanonicalBodyDriver;
use P5ych0\IdObfuscator\Exception\ChecksumMismatch;
use P5ych0\IdObfuscator\Exception\InvalidCode;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Exception\NonCanonicalCode;
use P5ych0\IdObfuscator\Exception\OutOfRange;
use P5ych0\IdObfuscator\Exception\UnsupportedVersion;
use P5ych0\IdObfuscator\Format\SerialFormatter;
use P5ych0\IdObfuscator\Permutation\FeistelPermutation;
use P5ych0\IdObfuscator\Radix\RadixCodec;

/** @internal Construct version drivers through Registry. */
final readonly class SerialF1Driver implements CanonicalBodyDriver
{
    public const MAXIMUM_ID = 68719476735;

    private RadixCodec $radix;
    private FeistelPermutation $permutation;
    private SerialFormatter $formatter;
    private CrockfordChecksum $checksum;

    public function __construct(private int $version)
    {
        if ($version < 1 || $version > 15) {
            throw new InvalidConfiguration('serial-f1.version: expected 1..15.');
        }
        $this->radix = RadixCodec::base32();
        $this->permutation = FeistelPermutation::f1(36, 'print.' . $version);
        $this->formatter = new SerialFormatter();
        $this->checksum = new CrockfordChecksum();
    }

    public function maximumId(): int
    {
        return self::MAXIMUM_ID;
    }

    public function encode(int $value): string
    {
        if ($value < 1 || $value > self::MAXIMUM_ID) {
            throw new InvalidValue('ID outside the serial domain.');
        }
        $packed = ($this->version << 36) | $this->permutation->forward($value);
        $data = $this->radix->encodeFixed($packed, 8);

        return $this->formatter->format($data . $this->checksum->calculate($data));
    }

    public static function readVersion(string $encoded): int
    {
        $compact = (new SerialFormatter())->parse($encoded);
        $data = substr($compact, 0, 8);
        if (!(new CrockfordChecksum())->verify($data, $compact[8])) {
            throw new ChecksumMismatch('Invalid serial check symbol.');
        }

        return RadixCodec::base32()->decodeFixed($data, 8) >> 36;
    }

    public function decode(string $encoded): int
    {
        if (self::readVersion($encoded) !== $this->version) {
            throw new UnsupportedVersion('Serial slot does not belong to this version.');
        }
        $data = substr($this->formatter->parse($encoded), 0, 8);
        $packed = $this->radix->decodeFixed($data, 8);
        $value = $this->permutation->inverse($packed & self::MAXIMUM_ID);
        if ($value < 1) {
            throw new OutOfRange('Decoded ID must be positive.');
        }
        if ($this->encode($value) !== $encoded) {
            throw new NonCanonicalCode('Non-canonical serial number.');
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
