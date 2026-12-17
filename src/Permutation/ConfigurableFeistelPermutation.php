<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Permutation;

use P5ych0\IdObfuscator\Configuration\FeistelParameters;
use P5ych0\IdObfuscator\Contracts\IntegerPermutation;
use P5ych0\IdObfuscator\Exception\InvalidValue;

/** @internal Integer-only permutation with the original configurable round-key schedule. */
final readonly class ConfigurableFeistelPermutation implements IntegerPermutation
{
    private FeistelParameters $parameters;
    /** @var list<int> */
    private array $roundKeys;

    public function __construct(int $key, int $mask)
    {
        $this->parameters = new FeistelParameters($key, $mask, false);
        $keys = [];
        for ($remaining = $key; $remaining > 0; $remaining >>= $this->parameters->bits) {
            $part = $remaining & $mask;
            $keys[] = $part;
            $keys[] = ~$part;
            $next = $remaining >> $this->parameters->bits;
            if ($next > 0) {
                $keys[] = $next;
                $keys[] = ~$next;
            }
        }
        $rounds = max(2, min(8, intdiv(count($keys), 4) * 4));
        $this->roundKeys = array_slice($keys, 0, $rounds);
    }

    public function forward(int $value): int
    {
        return $this->permute($value, false);
    }

    public function inverse(int $value): int
    {
        return $this->permute($value, true);
    }

    private function permute(int $value, bool $inverse): int
    {
        if ($value < 0 || $value > $this->parameters->maximumId) {
            throw new InvalidValue('Value outside the configured Feistel domain.');
        }
        $mask = $this->parameters->mask;
        $bits = $this->parameters->bits;
        $left = $value >> $bits;
        $right = $value & $mask;
        $rounds = count($this->roundKeys);
        for ($step = 0; $step < $rounds; ++$step) {
            if ($step > 0) {
                [$left, $right] = [$right, $left];
            }
            $round = $inverse ? $rounds - 1 - $step : $step;
            $mixed = $left ^ $this->roundKeys[$round];
            // The parameter bounds keep abs($mixed) <= 2^31, so its square fits an int.
            $square = $mixed * $mixed;
            $function = ($square >> $bits) ^ ($square & $mask);
            $right = ($right ^ $function) & $mask;
        }

        return ($left << $bits) | $right;
    }
}
