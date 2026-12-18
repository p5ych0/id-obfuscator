<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Configuration;

use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Format\AlphaNumericSerialFormat;

/** @internal Validated parameters for the configurable integer Feistel format. */
final readonly class FeistelParameters
{
    public const DEFAULT_KEY = 0xDC1FA093;
    public const DEFAULT_MASK = 0x3FFFF;

    public int $bits;
    public int $maximumId;
    public int $decimalWidth;
    public int $formatCapacity;
    public AlphaNumericSerialFormat $formatter;

    public function __construct(
        public int $key,
        public int $mask,
        public bool $letters,
        public int $letterCount = 3,
        public int $digitCount = 7,
    ) {
        if (PHP_INT_SIZE !== 8) {
            throw new InvalidConfiguration('platform: 64-bit PHP is required.');
        }
        if ($mask < 3 || $mask > 0x7FFFFFFF || ($mask & ($mask + 1)) !== 0) {
            throw new InvalidConfiguration('serial-feistel.mask: expected 2..31 consecutive one bits.');
        }
        if ($key < intdiv($mask + 1, 2) || $key > 0xFFFFFFFF) {
            throw new InvalidConfiguration('serial-feistel.key: expected a sufficiently large unsigned 32-bit integer.');
        }
        $this->formatter = new AlphaNumericSerialFormat($letterCount, $digitCount);
        $this->formatCapacity = $this->formatter->capacity;
        $this->bits = strlen(decbin($mask));
        $this->maximumId = (1 << ($this->bits * 2)) - 1;
        $this->decimalWidth = strlen((string) $this->maximumId);
        if ($letters && $this->maximumId >= $this->formatCapacity) {
            throw new InvalidConfiguration('serial-feistel.mask: the complete permutation domain must fit the configured serial format.');
        }
    }
}
