<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Contracts;

interface IntegerDecoder
{
    public function decode(string $encoded): int;
    public function tryDecode(string $encoded): ?int;
}
