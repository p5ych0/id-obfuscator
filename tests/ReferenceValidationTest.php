<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Tests;

use P5ych0\IdObfuscator\Contracts\Reference;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Exception\MalformedCode;
use P5ych0\IdObfuscator\Exception\NonCanonicalCode;
use P5ych0\IdObfuscator\Exception\OutOfRange;
use P5ych0\IdObfuscator\Exception\UnsupportedVersion;
use P5ych0\IdObfuscator\Reference\Base64UrlCodec;
use P5ych0\IdObfuscator\Reference\UuidV8Codec;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReferenceValidationTest extends TestCase
{
    private const UUID = '1010185f-6430-8c93-acee-010000000000';
    private const BASE64 = 'EBAYX2QwjJOs7gEAAAAAAA';

    public static function invalidValues(): iterable
    {
        $rows = [
            'zero-id' => [0, 1, null, 0],
            'negative-id' => [-1, 1, null, 0],
            'zero-tag' => [42, 0, null, 0],
            'negative-tag' => [42, -1, null, 0],
            'large-tag' => [42, 256, null, 0],
            'negative-flags' => [42, 1, null, -1],
            'large-flags' => [42, 1, null, 256],
            'small-value' => [42, 1, -2147483649, 0],
            'large-value' => [42, 1, 2147483648, 0],
            'int-max-value' => [42, 1, PHP_INT_MAX, 0],
            'int-min-value' => [42, 1, PHP_INT_MIN, 0],
        ];
        foreach ([UuidV8Codec::class, Base64UrlCodec::class] as $codec) {
            foreach ($rows as $name => $row) {
                yield $codec . ':' . $name => [$codec, $row];
            }
        }
    }

    #[DataProvider('invalidValues')]
    public function testEncodingRejectsOutOfDomainFields(string $codecClass, array $row): void
    {
        $reference = new Reference(...$row);
        $this->expectException(InvalidValue::class);
        (new $codecClass())->encode($reference);
    }

    public static function malformedUuids(): iterable
    {
        foreach ([
            '', strtoupper(self::UUID), ' ' . self::UUID, self::UUID . "\n",
            '{' . self::UUID . '}', str_replace('-', '', self::UUID),
            'urn:uuid:' . self::UUID, substr(self::UUID, 1), self::UUID . '0',
            str_replace('acee', 'acée', self::UUID), str_replace('185f', '185g', self::UUID),
            '1010185f-6430-8c93-acee-010000000000' . "\0",
        ] as $index => $code) {
            yield 'uuid-' . $index => [$code];
        }
    }

    #[DataProvider('malformedUuids')]
    public function testUuidGrammarIsExact(string $code): void
    {
        $this->expectException(MalformedCode::class);
        (new UuidV8Codec())->decode($code);
    }

    public static function malformedBase64Values(): iterable
    {
        foreach ([
            '', self::BASE64 . '=', self::BASE64 . '==', substr(self::BASE64, 1),
            self::BASE64 . 'A', ' ' . self::BASE64, self::BASE64 . "\n",
            substr(self::BASE64, 0, -1) . '/', substr(self::BASE64, 0, -1) . '+',
            substr(self::BASE64, 0, -1) . 'é', self::UUID, str_repeat('A', 128),
            substr(self::BASE64, 0, -1) . "\0",
        ] as $index => $code) {
            yield 'base64-' . $index => [$code];
        }
    }

    #[DataProvider('malformedBase64Values')]
    public function testBase64GrammarRejectsPaddingAndNonUrlAlphabet(string $code): void
    {
        $this->expectException(MalformedCode::class);
        (new Base64UrlCodec())->decode($code);
    }

    public static function nonCanonicalBase64Values(): iterable
    {
        // The final four bits carry no data in an unpadded 16-byte encoding.
        foreach (str_split('BCDEFGHIJKLMNOP') as $tail) {
            yield 'unused-pad-bits-' . $tail => [substr(self::BASE64, 0, -1) . $tail];
        }
    }

    #[DataProvider('nonCanonicalBase64Values')]
    public function testBase64RejectsAliasesWithNonzeroUnusedBits(string $code): void
    {
        self::assertSame(
            base64_decode(self::BASE64 . '==', true),
            base64_decode($code . '==', true),
        );
        $this->expectException(NonCanonicalCode::class);
        (new Base64UrlCodec())->decode($code);
    }

    public static function invalidPayloads(): iterable
    {
        $bytes = hex2bin(str_replace('-', '', self::UUID));
        $rows = [];
        foreach ([0x00, 0x20, 0xf0] as $schema) {
            $rows['structure-version-' . $schema] = [self::replaceByte($bytes, 0, $schema), UnsupportedVersion::class];
        }
        foreach ([0x00, 0x10, 0x40, 0x70, 0x90, 0xf0] as $version) {
            $rows['uuid-version-' . $version] = [self::replaceByte($bytes, 6, $version | 0x0c), MalformedCode::class];
        }
        foreach ([0x00, 0x40, 0xc0] as $variant) {
            $rows['uuid-variant-' . $variant] = [self::replaceByte($bytes, 8, $variant | 0x2c), MalformedCode::class];
        }
        foreach ([[1, 0x04], [1, 0x02], [1, 0x01], [2, 0x80], [2, 0x40]] as [$offset, $mask]) {
            $rows['reserved-' . $offset . '-' . $mask] = [
                self::replaceByte($bytes, $offset, ord($bytes[$offset]) | $mask), MalformedCode::class,
            ];
        }
        $rows['zero-tag'] = [self::replaceByte($bytes, 1, 0x00), OutOfRange::class];
        $rows['high-id-bit'] = [self::replaceByte($bytes, 2, ord($bytes[2]) | 0x20), OutOfRange::class];
        $rows['null-with-nonzero-value'] = [self::replaceByte($bytes, 14, 0x01), MalformedCode::class];
        // Frozen independently from F1(0) in scope ref.1.1; a reference must recover a positive ID.
        $rows['restored-zero-id'] = [hex2bin('101016539eef8095a2aa890000000000'), OutOfRange::class];
        foreach ($rows as $name => [$payload, $exception]) {
            $hex = bin2hex($payload);
            $uuid = substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4)
                . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
            $base64 = rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');
            yield 'uuid:' . $name => [UuidV8Codec::class, $uuid, $exception];
            yield 'base64:' . $name => [Base64UrlCodec::class, $base64, $exception];
        }
    }

    #[DataProvider('invalidPayloads')]
    public function testBothFormatsEnforceStructureAndValueDomain(string $codecClass, string $code, string $exception): void
    {
        $this->expectException($exception);
        (new $codecClass())->decode($code);
    }

    private static function replaceByte(string $bytes, int $offset, int $value): string
    {
        $bytes[$offset] = chr($value);
        return $bytes;
    }
}
