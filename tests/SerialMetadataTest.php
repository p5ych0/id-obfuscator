<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Tests;

use P5ych0\IdObfuscator\Exception\BatchFailure;
use P5ych0\IdObfuscator\Exception\ChecksumMismatch;
use P5ych0\IdObfuscator\Registry;
use PHPUnit\Framework\TestCase;

final class SerialMetadataTest extends TestCase
{
    public function testEverySlotDescribesDataAndCheckSymbols(): void
    {
        $registry = Registry::fromArray(['default' => 'tickets', 'profiles' => ['tickets' => [
            'current' => 2, 'versions' => [1 => ['driver' => 'serial-f1'], 2 => ['driver' => 'serial-f1']],
        ]]]);
        $description = $registry->describe('tickets');
        foreach ([$description, ...array_values($description['version_details'])] as $row) {
            self::assertSame('0123456789ABCDEFGHJKMNPQRSTVWXYZ', $row['alphabet']);
            self::assertSame('0123456789ABCDEFGHJKMNPQRSTVWXYZ*~$=U', $row['check_alphabet'] ?? null);
            self::assertTrue($row['checksum']);
            self::assertTrue($row['embedded_version']);
            self::assertSame('XXXX-XXXX-C', $row['format']);
            self::assertSame(1, $row['min_id']);
            self::assertSame(68719476735, $row['max_id']);
        }
    }

    public function testExtendedSymbolsAndHistoricalBatchFailure(): void
    {
        $config = ['default' => 'tickets', 'profiles' => ['tickets' => [
            'current' => 1, 'versions' => [1 => ['driver' => 'serial-f1'], 2 => ['driver' => 'serial-f1']],
        ]]];
        $original = Registry::fromArray($config)->profile();
        $config['profiles']['tickets']['current'] = 2;
        $reader = Registry::fromArray($config)->profile();
        $examples = [
            8 => '23AK-F0ST-$', 20 => '2T4Y-P5RJ-U', 36 => '3GHG-FCT7-*',
            39 => '3QRQ-V131-=', 110 => '3X6P-T5FD-~',
        ];
        foreach ($examples as $id => $code) {
            self::assertSame($code, $original->encode($id));
            self::assertSame($id, $original->decode($code));
            self::assertFalse($reader->decodeDetailed($code)->isCurrent);
            self::assertSame($id, $reader->decode($code));
            self::assertNull($reader->tryDecode(substr($code, 0, -1) . '0'));
        }
        try {
            $reader->decodeMany([$examples[8], $reader->encode(42), '23AK-F0ST-U']);
            self::fail('Bad checksum accepted.');
        } catch (BatchFailure $failure) {
            self::assertSame(2, $failure->index);
            self::assertInstanceOf(ChecksumMismatch::class, $failure->getPrevious());
        }
    }
}
