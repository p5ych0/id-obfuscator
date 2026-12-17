<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator;

use P5ych0\IdObfuscator\Contracts\PublicIdCodec;
use P5ych0\IdObfuscator\Contracts\VersionDriver;
use P5ych0\IdObfuscator\Driver\RadixF1Driver;
use P5ych0\IdObfuscator\Driver\SerialF1Driver;
use P5ych0\IdObfuscator\Driver\SqidsDriver;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Exception\UnknownProfile;
use P5ych0\IdObfuscator\Profile\Profile;

final readonly class Registry
{
    /**
     * @param array<string, PublicIdCodec> $profiles
     * @param array<string, array<string, mixed>> $descriptions
     */
    private function __construct(
        private string $default,
        private array $profiles,
        private array $descriptions,
    ) {
    }

    /** @param array<string, mixed> $config */
    public static function fromArray(array $config): self
    {
        if (PHP_INT_SIZE !== 8) {
            throw new InvalidConfiguration('platform: 64-bit PHP is required.');
        }
        self::fields($config, ['default', 'profiles'], 'config');
        if (!isset($config['profiles']) || !is_array($config['profiles']) || $config['profiles'] === []) {
            self::fail('profiles', 'expected a nonempty map');
        }
        if (
            !isset($config['default']) || !is_string($config['default'])
            || !array_key_exists($config['default'], $config['profiles'])
        ) {
            self::fail('default', 'must name a configured profile');
        }

        // Validate every definition before constructing any optional dependency.
        $definitions = [];
        $prefixes = [];
        $tags = [];
        $slots = [];
        foreach ($config['profiles'] as $name => $settings) {
            $path = 'profiles.' . $name;
            if (!is_string($name) || preg_match('/\A[a-z][a-z0-9_]{0,31}\z/', $name) !== 1) {
                self::fail($path, 'invalid profile name');
            }
            if (!is_array($settings)) {
                self::fail($path, 'expected a profile map');
            }
            self::fields($settings, ['prefix', 'tag', 'current', 'versions'], $path);
            if (!isset($settings['versions']) || !is_array($settings['versions']) || $settings['versions'] === []) {
                self::fail($path . '.versions', 'expected a nonempty version map');
            }
            if (
                !isset($settings['current']) || !is_int($settings['current'])
                || !array_key_exists($settings['current'], $settings['versions'])
            ) {
                self::fail($path . '.current', 'must be an integer identifying a configured version');
            }

            $family = null;
            foreach ($settings['versions'] as $version => $options) {
                $versionPath = $path . '.versions.' . $version;
                if (!is_int($version) || $version < 1 || $version > 255) {
                    self::fail($versionPath, 'version must be an integer between 1 and 255');
                }
                if (!is_array($options)) {
                    self::fail($versionPath, 'expected a driver map');
                }
                $driver = $options['driver'] ?? null;
                if (!is_string($driver) || !in_array($driver, ['radix-f1', 'sqids', 'serial-f1'], true)) {
                    self::fail($versionPath.'.driver', 'unknown driver');
                }
                $versionFamily = $driver === 'serial-f1' ? 'serial' : 'url';
                if ($family !== null && $family !== $versionFamily) {
                    self::fail($versionPath.'.driver', 'cannot mix URL and serial versions');
                }
                $family = $versionFamily;
                self::fields($options, $driver === 'sqids' ? ['driver', 'min_length', 'blocklist'] : ['driver'], $versionPath);
                if ($driver === 'sqids') {
                    self::sqidsOptions($options, $versionPath);
                }
                if ($versionFamily === 'serial') {
                    if ($version > 15) {
                        self::fail($versionPath, 'serial slots must be between 1 and 15');
                    }
                    if (isset($slots[$version])) {
                        self::fail($versionPath, 'serial slot already assigned to ' . $slots[$version]);
                    }
                    $slots[$version] = $name;
                }
            }

            if ($family === 'url') {
                if (
                    !isset($settings['prefix']) || !is_string($settings['prefix'])
                    || preg_match('/\A[a-z][a-z0-9]{1,11}\z/', $settings['prefix']) !== 1
                ) {
                    self::fail($path . '.prefix', 'invalid URL prefix');
                }
                if (isset($prefixes[$settings['prefix']])) {
                    self::fail($path . '.prefix', 'URL prefix must be unique');
                }
                if (!isset($settings['tag']) || !is_int($settings['tag']) || $settings['tag'] < 1 || $settings['tag'] > 255) {
                    self::fail($path . '.tag', 'expected an integer between 1 and 255');
                }
                if (isset($tags[$settings['tag']])) {
                    self::fail($path . '.tag', 'URL tag must be unique');
                }
                $prefixes[$settings['prefix']] = $name;
                $tags[$settings['tag']] = $name;
            } else {
                foreach (['prefix', 'tag'] as $field) {
                    if (array_key_exists($field, $settings)) {
                        self::fail($path . '.' . $field, 'not permitted for serial profiles');
                    }
                }
            }
            $definitions[$name] = $settings;
        }

        $profiles = [];
        $descriptions = [];
        foreach ($definitions as $name => $settings) {
            $drivers = [];
            $details = [];
            foreach ($settings['versions'] as $version => $options) {
                $drivers[$version] = match ($options['driver']) {
                    'radix-f1' => new RadixF1Driver($settings['prefix'], $settings['tag'], $version),
                    'sqids' => new SqidsDriver($settings['tag'], $version, $options['min_length'], $options['blocklist']),
                    'serial-f1' => new SerialF1Driver($version),
                    default => throw new InvalidConfiguration('profiles.' . $name . '.versions.' . $version . '.driver: unknown driver.'),
                };
                $details[$version] = self::driverDescription($options['driver'], $drivers[$version]);
            }
            ksort($drivers);
            ksort($details);
            $current = $settings['current'];
            $prefix = $settings['prefix'] ?? null;
            $profiles[$name] = new Profile($name, $current, $drivers, $prefix);
            $descriptions[$name] = [
                'profile' => $name,
                'family' => $prefix === null ? 'serial' : 'url',
                'versions' => array_keys($drivers),
                'current' => $current,
                ...$details[$current],
                'version_details' => $details,
            ];
            if ($prefix !== null) {
                $descriptions[$name]['prefix'] = $prefix;
                $descriptions[$name]['tag'] = $settings['tag'];
            }
        }

        return new self($config['default'], $profiles, $descriptions);
    }

    public function profile(?string $name = null): PublicIdCodec
    {
        $name ??= $this->default;

        return $this->profiles[$name] ?? throw new UnknownProfile('Unknown profile: ' . $name);
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->profiles);
    }

    /** @return array<string, mixed> */
    public function describe(?string $name = null): array
    {
        $name ??= $this->default;

        return $this->descriptions[$name] ?? throw new UnknownProfile('Unknown profile: ' . $name);
    }

    /**
     * @param array<array-key, mixed> $values
     * @param list<string> $allowed
     */
    private static function fields(array $values, array $allowed, string $path): void
    {
        foreach ($values as $field => $_) {
            if (!in_array($field, $allowed, true)) {
                self::fail($path . '.' . $field, 'unknown field');
            }
        }
    }

    /** @param array<array-key, mixed> $options */
    private static function sqidsOptions(array $options, string $path): void
    {
        if (
            !isset($options['min_length']) || !is_int($options['min_length'])
            || $options['min_length'] < 0 || $options['min_length'] > 64
        ) {
            self::fail($path . '.min_length', 'expected an integer between 0 and 64');
        }
        if (!isset($options['blocklist']) || !is_array($options['blocklist']) || !array_is_list($options['blocklist'])) {
            self::fail($path . '.blocklist', 'expected a list of ASCII words');
        }
        foreach ($options['blocklist'] as $index => $word) {
            if (!is_string($word) || preg_match('/\A[A-Za-z0-9]+\z/', $word) !== 1) {
                self::fail($path . '.blocklist.' . $index, 'expected a nonempty ASCII word');
            }
        }
    }

    /**
     * @param 'radix-f1'|'sqids'|'serial-f1' $name
     * @return array<string, mixed>
     */
    private static function driverDescription(string $name, VersionDriver $driver): array
    {
        return [
            'driver' => $name,
            'min_id' => 1,
            'max_id' => $driver->maximumId(),
            'alphabet' => match ($name) {
                'radix-f1' => '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz',
                'sqids' => 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789',
                'serial-f1' => '0123456789ABCDEFGHJKMNPQRSTVWXYZ',
            },
            'dependencies' => $name === 'sqids' ? ['sqids/sqids:~0.5.0', 'ext-mbstring', 'ext-gmp or ext-bcmath'] : [],
        ];
    }

    private static function fail(string $path, string $message): never
    {
        throw new InvalidConfiguration($path . ': ' . $message . '.');
    }
}
