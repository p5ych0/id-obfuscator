<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Radix;

use P5ych0\IdObfuscator\Exception\InvalidConfiguration;

final readonly class Alphabet
{
    public const BASE32 = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    public const BASE58 = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
    public const BASE62 = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

    /** @var array<string, int> */
    private array $digits;
    public int $base;

    private function __construct(public string $characters)
    {
        $this->base = strlen($characters);
        $this->digits = array_flip(str_split($characters));
    }

    public static function fromString(string $alphabet): self
    {
        if (
            preg_match('/\A[A-Za-z0-9_-]{2,64}\z/D', $alphabet) !== 1
            || count(array_unique(str_split($alphabet))) !== strlen($alphabet)
        ) {
            throw new InvalidConfiguration('alphabet: expected 2..64 unique ASCII letters, digits, _ or -.');
        }

        return new self($alphabet);
    }

    public function digit(string $character): ?int
    {
        return $this->digits[$character] ?? null;
    }
}
