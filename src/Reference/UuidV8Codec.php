<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Reference;

use P5ych0\IdObfuscator\Contracts\Reference;
use P5ych0\IdObfuscator\Contracts\ReferenceCodec;
use P5ych0\IdObfuscator\Exception\MalformedCode;
use P5ych0\IdObfuscator\Exception\NonCanonicalCode;

final readonly class UuidV8Codec implements ReferenceCodec
{
    private ReferencePayload $payload;

    public function __construct()
    {
        $this->payload = new ReferencePayload();
    }

    public function encode(Reference $reference): string
    {
        $hex = bin2hex($this->payload->encode($reference));

        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-'
            . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
    }

    public function decode(string $encoded): Reference
    {
        if (preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/D', $encoded) !== 1) {
            throw new MalformedCode('Reference UUID must use lowercase hexadecimal and canonical hyphens.');
        }
        $bytes = hex2bin(str_replace('-', '', $encoded));
        if ($bytes === false) {
            throw new MalformedCode('Invalid hexadecimal reference UUID.');
        }
        $reference = $this->payload->decode($bytes);
        if ($this->encode($reference) !== $encoded) {
            throw new NonCanonicalCode('Non-canonical reference UUID.');
        }

        return $reference;
    }
}
