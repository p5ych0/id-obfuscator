<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Configuration;

use P5ych0\IdObfuscator\Exception\InvalidConfiguration;

/**
 * @internal Validates complete registries before any driver is constructed.
 * @phpstan-type VersionDefinition array{driver: 'radix-f1'|'serial-f1'|'serial-a3d7'}|array{driver: 'sqids', min_length: int, blocklist: list<string>}|array{driver: 'short-url', alphabet: string, multiplier: int, offset: int}|array{driver: 'serial-feistel', key: int, mask: int, letters: bool, letter_count: int, digit_count: int}
 * @phpstan-type ProfileDefinition array{current: int, versions: array<int, VersionDefinition>, prefix?: string, tag?: int}
 * @phpstan-type RegistryDefinition array{default: string, profiles: array<string, ProfileDefinition>}
 */
final class RegistryValidator
{
    /** @var array<string, string> */
    private array $prefixes = [];
    /** @var array<int, string> */
    private array $tags = [];
    /** @var array<int|string, string> */
    private array $slots = [];

    private function __construct()
    {
    }

    /**
     * @param array<string, mixed> $config
     * @return RegistryDefinition
     */
    public static function validate(array $config): array
    {
        $validator = new self();
        [$default, $profiles] = $validator->root($config);
        $definitions = [];
        foreach ($profiles as $name => $settings) {
            [$name, $definition] = $validator->profile($name, $settings);
            $definitions[$name] = $definition;
        }

        return ['default' => $default, 'profiles' => $definitions];
    }

    /**
     * @param array<string, mixed> $config
     * @return array{string, array<array-key, mixed>}
     */
    private function root(array $config): array
    {
        if (PHP_INT_SIZE !== 8) {
            throw new InvalidConfiguration('platform: 64-bit PHP is required.');
        }
        self::fields($config, ['default', 'profiles'], 'config');
        if (!isset($config['profiles']) || !is_array($config['profiles']) || $config['profiles'] === []) {
            self::fail('profiles', 'expected a nonempty map');
        }
        if (!isset($config['default']) || !is_string($config['default']) || !array_key_exists($config['default'], $config['profiles'])) {
            self::fail('default', 'must name a configured profile');
        }

        return [$config['default'], $config['profiles']];
    }

    /** @return array{string, ProfileDefinition} */
    private function profile(int|string $name, mixed $settings): array
    {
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
        if (!isset($settings['current']) || !is_int($settings['current']) || !array_key_exists($settings['current'], $settings['versions'])) {
            self::fail($path . '.current', 'must be an integer identifying a configured version');
        }
        [$family, $versions] = $this->versions($settings['versions'], $name, $path);
        $definition = ['current' => $settings['current'], 'versions' => $versions];
        if ($family === 'url') {
            return [$name, $definition + $this->url($settings, $path, $name)];
        }
        foreach (['prefix', 'tag'] as $field) {
            if (array_key_exists($field, $settings)) {
                self::fail($path . '.' . $field, 'not permitted for unprefixed profiles');
            }
        }

        return [$name, $definition];
    }

    /**
     * @param non-empty-array<array-key, mixed> $versions
     * @return array{string, array<int, VersionDefinition>}
     */
    private function versions(array $versions, string $name, string $path): array
    {
        $family = null;
        $definitions = [];
        foreach ($versions as $version => $options) {
            [$version, $definition, $family] = $this->version($version, $options, $family, $name, $path . '.versions.' . $version);
            $definitions[$version] = $definition;
        }

        return [$family, $definitions];
    }

