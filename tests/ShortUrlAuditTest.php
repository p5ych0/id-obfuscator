<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Tests;

use P5ych0\IdObfuscator\Configuration\ShortUrlOptions;
use P5ych0\IdObfuscator\Driver\ShortUrlDriver;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Exception\NonCanonicalCode;
use P5ych0\IdObfuscator\Exception\OutOfRange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ShortUrlAuditTest extends TestCase
{
    private const CHARACTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789_-';

    private static function fixture(): array
    {
        return json_decode(file_get_contents(__DIR__ . '/Fixtures/short-url-audit-vectors.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    public static function affineBoundaries(): iterable
    {
        foreach (self::fixture()['configurations'] as $configuration) {
            foreach ($configuration['vectors'] as $vector) {
                yield $configuration['name'] . '-' . $vector['id'] => [$configuration, $vector];
            }
        }
    }

    #[DataProvider('affineBoundaries')]
    public function testIndependentBigIntegerVectorsAtConfigurationExtremes(array $configuration, array $vector): void
    {
        $driver = new ShortUrlDriver($configuration['alphabet'], (int) $configuration['multiplier'], (int) $configuration['offset']);
        self::assertSame((int) $configuration['maximum_id'], $driver->maximumId());
        self::assertSame($vector['code'], $driver->encode((int) $vector['id']));
        self::assertSame((int) $vector['id'], $driver->decode($vector['code']));
    }

    public static function overflowCodes(): iterable
    {
        foreach (self::fixture()['overflows'] as $row) {
            yield 'base-' . strlen($row['alphabet']) => [$row['alphabet'], $row['code']];
        }
    }

    #[DataProvider('overflowCodes')]
    public function testFirstUnrepresentableIntegerIsRejectedForEveryAlphabetSize(string $alphabet, string $code): void
    {
        $driver = new ShortUrlDriver($alphabet, 1, 0);
        self::assertNull($driver->tryDecode($code));
        // Binary needs 64 symbols, so its grammar bound rejects it before arithmetic.
        if (strlen($alphabet) !== 2) {
            $this->expectException(OutOfRange::class);
            $driver->decode($code);
        }
    }

    public function testExhaustivePositiveDomainsAcrossAllAlphabetSizes(): void
    {
        foreach (range(2, 64) as $base) {
            $alphabet = substr(self::CHARACTERS, 0, $base);
            foreach ([1, 2, 3, 7, 31, 127] as $maximum) {
                $multiplier = intdiv(PHP_INT_MAX, $maximum);
                $offset = PHP_INT_MAX - $multiplier * $maximum;
                $driver = new ShortUrlDriver($alphabet, $multiplier, $offset);
                self::assertSame($maximum, $driver->maximumId());
                $seen = [];
                for ($id = 1; $id <= $maximum; ++$id) {
                    $code = $driver->encode($id);
                    self::assertArrayNotHasKey($code, $seen, "base=$base maximum=$maximum id=$id");
                    self::assertSame($id, $driver->decode($code));
                    $seen[$code] = true;
                }
                self::assertCount($maximum, $seen);
            }
        }
    }

    public function testExhaustiveSmallCodeSpacesMatchTheIndependentPositionalOracle(): void
    {
        foreach (['01', 'ab_', 'aA0-'] as $alphabet) {
            foreach ([[1, 0], [2, 3], [47, 2341]] as [$multiplier, $offset]) {
                $driver = new ShortUrlDriver($alphabet, $multiplier, $offset);
                $base = strlen($alphabet);
                for ($length = 1; $length <= 6; ++$length) {
                    for ($ordinal = 0; $ordinal < $base ** $length; ++$ordinal) {
                        $remaining = $ordinal;
                        $code = '';
                        for ($index = 0; $index < $length; ++$index) {
                            $code .= $alphabet[$remaining % $base];
                            $remaining = intdiv($remaining, $base);
                        }
                        $expected = self::smallCodeId($code, $alphabet, $multiplier, $offset);
                        self::assertSame($expected, $driver->tryDecode($code), "code=$code multiplier=$multiplier offset=$offset");
                        if ($expected !== null) {
                            self::assertSame($code, $driver->encode($expected));
                        }
                    }
                }
            }
        }
    }

    private static function smallCodeId(string $code, string $alphabet, int $multiplier, int $offset): ?int
    {
        $base = strlen($alphabet);
        $number = 0;
        $previous = 0;
        for ($index = 0; $index < strlen($code); ++$index) {
            $position = strpos($alphabet, $code[$index]);
            $digit = ($position - $previous + $base) % $base;
            if ($index === strlen($code) - 1 && $index > 0 && $digit === 0) {
                return null;
            }
            $number += $digit * $base ** $index;
            $previous = $position;
        }
        $difference = $number - $offset;

        return $difference > 0 && $difference % $multiplier === 0 ? intdiv($difference, $multiplier) : null;
    }

    public function testTrailingZeroDigitsCannotAliasAnyCanonicalCode(): void
    {
        foreach (range(2, 64) as $base) {
            $driver = new ShortUrlDriver(substr(self::CHARACTERS, 0, $base), 1, 0);
            foreach ([1, $base, $base * $base + 1] as $id) {
                $code = $driver->encode($id);
                foreach ([1, 2, 3] as $zeros) {
                    self::assertNull($driver->tryDecode($code . str_repeat(substr($code, -1), $zeros)));
                }
            }
        }
        $this->expectException(NonCanonicalCode::class);
        (new ShortUrlDriver())->decode('E099');
    }

    public function testValidTyposAndOtherConfigurationsCanIdentifyAnotherRecord(): void
    {
        $original = new ShortUrlDriver();
        self::assertSame(42, $original->decode('E09'));
        self::assertSame(59, $original->decode('t09'));
        self::assertSame('t09', $original->encode(59));
        self::assertSame(773, $original->decode('EH9'));
        self::assertSame('EH9', $original->encode(773));
        self::assertSame(41, (new ShortUrlDriver(ShortUrlOptions::DEFAULT_ALPHABET, 47, 2388))->decode('E09'));
        self::assertSame(4315, (new ShortUrlDriver(ShortUrlOptions::DEFAULT_ALPHABET, 1, 0))->decode('E09'));
    }

    public function testNumericLookingCanonicalCodesAreNotRawIdFallback(): void
    {
        $driver = new ShortUrlDriver('0123456789', 1, 0);
        self::assertSame('26', $driver->encode(42));
        self::assertSame(84, $driver->decode('42'));
        self::assertSame('42', $driver->encode(84));
    }

    public function testCaseAndAlphabetOrderAreSignificantWithoutProvidingTypoDetection(): void
    {
        $driver = new ShortUrlDriver();
        self::assertSame(905, $driver->decode('DbF'));
        self::assertSame(1496, $driver->decode('dbf'));
        self::assertSame('DbF', $driver->encode(905));
        self::assertSame('dbf', $driver->encode(1496));
        $reordered = new ShortUrlDriver(strtr(ShortUrlOptions::DEFAULT_ALPHABET, ['E' => 't', 't' => 'E']), 47, 2341);
        self::assertSame(59, $reordered->decode('E09'));
        self::assertSame('E09', $reordered->encode(59));
    }

    public function testSingleValueConfigurationRejectsOverflowBeforeArithmetic(): void
    {
        $driver = new ShortUrlDriver('01', PHP_INT_MAX, 0);
        self::assertSame(1, $driver->decode($driver->encode(1)));
        $this->expectException(InvalidValue::class);
        $driver->encode(2);
    }
}
