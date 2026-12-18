<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Tests;

use P5ych0\IdObfuscator\Configuration\FeistelParameters;
use P5ych0\IdObfuscator\Driver\FeistelSerialDriver;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Exception\MalformedCode;
use P5ych0\IdObfuscator\Format\AlphaNumericSerialFormat;
use P5ych0\IdObfuscator\Permutation\ConfigurableFeistelPermutation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FeistelLayoutTest extends TestCase
{
    public static function layouts(): iterable
    {
        yield 'two letters six digits' => [2, 6, 14, 676000000, 268435455];
        yield 'two letters seven digits' => [2, 7, 16, 6760000000, 4294967295];
        yield 'three letters six digits' => [3, 6, 17, 17576000000, 17179869183];
        yield 'three letters seven digits' => [3, 7, 18, 175760000000, 68719476735];
    }

    public static function independentVectors(): iterable
    {
        $fixture = json_decode(file_get_contents(__DIR__ . '/Fixtures/feistel-layout-vectors.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach ($fixture['vectors'] as $index => $row) {
            yield (string) $index => [$row];
        }
    }

    #[DataProvider('independentVectors')]
    public function testIndependentVectorsAcrossEveryLayoutAndKeyBoundary(array $row): void
    {
        $driver = new FeistelSerialDriver((int) $row['key'], (int) $row['mask'], true, $row['letter_count'], $row['digit_count']);
        self::assertSame($row['code'], $driver->encode((int) $row['id']));
        self::assertSame((int) $row['id'], $driver->decode($row['code']));
        self::assertSame((int) $row['id'], $driver->tryDecode($row['code']));
        $format = new AlphaNumericSerialFormat($row['letter_count'], $row['digit_count']);
        self::assertSame((int) $row['rank'], $format->parse($row['code']));
        self::assertSame($row['code'], $format->format((int) $row['rank']));
    }

    #[DataProvider('layouts')]
    public function testTextCapacityAndMaximumIdAreSeparateExactBounds(int $letters, int $digits, int $bits, int $capacity, int $maximum): void
    {
        $mask = (1 << $bits) - 1;
        $parameters = new FeistelParameters(0xDC1FA093, $mask, true, $letters, $digits);
        $format = new AlphaNumericSerialFormat($letters, $digits);
        $driver = new FeistelSerialDriver(0xDC1FA093, $mask, true, $letters, $digits);
        self::assertSame($capacity, $format->capacity);
        self::assertSame($maximum, $parameters->maximumId);
        self::assertSame($maximum, $driver->maximumId());
        self::assertSame($maximum, $driver->decode($driver->encode($maximum)));
        self::assertSame(str_repeat('Z', $letters) . ' ' . str_repeat('9', $digits), $format->format($capacity - 1));
        self::assertSame($capacity - 1, $format->parse($format->format($capacity - 1)));
        self::assertNull($driver->tryDecode($format->format($capacity - 1)));
        self::assertNull($driver->tryDecode($format->format($maximum + 1)));
        $this->expectException(InvalidValue::class);
        $driver->encode($maximum + 1);
    }

    #[DataProvider('layouts')]
    public function testEntirePermutationDomainMustFitBeforeAnyIdIsEncoded(int $letters, int $digits, int $bits): void
    {
        $this->expectException(InvalidConfiguration::class);
        new FeistelSerialDriver(0xDC1FA093, (1 << ($bits + 1)) - 1, true, $letters, $digits);
    }

    #[DataProvider('layouts')]
    public function testFormattingPreservesZerosAndEveryLetterDigitTransition(int $letters, int $digits, int $bits): void
    {
        $format = new AlphaNumericSerialFormat($letters, $digits);
        $base = 10 ** $digits;
        $maximum = (1 << ($bits * 2)) - 1;
        self::assertSame(str_repeat('A', $letters) . ' ' . str_repeat('0', $digits), $format->format(0));
        $ranks = [0, 1, $base - 1, $base, $base + 1, 26 * $base - 1, 26 * $base, $maximum];
        if ($letters === 3) {
            $ranks = [...$ranks, 676 * $base - 1, 676 * $base, 676 * $base + 1];
        }
        foreach ($ranks as $rank) {
            $text = $format->format($rank);
            self::assertSame($rank, $format->parse($text));
            self::assertSame($letters + 1 + $digits, strlen($text));
        }
        $permutation = new ConfigurableFeistelPermutation(0xDC1FA093, (1 << $bits) - 1);
        $driver = new FeistelSerialDriver(0xDC1FA093, (1 << $bits) - 1, true, $letters, $digits);
        self::assertNull($driver->tryDecode($format->format($permutation->forward(0))));
    }

    #[DataProvider('layouts')]
    public function testEveryLetterPrefixRoundTripsAtBothDecimalEdges(int $letters, int $digits): void
    {
        $format = new AlphaNumericSerialFormat($letters, $digits);
        $base = 10 ** $digits;
        for ($prefix = 0; $prefix < 26 ** $letters; ++$prefix) {
            foreach ([0, $base - 1] as $suffix) {
                $rank = $prefix * $base + $suffix;
                self::assertSame($rank, $format->parse($format->format($rank)));
            }
        }
    }

    public static function malformedCodes(): iterable
    {
        foreach (self::layouts() as $name => [$letters, $digits, $bits]) {
            $prefix = str_repeat('A', $letters);
            $suffix = str_repeat('0', $digits - 1) . '1';
            $valid = $prefix . ' ' . $suffix;
            $invalid = [
                '', strtolower($valid), $prefix . $suffix, $prefix . '  ' . $suffix,
                'A' . $valid, substr($valid, 1), $valid . '0', substr($valid, 0, -1),
                ' ' . $valid, $valid . ' ', $valid . "\n", $prefix . "\t" . $suffix,
                $prefix . "\u{00A0}" . $suffix, "\u{0410}" . substr($valid, 1),
                $prefix . ' +' . substr($suffix, 1), $prefix . ' ' . str_repeat('0', $digits - 1) . "\u{0661}",
            ];
            foreach ($invalid as $index => $code) {
                yield $name . '-' . $index => [$letters, $digits, $bits, $code];
            }
        }
    }

    #[DataProvider('malformedCodes')]
    public function testEveryLayoutHasStrictCanonicalParsing(int $letters, int $digits, int $bits, string $code): void
    {
        self::assertNull((new FeistelSerialDriver(0xDC1FA093, (1 << $bits) - 1, true, $letters, $digits))->tryDecode($code));
        $this->expectException(MalformedCode::class);
        (new AlphaNumericSerialFormat($letters, $digits))->parse($code);
    }

    public static function unsupportedWidths(): iterable
    {
        foreach ([[1, 6], [4, 7], [0, 7], [-1, 7], [2, 5], [3, 8], [3, 0], [3, -1]] as [$letters, $digits]) {
            foreach ([true, false] as $mode) {
                yield [$letters, $digits, $mode];
            }
        }
    }

    #[DataProvider('unsupportedWidths')]
    public function testUnsupportedWidthsAreRejectedEvenInNumericMode(int $letters, int $digits, bool $mode): void
    {
        $this->expectException(InvalidConfiguration::class);
        new FeistelSerialDriver(0xDC1FA093, 3, $mode, $letters, $digits);
    }

    #[DataProvider('layouts')]
    public function testNumericModeRetainsItsBinaryDomainAndExistingOutput(int $letters, int $digits): void
    {
        $driver = new FeistelSerialDriver(0xDC1FA093, 0x3FFFF, false, $letters, $digits);
        self::assertSame('20433146072', $driver->encode(42));
        self::assertSame(42, $driver->decode('20433146072'));
        $large = new FeistelSerialDriver(0xFFFFFFFF, 0x7FFFFFFF, false, $letters, $digits);
        self::assertSame(4611686018427387903, $large->maximumId());
        self::assertSame($large->maximumId(), $large->decode($large->encode($large->maximumId())));
    }

    public static function outsideFormatterRange(): iterable
    {
        foreach (self::layouts() as [$letters, $digits, , $capacity]) {
            yield [$letters, $digits, -1];
            yield [$letters, $digits, $capacity];
        }
    }

    #[DataProvider('outsideFormatterRange')]
    public function testFormatterNeverWrapsTruncatesOrLengthens(int $letters, int $digits, int $rank): void
    {
        $this->expectException(InvalidValue::class);
        (new AlphaNumericSerialFormat($letters, $digits))->format($rank);
    }
}
