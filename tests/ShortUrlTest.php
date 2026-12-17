<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Tests;

use P5ych0\IdObfuscator\Configuration\ShortUrlOptions;
use P5ych0\IdObfuscator\Driver\ShortUrlDriver;
use P5ych0\IdObfuscator\Exception\InvalidCode;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Exception\MalformedCode;
use P5ych0\IdObfuscator\Exception\NonCanonicalCode;
use P5ych0\IdObfuscator\Exception\OutOfRange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ShortUrlTest extends TestCase
{
    public static function vectors(): iterable
    {
        $fixture = json_decode(file_get_contents(__DIR__.'/Fixtures/short-url-vectors.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach ($fixture['configurations'] as $config) {
            foreach ($config['vectors'] as $vector) {
                yield $config['name'].'-'.$vector['id'] => [
                    $config['alphabet'], (int) $config['multiplier'], (int) $config['offset'],
                    (int) $config['maximum_id'], (int) $vector['id'], $vector['code'],
                ];
            }
        }
    }

    #[DataProvider('vectors')]
    public function testIndependentFrozenVectors(
        string $alphabet,
        int $multiplier,
        int $offset,
        int $maximum,
        int $id,
        string $code,
    ): void {
        $driver = new ShortUrlDriver($alphabet, $multiplier, $offset);
        self::assertSame($maximum, $driver->maximumId());
        self::assertSame($code, $driver->encode($id));
        self::assertSame($id, $driver->decode($code));
        self::assertSame($id, $driver->tryDecode($code));
    }

    public function testDefaultShortCodesAndMaximumAreExactIntegers(): void
    {
        $driver = new ShortUrlDriver();
        self::assertSame('vrc', $driver->encode(1));
        self::assertSame('E09', $driver->encode(42));
        self::assertSame(196241958230952626, $driver->maximumId());
        self::assertSame('ic695ouf4q', $driver->encode(191642537334986));
        self::assertSame(191642537334986, $driver->decode('ic695ouf4q'));
        self::assertSame('txivotHmAc65', $driver->encode($driver->maximumId()));
    }

    public function testEverySupportedAlphabetSizeAndIntegerBoundaries(): void
    {
        $characters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789_-';
        foreach (range(2, 64) as $base) {
            $driver = new ShortUrlDriver(substr($characters, 0, $base), 1, 0);
            foreach ([1, $base - 1, $base, $base + 1, 9007199254740991, 9007199254740992, 9007199254740993, PHP_INT_MAX] as $id) {
                $code = $driver->encode($id);
                self::assertSame($id, $driver->decode($code), "base=$base id=$id");
                self::assertLessThanOrEqual(63, strlen($code));
            }
        }
        self::assertSame('1', (new ShortUrlDriver('01', 1, 0))->encode(1));
        self::assertSame(1, (new ShortUrlDriver('01', 1, 0))->decode('1'));
    }

    public function testSeededFullRangeRoundTrips(): void
    {
        foreach ([new ShortUrlDriver(), new ShortUrlDriver('01', 1, 0), new ShortUrlDriver('ab_9-Z', 61, 2007)] as $driver) {
            for ($index = 0; $index < 2000; ++$index) {
                $parts = unpack('Nhigh/Nlow', substr(hash('sha256', 'short-url-acceptance-1|'.$index, true), 0, 8));
                $number = (($parts['high'] & 0x7fffffff) << 32) | $parts['low'];
                $id = $number % $driver->maximumId() + 1;
                $code = $driver->encode($id);
                self::assertSame($id, $driver->decode($code), "seed=short-url-acceptance-1 index=$index id=$id");
            }
        }
    }

    public static function invalidIds(): iterable
    {
        foreach ([0, -1, PHP_INT_MIN, 196241958230952627, PHP_INT_MAX] as $id) {
            yield [$id];
        }
    }

    #[DataProvider('invalidIds')]
    public function testOutOfRangeIdsAreRejectedBeforeArithmetic(int $id): void
    {
        $this->expectException(InvalidValue::class);
        (new ShortUrlDriver())->encode($id);
    }

    public static function invalidConfigurations(): iterable
    {
        foreach (['', 'a', 'aab', 'abc ', 'abc/', 'abc.', 'éABC', str_repeat('x', 65)] as $alphabet) {
            yield 'alphabet-'.$alphabet => [$alphabet, 47, 2341];
        }
        yield 'zero multiplier' => ['abc', 0, 2341];
        yield 'negative multiplier' => ['abc', -1, 2341];
        yield 'negative offset' => ['abc', 47, -1];
        yield 'offset leaves no ID' => ['abc', 1, PHP_INT_MAX];
        yield 'combined overflow' => ['abc', PHP_INT_MAX, 1];
    }

    #[DataProvider('invalidConfigurations')]
    public function testOptionsRejectUnusableConfigurationWithoutAFieldCodec(string $alphabet, int $multiplier, int $offset): void
    {
        $this->expectException(InvalidConfiguration::class);
        ShortUrlOptions::fromValues($alphabet, $multiplier, $offset);
    }

    public static function invalidCodes(): iterable
    {
        foreach (['', ' ', "vrc\n", "vrc\t", "vrc\0", 'vrc/', 'é', str_repeat('v', 64)] as $code) {
            yield [$code, MalformedCode::class];
        }
        yield ['vrcc', NonCanonicalCode::class];
        yield ['CC', NonCanonicalCode::class];
        yield ['C', OutOfRange::class];
        yield ['B', OutOfRange::class];
        yield ['F49', OutOfRange::class];
        yield ['g96', MalformedCode::class];
        yield ['ih1dgCzjyerB', OutOfRange::class];
        yield ['i5tebncrf269', OutOfRange::class];
    }

    /** @param class-string<InvalidCode> $exception */
    #[DataProvider('invalidCodes')]
    public function testInvalidCodesRemainTypedAndTryDecodeReturnsNull(string $code, string $exception): void
    {
        $driver = new ShortUrlDriver();
        self::assertNull($driver->tryDecode($code));
        $this->expectException($exception);
        $driver->decode($code);
    }
}
