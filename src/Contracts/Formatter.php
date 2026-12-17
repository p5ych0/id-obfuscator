<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Contracts;

interface Formatter
{
    public function format(string $value): string;
    public function parse(string $formatted): string;
}
