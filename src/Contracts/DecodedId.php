<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Contracts;

final readonly class DecodedId
{
    public function __construct(
        public int $id,
        public string $profile,
        public int $version,
        public bool $isCurrent,
    ) {
    }
}
