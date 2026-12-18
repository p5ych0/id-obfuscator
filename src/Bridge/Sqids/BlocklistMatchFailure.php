<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Bridge\Sqids;

use RuntimeException;

/** @internal The exception code is the PCRE error number at match time. */
final class BlocklistMatchFailure extends RuntimeException
{
}
