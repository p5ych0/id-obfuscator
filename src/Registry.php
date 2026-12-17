<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator;

use P5ych0\IdObfuscator\Configuration\RegistryValidator;
use P5ych0\IdObfuscator\Contracts\PublicIdCodec;
use P5ych0\IdObfuscator\Exception\UnknownProfile;
use P5ych0\IdObfuscator\Profile\ProfileFactory;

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
        $definition = RegistryValidator::validate($config);
        $profiles = [];
        $descriptions = [];
        foreach ($definition['profiles'] as $name => $settings) {
            [$profiles[$name], $descriptions[$name]] = ProfileFactory::create($name, $settings);
        }

        return new self($definition['default'], $profiles, $descriptions);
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
}
