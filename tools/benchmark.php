<?php

declare(strict_types=1);

use P5ych0\IdObfuscator\Contracts\Reference;
use P5ych0\IdObfuscator\Reference\Base64UrlCodec;
use P5ych0\IdObfuscator\Reference\UuidV8Codec;
use P5ych0\IdObfuscator\Registry;

require __DIR__.'/../vendor/autoload.php';

$config = json_decode(file_get_contents(__DIR__.'/../tests/Fixtures/vectors.json'), true, flags: JSON_THROW_ON_ERROR)['profile_config'];
$config['profiles']['printed'] = ['current' => 1, 'versions' => [1 => ['driver' => 'serial-a3d7']]];
$values = [];
for ($index = 1; $index <= 10000; ++$index) {
    $values[] = $index * 65537;
}
$results = [];
foreach ([['orders', 1], ['orders', 2], ['tickets', 1], ['printed', 1]] as [$profile, $version]) {
    $config['profiles'][$profile]['current'] = $version;
    $codec = Registry::fromArray($config)->profile($profile);
    memory_reset_peak_usage();
    $start = hrtime(true);
    $codes = $codec->encodeMany($values);
    $encoded = hrtime(true);
    if ($codec->decodeMany($codes) !== $values) {
        throw new RuntimeException('Benchmark round trip failed.');
    }
    $finished = hrtime(true);
    $results[] = [
        'profile' => $profile, 'version' => $version, 'count' => count($values),
        'encode_ms' => round(($encoded - $start) / 1e6, 3),
        'decode_ms' => round(($finished - $encoded) / 1e6, 3),
        'peak_bytes' => memory_get_peak_usage(true),
    ];
}
$references = array_map(static fn (int $id): Reference => new Reference($id, tag: 1, value: 42), $values);
$referenceResults = [];
foreach (['uuid_v8' => new UuidV8Codec(), 'base64url' => new Base64UrlCodec()] as $format => $codec) {
    memory_reset_peak_usage();
    $start = hrtime(true);
    $codes = array_map($codec->encode(...), $references);
    $encoded = hrtime(true);
    $decoded = array_map($codec->decode(...), $codes);
    $finished = hrtime(true);
    foreach ($decoded as $index => $reference) {
        if (get_object_vars($reference) !== get_object_vars($references[$index])) {
            throw new RuntimeException('Reference benchmark round trip failed.');
        }
    }
    $referenceResults[] = [
        'format' => $format, 'count' => count($references),
        'encode_ms' => round(($encoded - $start) / 1e6, 3),
        'decode_ms' => round(($finished - $encoded) / 1e6, 3),
        'peak_bytes' => memory_get_peak_usage(true),
    ];
}
fwrite(STDOUT, json_encode(['php' => PHP_VERSION, 'int_size' => PHP_INT_SIZE,
    'dataset' => 'n * 65537, n = 1..10000', 'results' => $results,
    'reference_metadata' => ['tag' => 1, 'value' => 42, 'flags' => 0],
    'reference_results' => $referenceResults], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n");
