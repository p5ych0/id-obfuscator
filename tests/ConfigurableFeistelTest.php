<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Tests;

use P5ych0\IdObfuscator\Configuration\FeistelParameters;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Permutation\ConfigurableFeistelPermutation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfigurableFeistelTest extends TestCase
{
    public function testAllSmallDomainValuesFormAPermutationIncludingZero(): void
    {
        foreach ([2, 3, 7, 0xFFFFFFFF] as $key) {
            $permutation = new ConfigurableFeistelPermutation($key, 3);
            $outputs = [];
            for ($value = 0; $value <= 15; ++$value) {
                $encoded = $permutation->forward($value);
                self::assertSame($value, $permutation->inverse($encoded));
                self::assertSame($value, $permutation->forward($permutation->inverse($value)));
                $outputs[] = $encoded;
            }
            sort($outputs);
            self::assertSame(range(0, 15), $outputs);
        }
    }

    public function testExactBoundariesAndSeededRoundTripsWithoutFloatingPoint(): void
    {
        foreach ([[0xDC1FA093, 0x3FFFF], [0xFFFFFFFF, 0x7FFFFFFF], [0x40000000, 0x7FFFFFFF]] as [$key, $mask]) {
            $parameters = new FeistelParameters($key, $mask, false);
            $permutation = new ConfigurableFeistelPermutation($key, $mask);
            $boundaries = [0, 1, $mask, $mask + 1, $parameters->maximumId - 1, $parameters->maximumId];
            if ($mask === 0x7FFFFFFF) {
                $boundaries = [...$boundaries, (1 << 53) - 1, 1 << 53, (1 << 53) + 1];
            }
            foreach ($boundaries as $value) {
                self::assertSame($value, $permutation->inverse($permutation->forward($value)));
                self::assertSame($value, $permutation->forward($permutation->inverse($value)));
            }
            for ($index = 0; $index < 10000; ++$index) {
                $parts = unpack('Nhigh/Nlow', substr(hash('sha256', 'configured-feistel-1|' . $index, true), 0, 8));
                $value = ((($parts['high'] & 0x3FFFFFFF) << 32) | $parts['low']) & $parameters->maximumId;
                $message = "seed=configured-feistel-1 index=$index mask=$mask id=$value";
                self::assertSame($value, $permutation->inverse($permutation->forward($value)), $message);
                self::assertSame($value, $permutation->forward($permutation->inverse($value)), $message);
            }
        }
    }

    public static function invalidParameters(): iterable
    {
        foreach ([0, 1, 2, 4, 8, 0x3FFFE, 0x80000000, PHP_INT_MAX] as $mask) {
            yield 'mask-' . $mask => [0xDC1FA093, $mask, false];
        }
        foreach ([-1, 0, 1, 0x1FFFF, 0x100000000, PHP_INT_MAX] as $key) {
            yield 'key-' . $key => [$key, 0x3FFFF, false];
        }
        yield 'letters capacity' => [0xDC1FA093, 0x7FFFF, true];
        yield 'maximum mask minimum key' => [0x3FFFFFFF, 0x7FFFFFFF, false];
    }

    #[DataProvider('invalidParameters')]
    public function testUnsafeOrUnrepresentableParametersAreRejected(int $key, int $mask, bool $letters): void
    {
        $this->expectException(InvalidConfiguration::class);
        new FeistelParameters($key, $mask, $letters);
    }

    public function testMaximumAndMinimumAllowedParametersAreExact(): void
    {
        $small = new FeistelParameters(2, 3, true);
        self::assertSame(2, $small->bits);
        self::assertSame(15, $small->maximumId);
        self::assertSame(2, $small->decimalWidth);
        $large = new FeistelParameters(0xFFFFFFFF, 0x7FFFFFFF, false);
        self::assertSame(31, $large->bits);
        self::assertSame(4611686018427387903, $large->maximumId);
        self::assertSame(19, $large->decimalWidth);
    }

    public static function invalidValues(): iterable
    {
        foreach (['forward', 'inverse'] as $method) {
            foreach ([-1, 16, PHP_INT_MAX] as $value) {
                yield $method . '-' . $value => [$method, $value];
            }
        }
    }

    #[DataProvider('invalidValues')]
    public function testPermutationRejectsValuesOutsideItsDomain(string $method, int $value): void
    {
        $this->expectException(InvalidValue::class);
        (new ConfigurableFeistelPermutation(2, 3))->$method($value);
    }
}
