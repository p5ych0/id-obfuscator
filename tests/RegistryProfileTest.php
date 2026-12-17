<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Tests;

use P5ych0\IdObfuscator\Contracts\VersionDriver;
use P5ych0\IdObfuscator\Exception\BatchFailure;
use P5ych0\IdObfuscator\Exception\EncodingFailure;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Exception\MalformedCode;
use P5ych0\IdObfuscator\Exception\UnknownProfile;
use P5ych0\IdObfuscator\Profile\Profile;
use P5ych0\IdObfuscator\Registry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RegistryProfileTest extends TestCase
{
    public function testProfilesAreImmutableAndDefaultIsExplicit(): void
    {
        $config = self::config();
        $registry = Registry::fromArray($config);
        self::assertSame($registry->profile(), $registry->profile('orders'));
        $config['profiles']['orders']['prefix'] = 'changed';
        $metadata = $registry->describe();
        $metadata['prefix'] = 'changed';
        self::assertSame('ord', $registry->describe()['prefix']);
        self::assertSame('ord_1_0498N2nk5qABTh', $registry->profile()->encode(42));
        self::assertSame(['orders', 'projects', 'tickets'], $registry->names());
        self::assertSame([1], $registry->describe()['versions']);
        self::assertSame(PHP_INT_MAX, $registry->describe()['max_id']);
        self::assertSame('serial', $registry->describe('tickets')['family']);
        self::assertSame(68719476735, $registry->describe('tickets')['max_id']);

        $this->expectException(UnknownProfile::class);
        $registry->profile('missing');
    }

    public function testCurrentCanChangeInBothDirectionsWithoutLosingReaders(): void
    {
        $config = self::config();
        $config['profiles']['orders']['versions'][2] = ['driver' => 'radix-f1'];
        $first = Registry::fromArray($config)->profile();
        $old = $first->encode(42);
        $config['profiles']['orders']['current'] = 2;
        $second = Registry::fromArray($config)->profile();
        $new = $second->encode(42);
        self::assertNotSame($old, $new);
        self::assertSame(42, $second->decode($old));
        self::assertFalse($second->decodeDetailed($old)->isCurrent);
        self::assertTrue($second->decodeDetailed($new)->isCurrent);
        self::assertSame(2, $second->decodeDetailed($new)->version);
        self::assertSame('orders', $second->decodeDetailed($new)->profile);

        $config['profiles']['orders']['current'] = 1;
        $rollback = Registry::fromArray($config)->profile();
        self::assertSame($old, $rollback->encode(42));
        self::assertSame(42, $rollback->decode($new));
        self::assertFalse($rollback->decodeDetailed($new)->isCurrent);
    }

    public function testMaximumTagsVersionsAndSerialSlots(): void
    {
        $registry = Registry::fromArray([
            'default' => 'edge',
            'profiles' => [
                'edge' => [
                    'prefix' => 'zz', 'tag' => 255, 'current' => 255,
                    'versions' => [255 => ['driver' => 'radix-f1']],
                ],
                'serial' => ['current' => 15, 'versions' => [15 => ['driver' => 'serial-f1']]],
            ],
        ]);
        foreach ([1, 42, 9007199254740993, PHP_INT_MAX] as $id) {
            self::assertSame($id, $registry->profile()->decode($registry->profile()->encode($id)));
        }
        $serial = $registry->profile('serial');
        foreach ([1, 42, 68719476735] as $id) {
            self::assertSame($id, $serial->decode($serial->encode($id)));
        }
    }

    public function testBatchPreservesOrderAndDuplicatesAndReportsTheFirstError(): void
    {
        $profile = Registry::fromArray(self::config())->profile();
        self::assertSame([], $profile->encodeMany([]));
        self::assertSame([], $profile->decodeMany([]));
        self::assertSame([42, 43, 42], $profile->decodeMany($profile->encodeMany([42, 43, 42])));
        try {
            $profile->encodeMany([42, 0, -1]);
            self::fail('Expected a batch failure.');
        } catch (BatchFailure $exception) {
            self::assertSame(1, $exception->index);
            self::assertInstanceOf(InvalidValue::class, $exception->getPrevious());
        }
        try {
            $profile->decodeMany([$profile->encode(42), '42', '']);
            self::fail('Expected a batch failure.');
        } catch (BatchFailure $exception) {
            self::assertSame(1, $exception->index);
            self::assertInstanceOf(MalformedCode::class, $exception->getPrevious());
        }
    }

    public function testConfigurationFailuresAreNotSwallowedByTryDecode(): void
    {
        $driver = new class implements VersionDriver {
            public function maximumId(): int
            {
                return PHP_INT_MAX;
            }

            public function encode(int $value): string
            {
                throw new EncodingFailure('Simulated generation failure.');
            }

            public function decode(string $encoded): int
            {
                return 42;
            }

            public function tryDecode(string $encoded): ?int
            {
                return $this->decode($encoded);
            }
        };
        $profile = new Profile('orders', 1, [1 => $driver], 'ord');
        $this->expectException(EncodingFailure::class);
        $profile->tryDecode('ord_1_abcdef');
    }

    public function testAllConfigurationIsValidatedBeforeOptionalDependenciesAreLoaded(): void
    {
        $process = proc_open(
            [PHP_BINARY, '-n', __DIR__ . '/Fixtures/registry-without-dependencies.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $stderr . $stdout);
        self::assertSame("validation-before-dependencies\n", $stdout);
    }

    #[DataProvider('invalidConfigurations')]
    public function testConfigurationFailsWithFieldPath(array $config, string $path): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessage($path);
        Registry::fromArray($config);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidConfigurations(): iterable
    {
        yield 'empty' => [[], 'profiles'];
        $config = self::config();
        $config['profiles'] = 'orders';
        yield 'scalar profiles' => [$config, 'profiles'];
        $config = self::config();
        $config['default'] = [];
        yield 'nonstring default' => [$config, 'default'];
        $config = self::config();
        $config['profiles']['orders'] = false;
        yield 'scalar profile' => [$config, 'profiles.orders'];
        $config = self::config();
        $config['profiles']['orders']['versions'] = 'radix-f1';
        yield 'scalar versions' => [$config, 'profiles.orders.versions'];
        $config = self::config();
        $config['profiles']['orders']['versions'][1] = 'radix-f1';
        yield 'scalar version options' => [$config, 'profiles.orders.versions.1'];
        $config = self::config();
        $config['profiles']['orders']['versions'][1]['driver'] = 1;
        yield 'nonstring driver' => [$config, 'profiles.orders.versions.1.driver'];
        $config = self::config();
        $config['unexpected'] = true;
        yield 'unknown root field' => [$config, 'config.unexpected'];
        $config = self::config();
        $config['default'] = 'missing';
        yield 'missing default' => [$config, 'default'];
        $config = self::config();
        $config['profiles']['orders']['other'] = 1;
        yield 'unknown profile field' => [$config, 'profiles.orders.other'];
        $config = self::config();
        $config['profiles']['orders']['current'] = '1';
        yield 'string current' => [$config, 'profiles.orders.current'];
        $config = self::config();
        $config['profiles']['orders']['current'] = 2;
        yield 'missing current' => [$config, 'profiles.orders.current'];
        $config = self::config();
        $config['profiles']['orders']['versions'][1]['driver'] = 'unknown';
        yield 'unknown driver' => [$config, 'profiles.orders.versions.1.driver'];
        $config = self::config();
        $config['profiles']['orders']['versions'][1]['alphabet'] = 'abc';
        yield 'unknown driver field' => [$config, 'profiles.orders.versions.1.alphabet'];
        $config = self::config();
        $config['profiles']['projects']['prefix'] = 'ord';
        yield 'duplicate prefix' => [$config, 'profiles.projects.prefix'];
        $config = self::config();
        $config['profiles']['projects']['tag'] = 1;
        yield 'duplicate tag' => [$config, 'profiles.projects.tag'];
        $config = self::config();
        $config['profiles']['orders']['tag'] = '1';
        yield 'string tag' => [$config, 'profiles.orders.tag'];
        $config = self::config();
        $config['profiles']['orders']['prefix'] = "ord\n";
        yield 'prefix newline' => [$config, 'profiles.orders.prefix'];
        $config = self::config();
        $config['profiles']["name\n"] = $config['profiles']['orders'];
        yield 'name newline' => [$config, 'profiles.name'];
        $config = self::config();
        $config['profiles']['orders']['versions'][2] = ['driver' => 'serial-f1'];
        yield 'mixed families' => [$config, 'profiles.orders.versions.2.driver'];
        $config = self::config();
        $config['profiles']['tickets']['prefix'] = null;
        yield 'serial prefix forbidden' => [$config, 'profiles.tickets.prefix'];
        $config = self::config();
        $config['profiles']['coupons'] = $config['profiles']['tickets'];
        yield 'duplicate serial slot' => [$config, 'profiles.coupons.versions.1'];
        $config = self::config();
        $config['profiles']['tickets']['versions'][16] = ['driver' => 'serial-f1'];
        yield 'serial slot limit' => [$config, 'profiles.tickets.versions.16'];
        $config = self::config();
        $config['profiles']['orders']['versions'][256] = ['driver' => 'radix-f1'];
        yield 'URL version limit' => [$config, 'profiles.orders.versions.256'];
        $config = self::config();
        $config['profiles']['orders']['versions']['01'] = ['driver' => 'radix-f1'];
        yield 'noninteger version key' => [$config, 'profiles.orders.versions.01'];
        $config = self::config();
        $config['profiles']['orders']['versions'][2] = ['driver' => 'sqids'];
        yield 'explicit min length required' => [$config, 'profiles.orders.versions.2.min_length'];
        $config['profiles']['orders']['versions'][2]['min_length'] = 8;
        yield 'explicit blocklist required' => [$config, 'profiles.orders.versions.2.blocklist'];
        $config['profiles']['orders']['versions'][2]['blocklist'] = ['і'];
        yield 'ASCII blocklist' => [$config, 'profiles.orders.versions.2.blocklist.0'];
        $config['profiles']['orders']['versions'][2]['blocklist'] = [1 => 'word'];
        yield 'list blocklist' => [$config, 'profiles.orders.versions.2.blocklist'];
    }

    /** @return array<string, mixed> */
    private static function config(): array
    {
        return [
            'default' => 'orders',
            'profiles' => [
                'orders' => [
                    'prefix' => 'ord', 'tag' => 1, 'current' => 1,
                    'versions' => [1 => ['driver' => 'radix-f1']],
                ],
                'projects' => [
                    'prefix' => 'prj', 'tag' => 2, 'current' => 1,
                    'versions' => [1 => ['driver' => 'radix-f1']],
                ],
                'tickets' => ['current' => 1, 'versions' => [1 => ['driver' => 'serial-f1']]],
            ],
        ];
    }
}
