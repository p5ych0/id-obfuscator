<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Tests;

use Composer\Autoload\ClassLoader;
use Composer\InstalledVersions;
use P5ych0\IdObfuscator\Bridge\Sqids\SqidsSequenceCodec;
use P5ych0\IdObfuscator\Driver\SqidsDriver;
use P5ych0\IdObfuscator\Exception\EncodingFailure;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Exception\InvalidValue;
use P5ych0\IdObfuscator\Exception\MalformedCode;
use P5ych0\IdObfuscator\Exception\MissingDependency;
use P5ych0\IdObfuscator\Exception\NonCanonicalCode;
use P5ych0\IdObfuscator\Exception\OutOfRange;
use P5ych0\IdObfuscator\Exception\WrongProfile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sqids\Sqids;

final class SqidsTest extends TestCase
{
    public function test_frozen_sequence_example_and_all_supported_lengths(): void
    {
        $codec = new SqidsSequenceCodec(minLength: 0, blocklist: []);
        self::assertSame('86Rf07', $codec->encode(1, 2, 3));
        self::assertSame([1, 2, 3], $codec->decode('86Rf07'));
        for ($length = 1; $length <= 8; ++$length) {
            $values = array_fill(0, $length, PHP_INT_MAX);
            self::assertSame($values, $codec->decode($codec->encode(...$values)));
        }
        self::assertSame([0], $codec->decode($codec->encode(0)));
    }

    public static function invalidValues(): iterable
    {
        yield [[]];
        yield [[-1]];
        yield [range(0, 8)];
    }

    #[DataProvider('invalidValues')]
    public function test_sequence_input_domain(array $values): void
    {
        $this->expectException(InvalidValue::class);
        (new SqidsSequenceCodec())->encode(...$values);
    }

    public static function malformedCodes(): iterable
    {
        foreach (['', 'A', ' ', "86Rf07\n", 'ø', str_repeat('A', 129)] as $code) {
            yield [$code];
        }
    }

    #[DataProvider('malformedCodes')]
    public function test_malformed_sequences(string $code): void
    {
        $this->expectException(MalformedCode::class);
        (new SqidsSequenceCodec())->decode($code);
    }

    public function test_overflow_is_rejected_before_math_backend_narrowing(): void
    {
        $this->expectException(OutOfRange::class);
        (new SqidsSequenceCodec())->decode(str_repeat('A', 100));
    }

    public function test_suffix_is_noncanonical(): void
    {
        $this->expectException(NonCanonicalCode::class);
        (new SqidsSequenceCodec(8))->decode('cYuiauwMA');
    }

    public function test_wrong_embedded_profile_precedes_canonicality(): void
    {
        $this->expectException(WrongProfile::class);
        (new SqidsDriver(2, 2, 8, []))->decode('cYuiauwMA');
    }

    public function test_url_requires_exactly_three_values(): void
    {
        $this->expectException(MalformedCode::class);
        (new SqidsDriver(1, 2, 8, []))->decode((new SqidsSequenceCodec(8))->encode(1, 2));
    }

    public function test_unsupported_installed_version_is_configuration_failure(): void
    {
        $original = InstalledVersions::getAllRawData()[0];
        $loaders = ClassLoader::getRegisteredLoaders();
        class_exists(SqidsSequenceCodec::class);
        class_exists(Sqids::class);
        class_exists(InvalidConfiguration::class);
        class_exists(MissingDependency::class);
        foreach ($loaders as $loader) {
            $loader->unregister();
        }
        $unsupported = $original;
        $unsupported['versions']['sqids/sqids']['version'] = '0.6.0.0';
        InstalledVersions::reload($unsupported);
        try {
            $this->expectException(InvalidConfiguration::class);
            new SqidsSequenceCodec();
        } finally {
            InstalledVersions::reload($original);
            foreach ($loaders as $loader) {
                $loader->register();
            }
        }
    }

    public function test_missing_composer_dependency_is_not_an_input_error(): void
    {
        $original = InstalledVersions::getAllRawData()[0];
        $loaders = ClassLoader::getRegisteredLoaders();
        class_exists(SqidsSequenceCodec::class);
        class_exists(Sqids::class);
        class_exists(InvalidConfiguration::class);
        class_exists(MissingDependency::class);
        foreach ($loaders as $loader) {
            $loader->unregister();
        }
        $missing = $original;
        unset($missing['versions']['sqids/sqids']);
        InstalledVersions::reload($missing);
        try {
            $this->expectException(MissingDependency::class);
            new SqidsSequenceCodec();
        } finally {
            InstalledVersions::reload($original);
            foreach ($loaders as $loader) {
                $loader->register();
            }
        }
    }

    public function test_exhausted_blocklist_remains_visible_during_generation(): void
    {
        $alphabet = str_split('abcdefghijklmnopqrstuvwxyz0123456789');
        $blocklist = [];
        foreach ($alphabet as $first) {
            foreach ($alphabet as $second) {
                $blocklist[] = $first . $second;
            }
        }
        $this->expectException(EncodingFailure::class);
        (new SqidsSequenceCodec(0, $blocklist))->encode(0);
    }

    public function test_missing_extensions_are_reported_at_construction(): void
    {
        $process = proc_open(
            [PHP_BINARY, '-n', __DIR__ . '/Fixtures/sqids-without-extensions.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $stderr . $stdout);
        self::assertSame("missing-dependency\n", $stdout);
    }

    public function test_upstream_can_decode_more_than_the_supported_sequence_limit(): void
    {
        $encoded = (new Sqids(SqidsSequenceCodec::ALPHABET, 0, []))->encode(range(0, 8));
        $this->expectException(MalformedCode::class);
        (new SqidsSequenceCodec())->decode($encoded);
    }
}
