<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Contracts;

/** @internal A successful decode guarantees exact re-encoding of the entire driver body. */
interface CanonicalBodyDriver extends VersionDriver
{
}
