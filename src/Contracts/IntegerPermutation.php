<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Contracts;

interface IntegerPermutation
{
    public function forward(int $value): int;
    public function inverse(int $value): int;
}