    /** @return array{int, VersionDefinition, string} */
    private function version(int|string $version, mixed $options, ?string $family, string $name, string $path): array
    {
        if (!is_int($version) || $version < 1 || $version > 255) {
            self::fail($path, 'version must be an integer between 1 and 255');
        }
        if (!is_array($options)) {
            self::fail($path, 'expected a driver map');
        }
        $driver = $options['driver'] ?? null;
        if (!is_string($driver) || !in_array($driver, ['radix-f1', 'sqids', 'serial-f1', 'serial-a3d7', 'short-url', 'serial-feistel'], true)) {
            self::fail($path . '.driver', 'unknown driver');
        }
        $versionFamily = match ($driver) {
            'serial-f1' => 'serial',
            'serial-a3d7' => 'alpha-serial',
            'short-url' => 'compact-url',
            'serial-feistel' => 'feistel-serial',
            default => 'url',
        };
        if ($family !== null && $family !== $versionFamily) {
            self::fail($path . '.driver', 'cannot mix different format families');
        }
        self::fields($options, match ($driver) {
            'sqids' => ['driver', 'min_length', 'blocklist'],
            'short-url' => ['driver', 'alphabet', 'multiplier', 'offset'],
            'serial-feistel' => ['driver', 'key', 'mask', 'letters', 'letter_count', 'digit_count'],
            default => ['driver'],
        }, $path);
        $definition = match ($driver) {
            'sqids' => ['driver' => 'sqids', ...self::sqids($options, $path)],
            'short-url' => ['driver' => 'short-url', ...DriverOptions::shortUrl($options, $path)],
            'serial-feistel' => ['driver' => 'serial-feistel', ...DriverOptions::feistel($options, $path)],
            default => ['driver' => $driver],
        };
        $this->serialSlot($versionFamily, $version, $name, $path);

        return [$version, $definition, $versionFamily];
    }

    private function serialSlot(string $family, int $version, string $name, string $path): void
    {
        if (in_array($family, ['compact-url', 'feistel-serial'], true) && $version !== 1) {
            self::fail($path, 'unversioned formats require the single immutable version 1');
        }
        if ($family === 'feistel-serial') {
            if (isset($this->slots['serial-feistel'])) {
                self::fail($path, 'serial-feistel format already assigned to ' . $this->slots['serial-feistel']);
            }
            $this->slots['serial-feistel'] = $name;
        }
        if ($family === 'serial') {
            if ($version > 15) {
                self::fail($path, 'serial slots must be between 1 and 15');
            }
            if (isset($this->slots[$version])) {
                self::fail($path, 'serial slot already assigned to ' . $this->slots[$version]);
            }
            $this->slots[$version] = $name;
        }
        if ($family === 'alpha-serial') {
            if ($version !== 1) {
                self::fail($path, 'serial-a3d7 has one fixed version, 1');
            }
            if (isset($this->slots['serial-a3d7'])) {
                self::fail($path, 'serial-a3d7 format already assigned to ' . $this->slots['serial-a3d7']);
            }
            $this->slots['serial-a3d7'] = $name;
        }
    }

    /**
     * @param array<array-key, mixed> $settings
     * @return array{prefix: string, tag: int}
     */
    private function url(array $settings, string $path, string $name): array
    {
        if (!isset($settings['prefix']) || !is_string($settings['prefix']) || preg_match('/\A[a-z][a-z0-9]{1,11}\z/', $settings['prefix']) !== 1) {
            self::fail($path . '.prefix', 'invalid URL prefix');
        }
        if (isset($this->prefixes[$settings['prefix']])) {
            self::fail($path . '.prefix', 'URL prefix must be unique');
        }
        if (!isset($settings['tag']) || !is_int($settings['tag']) || $settings['tag'] < 1 || $settings['tag'] > 255) {
            self::fail($path . '.tag', 'expected an integer between 1 and 255');
        }
        if (isset($this->tags[$settings['tag']])) {
            self::fail($path . '.tag', 'URL tag must be unique');
        }
        $this->prefixes[$settings['prefix']] = $name;
        $this->tags[$settings['tag']] = $name;

        return ['prefix' => $settings['prefix'], 'tag' => $settings['tag']];
    }

    /**
     * @param array<array-key, mixed> $options
     * @return array{min_length: int, blocklist: list<string>}
     */
    private static function sqids(array $options, string $path): array
    {
        if (!isset($options['min_length']) || !is_int($options['min_length']) || $options['min_length'] < 0 || $options['min_length'] > 64) {
            self::fail($path . '.min_length', 'expected an integer between 0 and 64');
        }
        if (!isset($options['blocklist']) || !is_array($options['blocklist']) || !array_is_list($options['blocklist'])) {
            self::fail($path . '.blocklist', 'expected a list of ASCII words');
        }
        $blocklist = [];
        foreach ($options['blocklist'] as $index => $word) {
            if (!is_string($word) || preg_match('/\A[A-Za-z0-9]+\z/', $word) !== 1) {
                self::fail($path . '.blocklist.' . $index, 'expected a nonempty ASCII word');
            }
            $blocklist[] = $word;
        }

        return ['min_length' => $options['min_length'], 'blocklist' => $blocklist];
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

    private static function fail(string $path, string $message): never
    {
        throw new InvalidConfiguration($path . ': ' . $message . '.');
    }
}
