<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Reference;

use P5ych0\IdObfuscator\Contracts\Reference;
use P5ych0\IdObfuscator\Contracts\ReferenceCodec;
use P5ych0\IdObfuscator\Exception\MalformedCode;
use P5ych0\IdObfuscator\Exception\NonCanonicalCode;

final readonly class Base64UrlCodec implements ReferenceCodec
{
    private ReferencePayload $payload;

    public function __construct()
    {
        $this->payload = new ReferencePayload();
    }

    public function encode(Reference $reference): string
    {
        return rtrim(strtr(base64_encode($this->payload->encode($reference)), '+/', '-_'), '=');
    }

    public function decode(string $encoded): Reference
    {
        if (preg_match('/\A[A-Za-z0-9_-]{22}\z/D', $encoded) !== 1) {
            throw new MalformedCode('Reference Base64URL must contain 22 unpadded URL-safe characters.');
        }
        $bytes = base64_decode(strtr($encoded, '-_', '+/') . '==', true);
        if ($bytes === false) {
            throw new MalformedCode('Invalid Base64URL reference.');
        }
        $reference = $this->payload->decode($bytes);
        // Strict Base64 decoding accepts nonzero unused pad bits; re-encoding rejects aliases.
        if ($this->encode($reference) !== $encoded) {
            throw new NonCanonicalCode('Non-canonical Base64URL reference.');
        }

        return $reference;
    }
}
