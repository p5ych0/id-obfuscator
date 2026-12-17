<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Tests;

use P5ych0\IdObfuscator\Configuration\FeistelParameters;
use P5ych0\IdObfuscator\Driver\FeistelSerialDriver;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Exception\OutOfRange;
use P5ych0\IdObfuscator\Permutation\ConfigurableFeistelPermutation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FeistelSerialTest extends TestCase
{
    public static function vectors(): iterable
    {
        $fixture = json_decode(file_get_contents(__DIR__ . '/Fixtures/feistel-vectors.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach ($fixture['vectors'] as $index => $vector) {
            yield (string) $index => [(int) $vector['key'], (int) $vector['mask'], $vector['letters'], (int) $vector['id'], $vector['code']];
        }
    }

    #[DataProvider('vectors')]
    public function testIndependentVectors(int $key, int $mask, bool $letters, int $id, string $code): void
    {
        $driver = new FeistelSerialDriver($key, $mask, $letters);
        self::assertSame($code, $driver->encode($id));
        self::assertSame($id, $driver->decode($code));
        self::assertSame($id, $driver->tryDecode($code));
    }

    public function testOriginalDefaultPermutationAndRequestedPrintedLayout(): void
    {
        $numeric = new FeistelSerialDriver(FeistelParameters::DEFAULT_KEY, FeistelParameters::DEFAULT_MASK, false);
        $letters = new FeistelSerialDriver(FeistelParameters::DEFAULT_KEY, FeistelParameters::DEFAULT_MASK, true);
        self::assertSame(68719476735, $letters->maximumId());
        self::assertSame('20433146072', $numeric->encode(42));
        self::assertSame('DAP 3146072', $letters->encode(42));
        self::assertSame('AAA 0000010', (new FeistelSerialDriver(2, 3, true))->encode(15));
        self::assertNotSame($letters->encode(42), (new FeistelSerialDriver(FeistelParameters::DEFAULT_KEY + 1, FeistelParameters::DEFAULT_MASK, true))->encode(42));
    }

    public static function malformedLetters(): iterable
    {
        foreach (['', 'DAP3146072', 'dap 3146072', 'DAP  3146072', 'DAP 314607', 'DAP 31460722',
            "DAP\t3146072", "DAP\n3146072", "DAP 3146072\n", "DAP\u{00A0}3146072", "D\u{0410}P 3146072", 'DAP +314607'] as $code) {
            yield [$code];
        }
    }

    #[DataProvider('malformedLetters')]
    public function testLetterDecodingIsStrict(string $code): void
    {
        self::assertNull((new FeistelSerialDriver(FeistelParameters::DEFAULT_KEY, FeistelParameters::DEFAULT_MASK, true))->tryDecode($code));
    }

    public function testFormattedValueOutsideMaskAndTheExcludedZeroIdAreRejected(): void
    {
        $letters = new FeistelSerialDriver(2, 3, true);
        self::assertNull($letters->tryDecode('AAA 0000016'));
        self::assertNull($letters->tryDecode('ZZZ 9999999'));
        $zero = (new ConfigurableFeistelPermutation(2, 3))->forward(0);
        self::assertNull($letters->tryDecode('AAA ' . str_pad((string) $zero, 7, '0', STR_PAD_LEFT)));
        self::assertNull((new FeistelSerialDriver(2, 3, false))->tryDecode(str_pad((string) $zero, 2, '0', STR_PAD_LEFT)));
    }

    public function testNumericOverflowIsRejectedBeforeCasting(): void
    {
        $driver = new FeistelSerialDriver(0xFFFFFFFF, 0x7FFFFFFF, false);
        foreach (['9999999999999999999', '4611686018427387904', '9223372036854775807', '+000000000000000001', '000000000000000001', "0000000000000000001\n"] as $code) {
            self::assertNull($driver->tryDecode($code));
        }
        $this->expectException(OutOfRange::class);
        $driver->decode('9999999999999999999');
    }

    public static function invalidIds(): iterable
    {
        foreach ([true, false] as $letters) {
            foreach ([-1, 0, 16, PHP_INT_MAX] as $id) {
                yield [$letters, $id];
            }
        }
    }

    #[DataProvider('invalidIds')]
    public function testEncoderRejectsOutOfRangeIds(bool $letters, int $id): void
    {
        $this->expectException(InvalidValue::class);
        (new FeistelSerialDriver(2, 3, $letters))->encode($id);
    }
}
