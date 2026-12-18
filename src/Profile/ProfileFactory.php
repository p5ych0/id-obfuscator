<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Profile;

use LogicException;
use P5ych0\IdObfuscator\Checksum\CrockfordChecksum;
use P5ych0\IdObfuscator\Configuration\RegistryValidator;
use P5ych0\IdObfuscator\Contracts\PublicIdCodec;
use P5ych0\IdObfuscator\Contracts\VersionDriver;
use P5ych0\IdObfuscator\Driver\AlphaSerialDriver;
use P5ych0\IdObfuscator\Driver\FeistelSerialDriver;
use P5ych0\IdObfuscator\Driver\RadixF1Driver;
use P5ych0\IdObfuscator\Driver\SerialF1Driver;
use P5ych0\IdObfuscator\Driver\ShortUrlDriver;
use P5ych0\IdObfuscator\Driver\SqidsDriver;
use P5ych0\IdObfuscator\Radix\Alphabet;

/**
 * @internal Builds profiles only from completely validated definitions.
 * @phpstan-import-type ProfileDefinition from RegistryValidator
 * @phpstan-import-type VersionDefinition from RegistryValidator
 */
final class ProfileFactory
{
    /**
     * @param ProfileDefinition $settings
     * @return array{PublicIdCodec, array<string, mixed>}
     */
    public static function create(string $name, array $settings): array
    {
        $drivers = [];
        $details = [];
        foreach ($settings['versions'] as $version => $options) {
            $drivers[$version] = self::driver($settings, $version, $options);
            $details[$version] = self::driverDescription($options, $drivers[$version]);
        }
        ksort($drivers);
        ksort($details);
        $current = $settings['current'];
        $prefix = $settings['prefix'] ?? null;
        $description = [
            'profile' => $name,
            'family' => $prefix !== null || $drivers[$current] instanceof ShortUrlDriver ? 'url' : 'serial',
            'versions' => array_keys($drivers),
            'current' => $current,
            ...$details[$current],
            'version_details' => $details,
        ];
        if ($prefix !== null) {
            $description['prefix'] = $prefix;
            $description['tag'] = $settings['tag'];
        }

        return [new Profile($name, $current, $drivers, $prefix), $description];
    }

    /**
     * @param ProfileDefinition $settings
     * @param VersionDefinition $options
     */
    private static function driver(array $settings, int $version, array $options): VersionDriver
    {
        if ($options['driver'] === 'serial-f1') {
            return new SerialF1Driver($version);
        }
        if ($options['driver'] === 'serial-a3d7') {
            return new AlphaSerialDriver();
        }
        if ($options['driver'] === 'short-url') {
            return new ShortUrlDriver($options['alphabet'], $options['multiplier'], $options['offset']);
        }
        if ($options['driver'] === 'serial-feistel') {
            return new FeistelSerialDriver(
                $options['key'], $options['mask'], $options['letters'],
                $options['letter_count'], $options['digit_count'],
            );
        }
        if (!isset($settings['prefix'], $settings['tag'])) {
            throw new LogicException('ProfileFactory requires a validated URL profile.');
        }

        return $options['driver'] === 'radix-f1'
            ? new RadixF1Driver($settings['prefix'], $settings['tag'], $version)
            : new SqidsDriver($settings['tag'], $version, $options['min_length'], $options['blocklist']);
    }

    /**
     * @param VersionDefinition $options
     * @return array<string, mixed>
     */
    private static function driverDescription(array $options, VersionDriver $driver): array
    {
        $name = $options['driver'];
        return [
            'driver' => $name,
            'min_id' => 1,
            'max_id' => $driver->maximumId(),
            'alphabet' => match ($name) {
                'radix-f1' => '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz',
                'sqids' => 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789',
                'serial-f1' => Alphabet::BASE32,
                'serial-a3d7' => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789',
                'short-url' => $options['alphabet'],
                'serial-feistel' => $options['letters'] ? 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789' : '0123456789',
            },
            'dependencies' => $name === 'sqids' ? ['sqids/sqids:~0.5.0', 'ext-mbstring', 'ext-gmp or ext-bcmath'] : [],
        ] + match ($name) {
            'serial-f1' => [
                'check_alphabet' => CrockfordChecksum::ALPHABET,
                'checksum' => true,
                'embedded_version' => true,
                'format' => 'XXXX-XXXX-C',
            ],
            'serial-a3d7' => ['format' => 'AAA 9999999', 'embedded_version' => false, 'checksum' => false],
            'serial-feistel' => [
                'format' => $options['letters']
                    ? str_repeat('A', $options['letter_count']) . ' ' . str_repeat('9', $options['digit_count'])
                    : str_repeat('9', strlen((string) $driver->maximumId())),
                'embedded_version' => false, 'checksum' => false,
            ],
            'short-url' => ['embedded_version' => false, 'embedded_profile' => false],
            default => [],
        };
    }
}
