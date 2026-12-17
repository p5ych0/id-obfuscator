<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Tests;

use P5ych0\IdObfuscator\Configuration\ShortUrlOptions;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Registry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfiguredProfilesTest extends TestCase
{
    public function testCompactProfilesUseExplicitContextAndPreserveBatchContracts(): void
    {
        $config = self::config();
        $config['profiles']['projects'] = $config['profiles']['orders'];
        $registry = Registry::fromArray($config);
        $orders = $registry->profile();
        self::assertSame('E09', $orders->encode(42));
        self::assertSame(42, $orders->decode('E09'));
        self::assertSame([42, 1, 42], $orders->decodeMany($orders->encodeMany([42, 1, 42])));
        self::assertSame('url', $registry->describe()['family']);
        self::assertSame(196241958230952626, $registry->describe()['max_id']);
        self::assertFalse($registry->describe()['embedded_version']);
        self::assertFalse($registry->describe()['embedded_profile']);
        self::assertArrayNotHasKey('prefix', $registry->describe());
        self::assertArrayNotHasKey('tag', $registry->describe());
        self::assertSame('orders', $orders->decodeDetailed('E09')->profile);
        self::assertSame('projects', $registry->profile('projects')->decodeDetailed('E09')->profile);
        self::assertSame(1, $orders->decodeDetailed('E09')->version);
        self::assertTrue($orders->decodeDetailed('E09')->isCurrent);
        self::assertNull($orders->tryDecode('ord_1_E09'));
        self::assertNull($orders->tryDecode('42'));
    }

    public function testFeistelSettingsReachTheSelectedSerialProfile(): void
    {
        $config = self::config();
        $registry = Registry::fromArray($config);
        $tickets = $registry->profile('tickets');
        self::assertSame('DAP 3146072', $tickets->encode(42));
        self::assertSame(42, $tickets->decode('DAP 3146072'));
        self::assertSame(68719476735, $registry->describe('tickets')['max_id']);
        self::assertSame('serial', $registry->describe('tickets')['family']);
        self::assertSame('AAA 9999999', $registry->describe('tickets')['format']);
        self::assertArrayNotHasKey('key', $registry->describe('tickets'));
        $config['profiles']['tickets']['versions'][1]['letters'] = false;
        $numeric = Registry::fromArray($config);
        self::assertSame('20433146072', $numeric->profile('tickets')->encode(42));
        self::assertSame('99999999999', $numeric->describe('tickets')['format']);
        self::assertSame('DAP 3146072', $tickets->encode(42));
    }

    public static function invalidDefinitions(): iterable
    {
        $cases = [
            ['orders', 'prefix', 'ord'], ['orders', 'tag', 1],
            ['tickets', 'prefix', 'tic'], ['tickets', 'tag', 2],
        ];
        foreach ($cases as [$profile, $field, $value]) {
            $config = self::config();
            $config['profiles'][$profile][$field] = $value;
            yield $profile . '-' . $field => [$config];
        }
        foreach (['orders', 'tickets'] as $profile) {
            $config = self::config();
            $config['profiles'][$profile]['versions'][2] = $config['profiles'][$profile]['versions'][1];
            yield $profile . '-ambiguous-version' => [$config];
        }
        foreach ([['alphabet', 'aa'], ['multiplier', 0], ['multiplier', '47'], ['offset', -1], ['offset', PHP_INT_MAX], ['unknown', true]] as [$field, $value]) {
            $config = self::config();
            $config['profiles']['orders']['versions'][1][$field] = $value;
            yield 'short-' . $field . '-' . (string) $value => [$config];
        }
        foreach ([['key', '0xDC1FA093'], ['mask', 6], ['mask', 0x7ffff], ['letters', 'true']] as [$field, $value]) {
            $config = self::config();
            $config['profiles']['tickets']['versions'][1][$field] = $value;
            yield 'feistel-' . $field . '-' . (string) $value => [$config];
        }
        $config = self::config();
        $config['profiles']['orders']['versions'][2] = ['driver' => 'radix-f1'];
        yield 'mixed-compact-and-versioned' => [$config];
        $config = self::config();
        $config['profiles']['other_tickets'] = $config['profiles']['tickets'];
        yield 'duplicate-feistel-serial-context' => [$config];
    }

    #[DataProvider('invalidDefinitions')]
    public function testInvalidConfigurationIsRejected(array $config): void
    {
        $this->expectException(InvalidConfiguration::class);
        Registry::fromArray($config);
    }

    private static function config(): array
    {
        return ['default' => 'orders', 'profiles' => [
            'orders' => ['current' => 1, 'versions' => [1 => [
                'driver' => 'short-url', 'alphabet' => ShortUrlOptions::DEFAULT_ALPHABET, 'multiplier' => 47, 'offset' => 2341,
            ]]],
            'tickets' => ['current' => 1, 'versions' => [1 => [
                'driver' => 'serial-feistel', 'key' => 0xDC1FA093, 'mask' => 0x3FFFF, 'letters' => true,
            ]]],
        ]];
    }
}
