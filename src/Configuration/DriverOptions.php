<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Configuration;

use P5ych0\IdObfuscator\Exception\InvalidConfiguration;

/** @internal Validates configurable codecs without constructing version drivers. */
final class DriverOptions
{
    /**
     * @param array<array-key, mixed> $options
     * @return array{alphabet: string, multiplier: int, offset: int}
     */
    public static function shortUrl(array $options, string $path): array
    {
        foreach (['alphabet' => 'string', 'multiplier' => 'integer', 'offset' => 'integer'] as $field => $type) {
            if (!array_key_exists($field, $options) || gettype($options[$field]) !== $type) {
                throw new InvalidConfiguration($path . '.' . $field . ': expected an explicit ' . $type . '.');
            }
        }
        try {
            $settings = ShortUrlOptions::fromValues($options['alphabet'], $options['multiplier'], $options['offset']);
        } catch (InvalidConfiguration $error) {
            throw new InvalidConfiguration($path . ': ' . $error->getMessage(), 0, $error);
        }

        return ['alphabet' => $settings->alphabet->characters, 'multiplier' => $settings->multiplier, 'offset' => $settings->offset];
    }

    /**
     * @param array<array-key, mixed> $options
     * @return array{key: int, mask: int, letters: bool}
     */
    public static function feistel(array $options, string $path): array
    {
        foreach (['key' => 'integer', 'mask' => 'integer', 'letters' => 'boolean'] as $field => $type) {
            if (!array_key_exists($field, $options) || gettype($options[$field]) !== $type) {
                throw new InvalidConfiguration($path . '.' . $field . ': expected an explicit ' . $type . '.');
            }
        }
        try {
            $settings = new FeistelParameters($options['key'], $options['mask'], $options['letters']);
        } catch (InvalidConfiguration $error) {
            throw new InvalidConfiguration($path . ': ' . $error->getMessage(), 0, $error);
        }

        return ['key' => $settings->key, 'mask' => $settings->mask, 'letters' => $settings->letters];
    }
}
