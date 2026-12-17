<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Contracts;

/** @internal A codec for one format version; URL drivers operate on bodies. */
interface VersionDriver extends IntegerCodec
{
    public function maximumId(): int;
}
