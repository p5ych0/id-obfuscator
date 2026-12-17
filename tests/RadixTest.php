<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Tests;

use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Exception\NonCanonicalCode;
use P5ych0\IdObfuscator\Exception\OutOfRange;
use P5ych0\IdObfuscator\Radix\Alphabet;
use P5ych0\IdObfuscator\Radix\RadixCodec;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RadixTest extends TestCase
{
    public function test_radix_power_boundaries_and_neighbours(): void
    {
        foreach ([32 => RadixCodec::base32(), 58 => RadixCodec::base58(), 62 => RadixCodec::base62()] as $base => $codec) {
            $power = 1;
            while (true) {
                foreach ([$power - 1, $power, $power + 1] as $value) {
                    self::assertSame($value, $codec->decode($codec->encode($value)));
                }
                if ($power > intdiv(PHP_INT_MAX, $base)) {
                    break;
                }
                $power *= $base;
            }
            self::assertSame(PHP_INT_MAX, $codec->decode($codec->encode(PHP_INT_MAX)));
            self::assertNull($codec->tryDecode(' '));
        }
    }

    public static function invalidAlphabets(): iterable
    {
        foreach (['', 'a', 'aa', 'a b', 'aб', "ab\n", str_repeat('a', 65)] as $alphabet) {
            yield [$alphabet];
        }
    }

    #[DataProvider('invalidAlphabets')]
    public function test_invalid_alphabets(string $alphabet): void
    {
        $this->expectException(InvalidConfiguration::class);
        Alphabet::fromString($alphabet);
    }

    public function test_custom_alphabet_and_fixed_width(): void
    {
        $codec = new RadixCodec(Alphabet::fromString('_-'));
        self::assertSame('-_-', $codec->encode(5));
        self::assertSame(5, $codec->decode('-_-'));
        self::assertSame('__-_-', $codec->encodeFixed(5, 5));
        self::assertSame(5, $codec->decodeFixed('__-_-', 5));
        $this->expectException(InvalidValue::class);
        $codec->encodeFixed(5, 2);
    }

    public function test_leading_zero_precedes_overflow(): void
    {
        $this->expectException(NonCanonicalCode::class);
        RadixCodec::base62()->decode('0'.str_repeat('z', 100));
    }

    public function test_integer_overflow(): void
    {
        $this->expectException(OutOfRange::class);
        RadixCodec::base62()->decode('AzL8n0Y58m8');
    }

    public function test_negative_input(): void
    {
        $this->expectException(InvalidValue::class);
        RadixCodec::base32()->encode(-1);
    }
}
