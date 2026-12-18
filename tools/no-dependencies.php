<?php

declare(strict_types=1);

use P5ych0\IdObfuscator\Exception\MissingDependency;
use P5ych0\IdObfuscator\Reference\Base64UrlCodec;
use P5ych0\IdObfuscator\Reference\UuidV8Codec;
use P5ych0\IdObfuscator\Registry;

spl_autoload_register(static function (string $class): void {
    $prefix = 'P5ych0\\IdObfuscator\\';
    if (str_starts_with($class, $prefix)) {
        require __DIR__.'/../src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
    }
});
$config = ['default' => 'orders', 'profiles' => ['orders' => [
    'prefix' => 'ord', 'tag' => 1, 'current' => 1,
    'versions' => [1 => ['driver' => 'radix-f1']],
]]];
$codec = Registry::fromArray($config)->profile();
if ($codec->encode(42) !== 'ord_1_0498N2nk5qABTh' || $codec->decode($codec->encode(PHP_INT_MAX)) !== PHP_INT_MAX) {
    throw new RuntimeException('Dependency-free round trip failed.');
}
$references = json_decode(file_get_contents(__DIR__.'/../tests/Fixtures/reference-vectors.json'), true, flags: JSON_THROW_ON_ERROR);
foreach (['uuid' => new UuidV8Codec(), 'base64url' => new Base64UrlCodec()] as $format => $referenceCodec) {
    foreach ($references['uuid_v8'] as $vector) {
        $reference = $referenceCodec->decode($vector[$format]);
        if ((string) $reference->id !== $vector['id'] || $reference->tag !== $vector['tag']
            || $reference->value !== $vector['value'] || $reference->flags !== $vector['flags']
            || $referenceCodec->encode($reference) !== $vector[$format]) {
            throw new RuntimeException('Dependency-free reference vector failed.');
        }
    }
}
$config['profiles']['orders']['versions'][2] = ['driver' => 'sqids', 'min_length' => 8, 'blocklist' => []];
$serial = Registry::fromArray(['default' => 'tickets', 'profiles' => ['tickets' => [
    'current' => 1, 'versions' => [1 => ['driver' => 'serial-a3d7']],
]]])->profile();
if ($serial->encode(42) !== 'AXQ 2227521'
    || $serial->decode($serial->encode(175760000000)) !== 175760000000) {
    throw new RuntimeException('Dependency-free three-letter serial failed.');
}
foreach ([
    ['driver' => 'short-url', 'alphabet' => 'CB1Aqayku37HspzE8olFgmxvjhdDw04962frcnbet5i',
        'multiplier' => 47, 'offset' => 2341],
    ['driver' => 'serial-feistel', 'key' => 0xDC1FA093, 'mask' => 0x3FFFF, 'letters' => true],
    ['driver' => 'serial-feistel', 'key' => 0xDC1FA093, 'mask' => 0x3FFF, 'letters' => true,
        'letter_count' => 2, 'digit_count' => 6],
    ['driver' => 'serial-feistel', 'key' => 0xDC1FA093, 'mask' => 0xFFFF, 'letters' => true,
        'letter_count' => 2, 'digit_count' => 7],
    ['driver' => 'serial-feistel', 'key' => 0xDC1FA093, 'mask' => 0x1FFFF, 'letters' => true,
        'letter_count' => 3, 'digit_count' => 6],
] as $index => $definition) {
    $registry = Registry::fromArray(['default' => 'sample', 'profiles' => ['sample' => [
        'current' => 1, 'versions' => [1 => $definition],
    ]]]);
    $profile = $registry->profile();
    $maximum = $registry->describe('sample')['max_id'];
    if ($profile->encode(42) !== ['E09', 'DAP 3146072', 'IF 475096', 'CI 5836012', 'KJA 787919'][$index]
        || $profile->decode($profile->encode($maximum)) !== $maximum) {
        throw new RuntimeException('Dependency-free configurable format failed.');
    }
}
try {
    Registry::fromArray($config);
    throw new RuntimeException('Missing Sqids was accepted.');
} catch (MissingDependency) {
    fwrite(STDOUT, "Dependency-free core and missing-dependency checks passed.\n");
}
