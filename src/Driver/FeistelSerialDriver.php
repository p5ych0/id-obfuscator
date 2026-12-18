<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Driver;

use P5ych0\IdObfuscator\Configuration\FeistelParameters;
use P5ych0\IdObfuscator\Contracts\BareVersionDriver;
use P5ych0\IdObfuscator\Exception\InvalidCode;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Exception\MalformedCode;
use P5ych0\IdObfuscator\Exception\OutOfRange;
use P5ych0\IdObfuscator\Permutation\ConfigurableFeistelPermutation;

/** @internal Construct version drivers through Registry. */
final readonly class FeistelSerialDriver implements BareVersionDriver
{
    private FeistelParameters $parameters;
    private ConfigurableFeistelPermutation $permutation;

    public function __construct(
        int $key,
        int $mask,
        bool $letters,
        int $letterCount = 3,
        int $digitCount = 7,
    ) {
        $this->parameters = new FeistelParameters($key, $mask, $letters, $letterCount, $digitCount);
        $this->permutation = new ConfigurableFeistelPermutation($key, $mask);
    }

    public function maximumId(): int
    {
        return $this->parameters->maximumId;
    }

    public function encode(int $value): string
    {
        if ($value < 1 || $value > $this->maximumId()) {
            throw new InvalidValue('ID outside the configured Feistel serial domain.');
        }
        $number = $this->permutation->forward($value);
        if (!$this->parameters->letters) {
            return str_pad((string) $number, $this->parameters->decimalWidth, '0', STR_PAD_LEFT);
        }

        return $this->parameters->formatter->format($number);
    }

    public function decode(string $encoded): int
    {
        $number = $this->parse($encoded);
        if ($number > $this->maximumId()) {
            throw new OutOfRange('Serial number outside the configured Feistel domain.');
        }
        $value = $this->permutation->inverse($number);
        if ($value < 1) {
            throw new OutOfRange('Decoded ID must be positive.');
        }

        return $value;
    }

    public function tryDecode(string $encoded): ?int
    {
        try {
            return $this->decode($encoded);
        } catch (InvalidCode) {
            return null;
        }
    }

    private function parse(string $encoded): int
    {
        if ($this->parameters->letters) {
            return $this->parameters->formatter->parse($encoded);
        }
        if (preg_match('/\A[0-9]{' . $this->parameters->decimalWidth . '}\z/D', $encoded) !== 1) {
            throw new MalformedCode('Expected a fixed-width decimal serial number.');
        }
        // Same-width comparison rejects overflow before the integer conversion.
        if (strcmp($encoded, (string) $this->maximumId()) > 0) {
            throw new OutOfRange('Serial number outside the configured Feistel domain.');
        }

        return (int) $encoded;
    }
}
