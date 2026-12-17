<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Tests;

use P5ych0\IdObfuscator\Contracts\Reference;
use P5ych0\IdObfuscator\Contracts\ReferenceCodec;
use P5ych0\IdObfuscator\Reference\Base64UrlCodec;
use P5ych0\IdObfuscator\Reference\UuidV8Codec;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class ReferenceVectorTest extends TestCase
{
    public static function frozenReferences(): iterable
    {
        $data = json_decode(
            file_get_contents(__DIR__ . '/Fixtures/reference-vectors.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        foreach ($data['uuid_v8'] as $index => $row) {
            yield 'reference-' . $index => [$row];
        }
    }

    #[DataProvider('frozenReferences')]
    public function testFrozenFormatsEncodeAndDecodeTheSameBytes(array $row): void
    {
        $reference = new Reference(
            id: Vectors::integer($row['id']),
            tag: $row['tag'],
            value: $row['value'],
            flags: $row['flags'],
        );
        $uuid = new UuidV8Codec();
        $base64 = new Base64UrlCodec();

        self::assertInstanceOf(ReferenceCodec::class, $uuid);
        self::assertInstanceOf(ReferenceCodec::class, $base64);
        self::assertSame($row['uuid'], $uuid->encode($reference));
        self::assertSame($row['base64url'], $base64->encode($reference));
        self::assertEquals($reference, $uuid->decode($row['uuid']));
        self::assertEquals($reference, $base64->decode($row['base64url']));
        $uuidBytes = hex2bin(str_replace('-', '', $row['uuid']));
        $base64Bytes = base64_decode(strtr($row['base64url'], '-_', '+/') . '==', true);
        self::assertSame(16, strlen($uuidBytes));
        self::assertSame($uuidBytes, $base64Bytes);
        self::assertSame(8, ord($uuidBytes[6]) >> 4);
        self::assertSame(0x80, ord($uuidBytes[8]) & 0xc0);
    }

    public function testNullAndZeroHaveDistinctFrozenRepresentations(): void
    {
        foreach ([new UuidV8Codec(), new Base64UrlCodec()] as $codec) {
            $absent = new Reference(id: 42, tag: 1);
            $zero = new Reference(id: 42, tag: 1, value: 0);
            self::assertNotSame($codec->encode($absent), $codec->encode($zero));
            self::assertNull($codec->decode($codec->encode($absent))->value);
            self::assertSame(0, $codec->decode($codec->encode($zero))->value);
        }
    }

    public function testReferenceIsFinalReadonlyAndSupportsNamedArguments(): void
    {
        $type = new ReflectionClass(Reference::class);
        self::assertTrue($type->isFinal());
        self::assertTrue($type->isReadOnly());
        $reference = new Reference(flags: 3, value: -12, tag: 1, id: 42);
        self::assertSame('1018185f-6430-8c93-acee-01fffffff403', (new UuidV8Codec())->encode($reference));
    }

    public static function permutedFieldBoundaries(): iterable
    {
        // Independently calculated inverse-F1 values: the stored field may be zero or signed BIGINT max.
        yield 'zero-permuted-id' => [
            '194040081931395065', 1,
            '10100000-0000-8000-8000-000000000000', 'EBAAAAAAgACAAAAAAAAAAA',
        ];
        yield 'maximum-permuted-id' => [
            '8531002203893389473', 255,
            '1ff01fff-ffff-8fff-bfff-ff0000000000', 'H_Af____j_-___8AAAAAAA',
        ];
    }

    #[DataProvider('permutedFieldBoundaries')]
    public function testFullPermutedIdDomainRemainsValid(string $id, int $tag, string $uuid, string $base64): void
    {
        $reference = new Reference(id: Vectors::integer($id), tag: $tag);
        self::assertSame($uuid, (new UuidV8Codec())->encode($reference));
        self::assertSame($base64, (new Base64UrlCodec())->encode($reference));
        self::assertEquals($reference, (new UuidV8Codec())->decode($uuid));
        self::assertEquals($reference, (new Base64UrlCodec())->decode($base64));
    }

    public function testSeededRoundTripsCoverTagsFlagsAndIntegerBoundaries(): void
    {
        $uuid = new UuidV8Codec();
        $base64 = new Base64UrlCodec();
        $seed = 'reference-properties-v1';
        for ($index = 0; $index < 1024; ++$index) {
            $parts = unpack('Nhigh/Nlow/Nvalue', substr(hash('sha256', $seed . '|' . $index, true), 0, 12));
            $id = (($parts['high'] & 0x7fffffff) << 32) | $parts['low'];
            $value = $parts['value'] >= 2147483648 ? $parts['value'] - 4294967296 : $parts['value'];
            $reference = new Reference(
                id: match ($index % 8) {
                    0 => 1,
                    1 => PHP_INT_MAX,
                    2 => 9007199254740991,
                    3 => 9007199254740992,
                    4 => 9007199254740993,
                    default => max(1, $id),
                },
                tag: $index % 255 + 1,
                value: match ($index % 5) {
                    0 => null,
                    1 => 0,
                    2 => -2147483648,
                    3 => 2147483647,
                    default => $value,
                },
                flags: $index % 256,
            );
            $message = 'seed=' . $seed . ' index=' . $index;
            $uuidCode = $uuid->encode($reference);
            $base64Code = $base64->encode($reference);
            self::assertEquals($reference, $uuid->decode($uuidCode), $message);
            self::assertEquals($reference, $base64->decode($base64Code), $message);
            self::assertSame(
                hex2bin(str_replace('-', '', $uuidCode)),
                base64_decode(strtr($base64Code, '-_', '+/') . '==', true),
                $message,
            );
        }
    }
}
