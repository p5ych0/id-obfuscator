<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Contracts;

final readonly class Reference
{
    public function __construct(
        public int $id,
        public int $tag,
        public ?int $value = null,
        public int $flags = 0,
    ) {
    }
}
