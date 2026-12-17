<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Tests;

use P5ych0\IdObfuscator\Exception\InvalidCode;
use P5ych0\IdObfuscator\Permutation\FeistelPermutation;
use P5ych0\IdObfuscator\Radix\RadixCodec;
use P5ych0\IdObfuscator\Registry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class VectorTest extends TestCase
{
    public static function radixVectors(): iterable
    {
        foreach (Vectors::all()['radix'] as $row) {
            yield $row['n'] => [$row];
        }
    }

    #[DataProvider('radixVectors')]
    public function test_radix_vectors(array $row): void
    {
        foreach (['base32', 'base58', 'base62'] as $base) {
            $codec = RadixCodec::$base();
            $number = Vectors::integer($row['n']);
            self::assertSame($row[$base], $codec->encode($number));
            self::assertSame($number, $codec->decode($row[$base]));
        }
    }

    public static function permutationVectors(): iterable
    {
        foreach (Vectors::all()['permutation'] as $index => $row) {
            yield (string) $index => [$row];
        }
    }

    #[DataProvider('permutationVectors')]
    public function test_permutation_vectors(array $row): void
    {
        $permutation = FeistelPermutation::f1($row['width'], $row['scope']);
        self::assertSame(Vectors::integer($row['out']), $permutation->forward(Vectors::integer($row['n'])));
        self::assertSame(Vectors::integer($row['n']), $permutation->inverse(Vectors::integer($row['out'])));
    }

    public static function publicVectors(): iterable
    {
        foreach (Vectors::all()['public'] as $row) {
            yield $row['profile'].'.'.$row['version'].'.'.$row['id'] => [$row];
        }
    }

    #[DataProvider('publicVectors')]
    public function test_public_vectors(array $row): void
    {
        $config = Vectors::all()['profile_config'];
        $config['profiles'][$row['profile']]['current'] = $row['version'];
        $codec = Registry::fromArray($config)->profile($row['profile']);
        self::assertSame($row['code'], $codec->encode(Vectors::integer($row['id'])));
        $decoded = $codec->decodeDetailed($row['code']);
        self::assertSame(Vectors::integer($row['id']), $decoded->id);
        self::assertSame($row['profile'], $decoded->profile);
        self::assertSame($row['version'], $decoded->version);
        self::assertTrue($decoded->isCurrent);
    }

    public static function invalidVectors(): iterable
    {
        foreach (Vectors::all()['invalid'] as $index => $row) {
            yield (string) $index => [$row];
        }
    }

    #[DataProvider('invalidVectors')]
    public function test_invalid_vectors(array $row): void
    {
        $codec = Registry::fromArray(Vectors::all()['profile_config'])->profile($row['profile']);
        self::assertNull($codec->tryDecode($row['code']));
        self::assertFalse($codec->isValid($row['code']));
        try {
            $codec->decode($row['code']);
            self::fail('Invalid fixture was accepted.');
        } catch (InvalidCode $exception) {
            self::assertSame($row['error'], (new ReflectionClass($exception))->getShortName());
        }
    }
}
