<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Tests;

use RuntimeException;

final class Vectors
{
    public static function all(): array
    {
        return json_decode(file_get_contents(__DIR__.'/Fixtures/vectors.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    public static function integer(string $value): int
    {
        $maximum = (string) PHP_INT_MAX;
        if (preg_match('/\A(?:0|[1-9][0-9]*)\z/', $value) !== 1
            || strlen($value) > strlen($maximum)
            || (strlen($value) === strlen($maximum) && strcmp($value, $maximum) > 0)) {
            throw new RuntimeException('Fixture integer out of range: '.$value);
        }

        return (int) $value;
    }
}
