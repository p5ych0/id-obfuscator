<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Contracts;

interface IntegerEncoder
{
    public function encode(int $value): string;
}
