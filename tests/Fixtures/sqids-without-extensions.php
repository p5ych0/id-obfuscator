<?php

declare(strict_types=1);

use P5ych0\IdObfuscator\Bridge\Sqids\SqidsSequenceCodec;
use P5ych0\IdObfuscator\Exception\MissingDependency;
use P5ych0\IdObfuscator\Radix\RadixCodec;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

if (RadixCodec::base62()->decode('AzL8n0Y58m7') !== PHP_INT_MAX) {
    exit(1);
}

try {
    new SqidsSequenceCodec();
    exit(2);
} catch (MissingDependency) {
    echo "missing-dependency\n";
}
