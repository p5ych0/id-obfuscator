<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Bridge\Sqids;

use P5ych0\IdObfuscator\Exception\MalformedCode;
use P5ych0\IdObfuscator\Exception\OutOfRange;
use Sqids\Sqids;

/** @internal Prevent either math backend from truncating oversized decoded integers. */
final class CheckedSqids extends Sqids
{
    protected function toNumber(string $id, string $alphabet): int
    {
        $value = 0;
        $base = strlen($alphabet);
        $length = strlen($id);
        for ($i = 0; $i < $length; ++$i) {
            $digit = strpos($alphabet, $id[$i]);
            if ($digit === false) {
                throw new MalformedCode('Character outside the Sqids alphabet.');
            }
            if ($value > intdiv(PHP_INT_MAX - $digit, $base)) {
                throw new OutOfRange('Sqids value exceeds the integer range.');
            }
            $value = $value * $base + $digit;
        }

        return $value;
    }
}
