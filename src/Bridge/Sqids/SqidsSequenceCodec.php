<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Bridge\Sqids;

use Composer\InstalledVersions;
use InvalidArgumentException;
use P5ych0\IdObfuscator\Contracts\SequenceCodec;
use P5ych0\IdObfuscator\Exception\EncodingFailure;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Exception\MalformedCode;
use P5ych0\IdObfuscator\Exception\MissingDependency;
use P5ych0\IdObfuscator\Exception\NonCanonicalCode;
use P5ych0\IdObfuscator\Exception\OutOfRange;
use Sqids\Sqids;

final readonly class SqidsSequenceCodec implements SequenceCodec
{
    public const ALPHABET = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    private CheckedSqids $codec;

    /** @param array<array-key, mixed> $blocklist */
    public function __construct(int $minLength = 0, array $blocklist = [])
    {
        if (PHP_INT_SIZE !== 8) {
            throw new InvalidConfiguration('platform: 64-bit PHP is required.');
        }
        if ($minLength < 0 || $minLength > 64) {
            throw new InvalidConfiguration('sqids.min_length: expected 0..64.');
        }
        if (!array_is_list($blocklist)) {
            throw new InvalidConfiguration('sqids.blocklist: expected a list of ASCII words.');
        }
        foreach ($blocklist as $index => $word) {
            if (!is_string($word) || preg_match('/\A[A-Za-z0-9]+\z/D', $word) !== 1) {
                throw new InvalidConfiguration('sqids.blocklist.' . $index . ': expected an ASCII word.');
            }
        }
        if (
            !class_exists(Sqids::class) || !class_exists(InstalledVersions::class)
            || !InstalledVersions::isInstalled('sqids/sqids')
        ) {
            throw new MissingDependency('sqids/sqids ~0.5.0 must be installed through Composer.');
        }
        $version = InstalledVersions::getVersion('sqids/sqids');
        if ($version === null || preg_match('/\A0\.5\.[0-9]+(?:\.[0-9]+)?\z/D', $version) !== 1) {
            throw new InvalidConfiguration('sqids/sqids: supported versions are ~0.5.0.');
        }
        if (!extension_loaded('mbstring') || (!extension_loaded('gmp') && !extension_loaded('bcmath'))) {
            throw new MissingDependency('Sqids requires mbstring and either gmp or bcmath.');
        }
        $this->codec = new CheckedSqids(self::ALPHABET, $minLength, $blocklist);
    }

    public function encode(int ...$values): string
    {
        if (count($values) < 1 || count($values) > 8) {
            throw new InvalidValue('Sqids sequences contain 1..8 integers.');
        }
        foreach ($values as $value) {
            if ($value < 0) {
                throw new InvalidValue('Sqids sequence values must be non-negative.');
            }
        }
        try {
            return $this->codec->encode(array_values($values));
        } catch (InvalidArgumentException $exception) {
            throw new EncodingFailure('Sqids could not generate a code with this configuration.', 0, $exception);
        }
    }

    /** @return list<int> */
    public function decode(string $encoded): array
    {
        $values = $this->decodeValues($encoded);
        $this->assertCanonical($encoded, $values);

        return $values;
    }

    /**
     * @internal Shared by readers after their field and profile checks.
     * @param list<int> $values
     */
    public function assertCanonical(string $encoded, array $values): void
    {
        try {
            $canonical = $this->encode(...$values);
        } catch (EncodingFailure $error) {
            throw new NonCanonicalCode('No canonical Sqids code exists for the decoded values.', 0, $error);
        }
        if ($canonical !== $encoded) {
            throw new NonCanonicalCode('Non-canonical Sqids sequence.');
        }
    }

    /**
     * @internal Drivers check their embedded profile before canonical re-encoding.
     * @return list<int>
     */
    public function decodeValues(string $encoded): array
    {
        if (strlen($encoded) > 128 || preg_match('/\A[A-Za-z0-9]+\z/D', $encoded) !== 1) {
            throw new MalformedCode('Invalid Sqids body.');
        }
        $values = $this->codec->decode($encoded);
        if (!array_is_list($values) || count($values) < 1 || count($values) > 8) {
            throw new MalformedCode('Sqids sequences contain 1..8 integers.');
        }
        foreach ($values as $value) {
            if ($value < 0) {
                throw new OutOfRange('Invalid decoded Sqids integer.');
            }
        }

        return $values;
    }
}
