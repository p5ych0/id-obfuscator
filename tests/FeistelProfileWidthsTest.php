<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Tests;

use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Registry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FeistelProfileWidthsTest extends TestCase
{
    public static function layouts(): iterable
    {
        yield [2, 6, 0x3FFF, 268435455, 'AA 999999'];
        yield [2, 7, 0xFFFF, 4294967295, 'AA 9999999'];
        yield [3, 6, 0x1FFFF, 17179869183, 'AAA 999999'];
        yield [3, 7, 0x3FFFF, 68719476735, 'AAA 9999999'];
    }

    #[DataProvider('layouts')]
    public function testConfiguredWidthsReachTheCodecAndDiagnostics(
        int $letters,
        int $digits,
        int $mask,
        int $maximum,
        string $format,
    ): void {
        $config = self::config(['letter_count' => $letters, 'digit_count' => $digits, 'mask' => $mask]);
        $registry = Registry::fromArray($config);
        $profile = $registry->profile();
        self::assertSame($maximum, $registry->describe()['max_id']);
        self::assertSame($format, $registry->describe()['format']);
        self::assertSame($format, $registry->describe()['version_details'][1]['format']);
        self::assertArrayNotHasKey('key', $registry->describe());
        foreach ([1, 42, $maximum] as $id) {
            $code = $profile->encode($id);
            self::assertMatchesRegularExpression('/\A[A-Z]{' . $letters . '} [0-9]{' . $digits . '}\z/', $code);
            self::assertSame($id, $profile->decode($code));
            self::assertSame(1, $profile->decodeDetailed($code)->version);
        }
        $before = $profile->encode(42);
        $config['profiles']['tickets']['versions'][1]['key']++;
        self::assertSame($before, $profile->encode(42));
    }

    public function testOmittedWidthsPreserveThePublishedRc2Values(): void
    {
        $implicit = Registry::fromArray(self::config());
        $explicit = Registry::fromArray(self::config(['letter_count' => 3, 'digit_count' => 7]));
        self::assertSame('DAP 3146072', $implicit->profile()->encode(42));
        self::assertSame($implicit->describe(), $explicit->describe());
        self::assertSame($implicit->profile()->encodeMany([1, 42, 68719476735]), $explicit->profile()->encodeMany([1, 42, 68719476735]));
    }

    public function testNumericModeRetainsItsMaskBasedDecimalWidth(): void
    {
        $registry = Registry::fromArray(self::config([
            'letters' => false, 'letter_count' => 2, 'digit_count' => 6,
            'mask' => 0x7FFFFFFF, 'key' => 0xFFFFFFFF,
        ]));
        $maximum = 4611686018427387903;
        self::assertSame($maximum, $registry->describe()['max_id']);
        self::assertSame(str_repeat('9', 19), $registry->describe()['format']);
        self::assertSame($maximum, $registry->profile()->decode($registry->profile()->encode($maximum)));
    }

    public static function invalidWidths(): iterable
    {
        foreach (['letter_count', 'digit_count'] as $field) {
            foreach ([null, true, 2.0, '3', []] as $index => $value) {
                yield $field . '-' . $index => [[$field => $value]];
            }
        }
        yield 'oversized domain' => [['letter_count' => 2, 'digit_count' => 6]];
        yield 'unknown field' => [['letters_count' => 2]];
    }

    #[DataProvider('invalidWidths')]
    public function testInvalidWidthsCannotCreateARegistry(array $options): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessage('profiles.tickets.versions.1');
        Registry::fromArray(self::config($options));
    }

    private static function config(array $options = []): array
    {
        return ['default' => 'tickets', 'profiles' => ['tickets' => [
            'current' => 1,
            'versions' => [1 => $options + [
                'driver' => 'serial-feistel', 'key' => 0xDC1FA093,
                'mask' => 0x3FFFF, 'letters' => true,
            ]],
        ]]];
    }
}
