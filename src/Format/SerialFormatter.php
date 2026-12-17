<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Format;

use P5ych0\IdObfuscator\Contracts\Formatter;
use P5ych0\IdObfuscator\Exception\MalformedCode;

final readonly class SerialFormatter implements Formatter
{
    public function format(string $value): string
    {
        if (preg_match('/\A[0-9A-HJKMNP-TV-Z]{8}[0-9A-HJKMNP-TV-Z*~$=U]\z/D', $value) !== 1) {
            throw new MalformedCode('Expected eight Crockford data symbols and one check symbol.');
        }

        return substr($value, 0, 4) . '-' . substr($value, 4, 4) . '-' . $value[8];
    }

    public function parse(string $formatted): string
    {
        if (preg_match('/\A[0-9A-HJKMNP-TV-Z]{4}-[0-9A-HJKMNP-TV-Z]{4}-[0-9A-HJKMNP-TV-Z*~$=U]\z/D', $formatted) !== 1) {
            throw new MalformedCode('Expected a canonical serial number.');
        }

        return substr($formatted, 0, 4) . substr($formatted, 5, 4) . $formatted[10];
    }
}
