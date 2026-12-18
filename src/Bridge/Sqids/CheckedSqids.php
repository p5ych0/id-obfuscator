<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Bridge\Sqids;

use P5ych0\IdObfuscator\Exception\EncodingFailure;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Exception\MalformedCode;
use P5ych0\IdObfuscator\Exception\OutOfRange;
use Sqids\Sqids;

/** @internal Enforce integer bounds and reject failures in blocklist matching. */
final class CheckedSqids extends Sqids
{
    protected function buildBlocklistRegex(): ?string
    {
        $pattern = parent::buildBlocklistRegex();
        if ($pattern !== null && @preg_match($pattern, '') === false) {
            throw new InvalidConfiguration('sqids.blocklist: the generated pattern exceeds PCRE limits.');
        }

        return $pattern;
    }

    protected function isBlockedId(string $id): bool
    {
        if ($this->blocklistRegex === null) {
            return false;
        }
        $match = @preg_match($this->blocklistRegex, $id);
        if ($match === false) {
            $cause = new BlocklistMatchFailure('PCRE matching failed.', preg_last_error());
            throw new EncodingFailure('Sqids blocklist matching failed.', 0, $cause);
        }

        return $match === 1;
    }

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
