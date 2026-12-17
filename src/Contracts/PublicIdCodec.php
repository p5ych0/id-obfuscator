<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Contracts;

interface PublicIdCodec extends IntegerCodec
{
    public function isValid(string $encoded): bool;
    public function decodeDetailed(string $encoded): DecodedId;
    /** @param list<int> $values
     *  @return list<string>
     */
    public function encodeMany(array $values): array;
    /** @param list<string> $codes
     *  @return list<int>
     */
    public function decodeMany(array $codes): array;
}
