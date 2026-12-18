<?php

declare(strict_types=1);

use P5ych0\IdObfuscator\Contracts\Reference;
use P5ych0\IdObfuscator\Reference\Base64UrlCodec;
use P5ych0\IdObfuscator\Reference\UuidV8Codec;
use P5ych0\IdObfuscator\Registry;

require __DIR__ . '/../vendor/autoload.php';

const RUNS = 5;

function median(array $times): float
{
    sort($times, SORT_NUMERIC);

    return round($times[intdiv(RUNS, 2)] / 1e6, 3);
}

function measure(array $values, Closure $encode, Closure $decode): array
{
    $encoding = $decoding = [];
    $peak = 0;
    for ($run = 0; $run <= RUNS; ++$run) {
        memory_reset_peak_usage();
        $start = hrtime(true);
        $codes = $encode($values);
        $middle = hrtime(true);
        $decoded = $decode($codes);
        $end = hrtime(true);
        $peak = max($peak, memory_get_peak_usage(true));

        foreach ($values as $index => $value) {
            $matches = $value instanceof Reference
                ? get_object_vars($decoded[$index]) === get_object_vars($value)
                : $decoded[$index] === $value;
            if (!$matches || count($values) !== count($decoded)) {
                throw new RuntimeException('Benchmark round trip failed.');
            }
        }
        $digest = hash('sha256', json_encode($codes, JSON_THROW_ON_ERROR));
        if ($run === 0) {
            $expected = $digest;
        } else {
            if ($digest !== $expected) {
                throw new RuntimeException('Benchmark codes changed between runs.');
            }
            $encoding[] = $middle - $start;
            $decoding[] = $end - $middle;
        }
        unset($codes, $decoded);
    }

    return [
        'count' => count($values),
        'encode_ms' => median($encoding),
        'decode_ms' => median($decoding),
        'peak_bytes' => $peak,
        'codes_sha256' => $expected,
    ];
}

$config = json_decode(
    file_get_contents(__DIR__ . '/../tests/Fixtures/vectors.json'),
    true,
    flags: JSON_THROW_ON_ERROR,
)['profile_config'];
$config['profiles']['printed'] = ['current' => 1, 'versions' => [1 => ['driver' => 'serial-a3d7']]];
$cases = [['orders', 1], ['orders', 2], ['tickets', 1], ['printed', 1]];
foreach (['feistel_letters' => true, 'feistel_digits' => false] as $name => $letters) {
    $settings = ['driver' => 'serial-feistel', 'key' => 0xDC1FA093, 'mask' => 0x3FFFF, 'letters' => $letters];
    $cases[] = [$name, 1, $settings];
}
$values = array_map(static fn (int $n): int => $n * 65537, range(1, 10000));
$results = [];
foreach ($cases as $case) {
    [$profile, $version] = $case;
    $settings = $config;
    if (isset($case[2])) {
        $settings['profiles'][$profile]['versions'] = [1 => $case[2]];
    }
    $settings['profiles'][$profile]['current'] = $version;
    $codec = Registry::fromArray($settings)->profile($profile);
    $results[] = [
        'profile' => $profile,
        'version' => $version,
        ...measure($values, $codec->encodeMany(...), $codec->decodeMany(...)),
    ];
}
$references = array_map(static fn (int $id): Reference => new Reference($id, tag: 1, value: 42), $values);
$referenceResults = [];
foreach (['uuid_v8' => new UuidV8Codec(), 'base64url' => new Base64UrlCodec()] as $format => $codec) {
    $referenceResults[] = [
        'format' => $format,
        ...measure(
            $references,
            static fn (array $items): array => array_map($codec->encode(...), $items),
            static fn (array $items): array => array_map($codec->decode(...), $items),
        ),
    ];
}
fwrite(STDOUT, json_encode([
    'php' => PHP_VERSION,
    'int_size' => PHP_INT_SIZE,
    'sqids_math' => extension_loaded('gmp') ? 'gmp' : 'bcmath',
    'dataset' => 'n * 65537, n = 1..10000',
    'warmups' => 1,
    'median_runs' => RUNS,
    'results' => $results,
    'reference_metadata' => ['tag' => 1, 'value' => 42, 'flags' => 0],
    'reference_results' => $referenceResults,
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
