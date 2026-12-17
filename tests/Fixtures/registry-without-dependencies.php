<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Exception\MissingDependency;
use P5ych0\IdObfuscator\Registry;
use Sqids\Sqids;

spl_autoload_register(static function (string $class): void {
    $prefix = 'P5ych0\\IdObfuscator\\';
    if (str_starts_with($class, $prefix)) {
        require dirname(__DIR__, 2) . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    }
});
if (class_exists(Sqids::class) || class_exists(InstalledVersions::class)) {
    throw new RuntimeException('This fixture requires absent Composer and Sqids classes.');
}
$config = ['default' => 'orders', 'profiles' => [
    'orders' => [
        'prefix' => 'ord', 'tag' => 1, 'current' => 1,
        'versions' => [1 => ['driver' => 'sqids', 'min_length' => 8, 'blocklist' => []]],
    ],
    'projects' => [
        'prefix' => 'INVALID', 'tag' => 2, 'current' => 1,
        'versions' => [1 => ['driver' => 'radix-f1']],
    ],
]];
try {
    Registry::fromArray($config);
    throw new RuntimeException('The later invalid profile was accepted.');
} catch (InvalidConfiguration $error) {
    if (!str_contains($error->getMessage(), 'profiles.projects.prefix')) {
        throw new RuntimeException('The later invalid field must be reported first.', previous: $error);
    }
}

unset($config['profiles']['projects']);
try {
    Registry::fromArray($config);
    throw new RuntimeException('The valid Sqids profile unexpectedly found its dependency.');
} catch (MissingDependency) {
    fwrite(STDOUT, "validation-before-dependencies\n");
}
