<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Tests;

use P5ych0\IdObfuscator\Driver\AlphaSerialDriver;
use P5ych0\IdObfuscator\Exception\BatchFailure;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Exception\MalformedCode;
use P5ych0\IdObfuscator\Registry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AlphaSerialTest extends TestCase
{
    public static function frozenSerials(): iterable
    {
        $fixture = json_decode(file_get_contents(__DIR__ . '/Fixtures/alpha-serial-vectors.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach (['vectors', 'output_boundaries'] as $group) {
            foreach ($fixture[$group] as $index => $row) {
                yield $group . '-' . $index => [$row['id'], $row['serial']];
            }
        }
    }

    #[DataProvider('frozenSerials')]
    public function testIndependentFrozenVectorsInBothDirections(string $id, string $serial): void
    {
        $number = Vectors::integer($id);
        $driver = new AlphaSerialDriver();
        $profile = Registry::fromArray(self::config())->profile();
        self::assertSame($serial, $driver->encode($number));
        self::assertSame($number, $driver->decode($serial));
        self::assertSame($serial, $profile->encode($number));
        self::assertSame($number, $profile->decode($serial));
        self::assertSame($number, $profile->tryDecode($serial));
        self::assertTrue($profile->isValid($serial));
        self::assertMatchesRegularExpression('/\A[A-Z]{3} [0-9]{7}\z/', $serial);
        self::assertSame(11, strlen($serial));
    }

    public function testAllLettersAndTheEntirePrintableRangeAreUsable(): void
    {
        $driver = new AlphaSerialDriver();
        foreach (str_split('ABCDEFGHIJKLMNOPQRSTUVWXYZ') as $letter) {
            foreach ([$letter . 'AA 0000000', 'A' . $letter . 'A 9999999', 'AA' . $letter . ' 0123456'] as $serial) {
                $id = $driver->decode($serial);
                self::assertGreaterThanOrEqual(1, $id);
                self::assertLessThanOrEqual(175760000000, $id);
                self::assertSame($serial, $driver->encode($id));
            }
        }
        self::assertSame(104722522817, $driver->decode('AAA 0000000'));
        self::assertSame(109710789238, $driver->decode('ZZZ 9999999'));
        self::assertSame('NHI 0075801', $driver->encode(7));
    }

    public static function invalidIds(): iterable
    {
        foreach ([PHP_INT_MIN, -1, 0, 175760000001, PHP_INT_MAX] as $value) {
            yield (string) $value => [$value];
        }
    }

    #[DataProvider('invalidIds')]
    public function testEncodingRejectsIdsOutsideTheFiniteDomain(int $id): void
    {
        $driver = new AlphaSerialDriver();
        $this->expectException(InvalidValue::class);
        $driver->encode($id);
    }

    public static function malformedSerials(): iterable
    {
        foreach ([
            '', '42', 'AAA 000000', 'AAA 00000000', 'AA 0000000', 'AAAA 0000000',
            'aaa 0000000', 'AaA 0000000', 'AAA0000000', 'AAA  0000000',
            ' AAA 0000000', 'AAA 0000000 ', "AAA\t0000000", "AAA\n0000000",
            "AAA 0000000\n", "AAA 0000000\r\n", "AAA\u{00a0}0000000",
            "AAA\u{2009}0000000", "AAA 0000000\0", 'АAA 0000000',
            'AAA ０００００００', 'AAA -000000', 'AAA +000000', 'AAA 000000O',
            'AAA 00000.0', 'AAA 1e00000', 'AAA-0000000', '25C9-YSQ0-H',
            'ord_1_0498N2nk5qABTh',
        ] as $index => $serial) {
            yield 'malformed-' . $index => [$serial];
        }
    }

    #[DataProvider('malformedSerials')]
    public function testStrictParsingRejectsNoncanonicalInput(string $serial): void
    {
        $driver = new AlphaSerialDriver();
        $profile = Registry::fromArray(self::config())->profile();
        self::assertNull($driver->tryDecode($serial));
        self::assertNull($profile->tryDecode($serial));
        self::assertFalse($profile->isValid($serial));
        $this->expectException(MalformedCode::class);
        $driver->decode($serial);
    }

    public function testMetadataDetailedDecodeAndBatchOperations(): void
    {
        $registry = Registry::fromArray(self::config());
        $profile = $registry->profile();
        $description = $registry->describe();
        self::assertSame('serial', $description['family']);
        self::assertSame('serial-a3d7', $description['driver']);
        self::assertSame(1, $description['min_id']);
        self::assertSame(175760000000, $description['max_id']);
        self::assertSame([1], $description['versions']);
        self::assertSame(175760000000, (new AlphaSerialDriver())->maximumId());
        $decoded = $profile->decodeDetailed('AXQ 2227521');
        self::assertSame(42, $decoded->id);
        self::assertSame('tickets', $decoded->profile);
        self::assertSame(1, $decoded->version);
        self::assertTrue($decoded->isCurrent);
        self::assertSame(['AXQ 2227521', 'NHI 0075801', 'AXQ 2227521'], $profile->encodeMany([42, 7, 42]));
        self::assertSame([42, 7, 42], $profile->decodeMany(['AXQ 2227521', 'NHI 0075801', 'AXQ 2227521']));
        self::assertSame([], $profile->encodeMany([]));
        self::assertSame([], $profile->decodeMany([]));
        try {
            $profile->encodeMany([1, 175760000001, 0]);
            self::fail('Expected out-of-range batch item to fail.');
        } catch (BatchFailure $error) {
            self::assertSame(1, $error->index);
            self::assertInstanceOf(InvalidValue::class, $error->getPrevious());
        }
        try {
            $profile->decodeMany(['AXQ 2227521', 'AXQ 22275210']);
            self::fail('Expected malformed batch item to fail.');
        } catch (BatchFailure $error) {
            self::assertSame(1, $error->index);
            self::assertInstanceOf(MalformedCode::class, $error->getPrevious());
        }
    }

    public function testExplicitFormatCoexistsWithFrozenChecksummedAndUrlProfiles(): void
    {
        $config = self::config();
        $config['profiles']['checksummed'] = ['current' => 1, 'versions' => [1 => ['driver' => 'serial-f1']]];
        $config['profiles']['orders'] = [
            'prefix' => 'ord', 'tag' => 1, 'current' => 1,
            'versions' => [1 => ['driver' => 'radix-f1']],
        ];
        $registry = Registry::fromArray($config);
        self::assertSame('AXQ 2227521', $registry->profile('tickets')->encode(42));
        self::assertSame('25C9-YSQ0-H', $registry->profile('checksummed')->encode(42));
        self::assertSame('ord_1_0498N2nk5qABTh', $registry->profile('orders')->encode(42));
        self::assertNull($registry->profile('checksummed')->tryDecode('AXQ 2227521'));
        self::assertNull($registry->profile('orders')->tryDecode('AXQ 2227521'));
    }

    public static function invalidConfigurations(): iterable
    {
        $config = self::config();
        $config['profiles']['tickets'] = ['current' => 2, 'versions' => [2 => ['driver' => 'serial-a3d7']]];
        yield 'no-in-band-version-two' => [$config];
        foreach (['serial-f1', 'radix-f1'] as $driver) {
            $config = self::config();
            $config['profiles']['tickets']['versions'][2] = ['driver' => $driver];
            yield 'cannot-mix-' . $driver => [$config];
        }
        $config = self::config();
        $config['profiles']['duplicates'] = $config['profiles']['tickets'];
        yield 'single-alpha-namespace' => [$config];
        foreach (['prefix' => 'tkt', 'tag' => 1] as $key => $value) {
            $config = self::config();
            $config['profiles']['tickets'][$key] = $value;
            yield 'forbidden-profile-' . $key => [$config];
        }
        foreach (['alphabet' => 'ABC', 'digits' => 8, 'checksum' => true] as $key => $value) {
            $config = self::config();
            $config['profiles']['tickets']['versions'][1][$key] = $value;
            yield 'fixed-format-' . $key => [$config];
        }
    }

    #[DataProvider('invalidConfigurations')]
    public function testFormatConfigurationCannotBecomeAmbiguous(array $config): void
    {
        $this->expectException(InvalidConfiguration::class);
        Registry::fromArray($config);
    }

    private static function config(): array
    {
        return ['default' => 'tickets', 'profiles' => [
            'tickets' => ['current' => 1, 'versions' => [1 => ['driver' => 'serial-a3d7']]],
        ]];
    }
}
