<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Contracts;

interface ReferenceCodec
{
    public function encode(Reference $reference): string;

    public function decode(string $encoded): Reference;
}
