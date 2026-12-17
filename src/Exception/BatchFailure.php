<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Exception;

use RuntimeException;
use Throwable;

final class BatchFailure extends RuntimeException
{
    public function __construct(public readonly int $index, Throwable $previous)
    {
        parent::__construct("Batch failed at index {$index}.", 0, $previous);
    }
}
