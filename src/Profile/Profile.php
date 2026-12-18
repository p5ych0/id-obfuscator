<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Profile;

use P5ych0\IdObfuscator\Contracts\CanonicalBodyDriver;
use P5ych0\IdObfuscator\Contracts\DecodedId;
use P5ych0\IdObfuscator\Contracts\BareVersionDriver;
use P5ych0\IdObfuscator\Contracts\PublicIdCodec;
use P5ych0\IdObfuscator\Contracts\VersionDriver;
use P5ych0\IdObfuscator\Driver\SerialF1Driver;
use P5ych0\IdObfuscator\Exception\BatchFailure;
use P5ych0\IdObfuscator\Exception\InvalidCode;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Exception\MalformedCode;
use P5ych0\IdObfuscator\Exception\NonCanonicalCode;
use P5ych0\IdObfuscator\Exception\OutOfRange;
use P5ych0\IdObfuscator\Exception\UnsupportedVersion;
use P5ych0\IdObfuscator\Exception\WrongProfile;
use Throwable;

/** @internal Construct profiles through Registry to validate the complete configuration. */
final readonly class Profile implements PublicIdCodec
{
    /** @param array<int, VersionDriver> $drivers */
    public function __construct(
        private string $name,
        private int $current,
        private array $drivers,
        private ?string $prefix = null,
    ) {
    }

    public function encode(int $value): string
    {
        return $this->encodeVersion($value, $this->current);
    }

    public function decode(string $encoded): int
    {
        return $this->decodeDetailed($encoded)->id;
    }

    public function tryDecode(string $encoded): ?int
    {
        try {
            return $this->decode($encoded);
        } catch (InvalidCode) {
            return null;
        }
    }

    public function isValid(string $encoded): bool
    {
        return $this->tryDecode($encoded) !== null;
    }

    public function decodeDetailed(string $encoded): DecodedId
    {
        if ($this->prefix === null) {
            // Bare formats have one fixed version; checksummed serials carry their slot.
            $version = ($this->drivers[1] ?? null) instanceof BareVersionDriver
                ? 1
                : SerialF1Driver::readVersion($encoded);
            $body = $encoded;
        } else {
            [$version, $body] = $this->parseUrl($encoded);
        }

        if (!isset($this->drivers[$version])) {
            throw new UnsupportedVersion('Unsupported public ID version.');
        }

        $driver = $this->drivers[$version];
        $id = $driver->decode($body);
        if ($id < 1 || $id > $driver->maximumId()) {
            throw new OutOfRange('The decoded ID is outside the profile range.');
        }
        // Rebuild the envelope with the version read, even if another writer is active.
        $canonical = $driver instanceof CanonicalBodyDriver
            ? $this->wrap($body, $version)
            : $this->encodeVersion($id, $version);
        if ($canonical !== $encoded) {
            throw new NonCanonicalCode('The public ID is not canonical.');
        }

        return new DecodedId($id, $this->name, $version, $version === $this->current);
    }

    /**
     * @param array<array-key, mixed> $values
     * @return list<string>
     */
    public function encodeMany(array $values): array
    {
        if (!array_is_list($values)) {
            throw new InvalidValue('values: expected a list of integers.');
        }

        $result = [];
        foreach ($values as $index => $value) {
            try {
                if (!is_int($value)) {
                    throw new InvalidValue('Expected an integer ID.');
                }
                $result[] = $this->encode($value);
            } catch (Throwable $exception) {
                throw new BatchFailure($index, $exception);
            }
        }

        return $result;
    }

    /**
     * @param array<array-key, mixed> $codes
     * @return list<int>
     */
    public function decodeMany(array $codes): array
    {
        if (!array_is_list($codes)) {
            throw new InvalidValue('codes: expected a list of strings.');
        }

        $result = [];
        foreach ($codes as $index => $code) {
            try {
                if (!is_string($code)) {
                    throw new MalformedCode('Expected a public ID string.');
                }
                $result[] = $this->decode($code);
            } catch (Throwable $exception) {
                throw new BatchFailure($index, $exception);
            }
        }

        return $result;
    }

    /** @return array{int, string} */
    private function parseUrl(string $encoded): array
    {
        if (
            strlen($encoded) > 128
            || preg_match('/\A([a-z][a-z0-9]{1,11})_([1-9][0-9]*)_([A-Za-z0-9]+)\z/', $encoded, $parts) !== 1
        ) {
            throw new MalformedCode('Invalid public ID syntax.');
        }
        if ($parts[1] !== $this->prefix) {
            throw new WrongProfile('The public ID belongs to another profile.');
        }
        // Check before conversion: arbitrarily long decimal versions must never overflow.
        if (strlen($parts[2]) > 3 || (int) $parts[2] > 255) {
            throw new UnsupportedVersion('Unsupported public ID version.');
        }

        return [(int) $parts[2], $parts[3]];
    }

    private function encodeVersion(int $value, int $version): string
    {
        $driver = $this->drivers[$version];
        if ($value < 1 || $value > $driver->maximumId()) {
            throw new InvalidValue('ID is outside the profile range.');
        }

        return $this->wrap($driver->encode($value), $version);
    }

    private function wrap(string $body, int $version): string
    {
        return $this->prefix === null ? $body : $this->prefix . '_' . $version . '_' . $body;
    }
}
