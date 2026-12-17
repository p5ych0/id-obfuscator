<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Contracts;

interface Checksum
{
    public function calculate(string $value): string;
    public function verify(string $value, string $check): bool;
}
