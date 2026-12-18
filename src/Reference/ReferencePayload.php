<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Reference;

use P5ych0\IdObfuscator\Contracts\Reference;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Exception\MalformedCode;
use P5ych0\IdObfuscator\Exception\OutOfRange;
use P5ych0\IdObfuscator\Exception\UnsupportedVersion;
use P5ych0\IdObfuscator\Permutation\FeistelPermutation;

/** @internal The two textual codecs share the same sixteen-byte payload. */
final readonly class ReferencePayload
{
    private const MIN_VALUE = -2147483648;
    private const MAX_VALUE = 2147483647;
    private const UINT32_MODULUS = 4294967296;

    public function __construct()
    {
        if (PHP_INT_SIZE !== 8) {
            throw new InvalidConfiguration('platform: 64-bit PHP is required.');
        }
    }

    public function encode(Reference $reference): string
    {
        if ($reference->id < 1) {
            throw new InvalidValue('Reference ID must be positive.');
        }
        if ($reference->tag < 1 || $reference->tag > 255) {
            throw new InvalidValue('Reference tag must be between 1 and 255.');
        }
        if ($reference->flags < 0 || $reference->flags > 255) {
            throw new InvalidValue('Reference flags must be between 0 and 255.');
        }
        if ($reference->value !== null && ($reference->value < self::MIN_VALUE || $reference->value > self::MAX_VALUE)) {
            throw new InvalidValue('Reference value must be a signed 32-bit integer or null.');
        }

        $permuted = FeistelPermutation::f1(63, 'ref.' . $reference->tag . '.1')->forward($reference->id);
        $value = $reference->value ?? 0;
        if ($value < 0) {
            $value += self::UINT32_MODULUS;
        }
        $payload = '0001' . self::bits($reference->tag, 8)
            . ($reference->value === null ? '0' : '1') . '00000'
            . self::bits($permuted, 64) . self::bits($value, 32)
            . self::bits($reference->flags, 8);
        $wire = substr($payload, 0, 48) . '1000' . substr($payload, 48, 12)
            . '10' . substr($payload, 60);
        $bytes = '';
        for ($offset = 0; $offset < 128; $offset += 8) {
            $bytes .= chr(self::integer(substr($wire, $offset, 8)));
        }

        return $bytes;
    }

    public function decode(string $encoded): Reference
    {
        $payload = $this->unpackPayload($encoded);
        $tag = self::integer(substr($payload, 4, 8));
        if ($tag === 0 || $payload[18] !== '0') {
            throw new OutOfRange('Reference tag or ID field is outside its range.');
        }
        // Only the lower 63 ID bits enter integer arithmetic, never an unsigned 64-bit value.
        $permuted = self::integer(substr($payload, 19, 63));
        $value = self::integer(substr($payload, 82, 32));
        if ($payload[12] === '0' && $value !== 0) {
            throw new MalformedCode('An absent reference value must have zero data bits.');
        }
        if ($value > self::MAX_VALUE) {
            $value -= self::UINT32_MODULUS;
        }
        $id = FeistelPermutation::f1(63, 'ref.' . $tag . '.1')->inverse($permuted);
        if ($id === 0) {
            throw new OutOfRange('Reference ID must be positive.');
        }

        return new Reference(
            id: $id,
            tag: $tag,
            value: $payload[12] === '0' ? null : $value,
            flags: self::integer(substr($payload, 114, 8)),
        );
    }

    private function unpackPayload(string $encoded): string
    {
        if (strlen($encoded) !== 16) {
            throw new MalformedCode('Reference payload must contain sixteen bytes.');
        }
        $wire = '';
        for ($offset = 0; $offset < 16; ++$offset) {
            $wire .= self::bits(ord($encoded[$offset]), 8);
        }
        if (substr($wire, 48, 4) !== '1000' || substr($wire, 64, 2) !== '10') {
            throw new MalformedCode('Reference requires UUID version 8 and the RFC variant.');
        }
        $payload = substr($wire, 0, 48) . substr($wire, 52, 12) . substr($wire, 66);
        if (substr($payload, 0, 4) !== '0001') {
            throw new UnsupportedVersion('Unsupported reference structure version.');
        }
        if (substr($payload, 13, 5) !== '00000') {
            throw new MalformedCode('Reference reserved bits must be zero.');
        }

        return $payload;
    }

    private static function bits(int $value, int $width): string
    {
        return str_pad(decbin($value), $width, '0', STR_PAD_LEFT);
    }

    private static function integer(string $bits): int
    {
        $value = 0;
        $length = strlen($bits);
        for ($offset = 0; $offset < $length; ++$offset) {
            $value = ($value << 1) | ($bits[$offset] === '1' ? 1 : 0);
        }

        return $value;
    }
}
