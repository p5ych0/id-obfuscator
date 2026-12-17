<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Contracts;

interface SequenceCodec
{
    public function encode(int ...$values): string;
    /** @return list<int> */
    public function decode(string $encoded): array;
}
