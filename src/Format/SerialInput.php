<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Format;

use P5ych0\IdObfuscator\Exception\MalformedCode;

final class SerialInput
{
    public static function normalize(string $input): string
    {
        if (strlen($input) > 64 || preg_match('/\A[\x00-\x7f]*\z/D', $input) !== 1) {
            throw new MalformedCode('Serial input must contain at most 64 ASCII bytes.');
        }
        $compact = str_replace([' ', '-'], '', $input);
        $compact = strtr(strtoupper($compact), ['O' => '0', 'I' => '1', 'L' => '1']);

        return (new SerialFormatter())->format($compact);
    }
}
