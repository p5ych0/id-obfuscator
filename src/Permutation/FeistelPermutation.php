<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Permutation;

use P5ych0\IdObfuscator\Contracts\IntegerPermutation;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Exception\InvalidValue;

final readonly class FeistelPermutation implements IntegerPermutation
{
    private int $rightWidth;
    private int $leftMask;
    private int $rightMask;
    private int $maximum;

    private function __construct(private int $width, private string $scope)
    {
        $this->rightWidth = intdiv($width + 1, 2);
        $this->leftMask = (1 << ($width - $this->rightWidth)) - 1;
        $this->rightMask = (1 << $this->rightWidth) - 1;
        $this->maximum = $width === 63 ? PHP_INT_MAX : (1 << $width) - 1;
    }

    public static function f1(int $width, string $scope): self
    {
        if (PHP_INT_SIZE !== 8) {
            throw new InvalidConfiguration('platform: 64-bit PHP is required.');
        }
        if (!in_array($width, [36, 63], true)) {
            throw new InvalidConfiguration('width: F1 supports 36 or 63 bits.');
        }
        if (preg_match('/\A[a-z0-9.]{1,64}\z/D', $scope) !== 1) {
            throw new InvalidConfiguration('scope: expected 1..64 ASCII lowercase letters, digits or dots.');
        }

        return new self($width, $scope);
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
        if ($value < 0 || $value > $this->maximum) {
            throw new InvalidValue('Value outside the permutation domain.');
        }
        $left = $value >> $this->rightWidth;
        $right = $value & $this->rightMask;
        for ($step = 0; $step < 8; ++$step) {
            $round = $inverse ? 7 - $step : $step;
            $input = ($round % 2 === 0) ? $right : $left;
            $digest = hash('sha256', "p5id/f1|{$this->width}|{$this->scope}|{$round}|{$input}", true);
            // Network byte order, kept positive on the required 64-bit platform.
            $hash = (ord($digest[0]) << 24) | (ord($digest[1]) << 16)
                | (ord($digest[2]) << 8) | ord($digest[3]);
            if ($round % 2 === 0) {
                $left ^= $hash & $this->leftMask;
            } else {
                $right ^= $hash & $this->rightMask;
            }
        }

        return ($left << $this->rightWidth) | $right;
    }
}
