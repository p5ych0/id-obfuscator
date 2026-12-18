<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Tests;

use P5ych0\IdObfuscator\Bridge\Sqids\SqidsSequenceCodec;
use P5ych0\IdObfuscator\Exception\EncodingFailure;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Exception\NonCanonicalCode;
use P5ych0\IdObfuscator\Registry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Sqids\Sqids;

final class SqidsBlocklistTest extends TestCase
{
    public static function lengths(): iterable
    {
        yield [0];
        yield [8];
        yield [64];
    }

    public static function blockedVariants(int $length, array $values): array
    {
        $upstream = new Sqids(SqidsSequenceCodec::ALPHABET, $length, []);
        $method = new ReflectionMethod($upstream, 'encodeNumbers');
        $codes = [];
        for ($attempt = 0; $attempt <= strlen(SqidsSequenceCodec::ALPHABET); ++$attempt) {
            $codes[] = $method->invoke($upstream, $values, $attempt);
        }

        return $codes;
    }

    #[DataProvider('lengths')]
    public function testBlockedSequenceIsInvalidInputInsteadOfAnEncodingFailure(int $length): void
    {
        $blocked = self::blockedVariants($length, [1, 2, 42]);
        $codec = new SqidsSequenceCodec($length, $blocked);
        $this->expectException(NonCanonicalCode::class);
        $codec->decode($blocked[0]);
    }

    #[DataProvider('lengths')]
    public function testBlockedProfileCodeIsRejectedByAllReaderMethods(int $length): void
    {
        $blocked = self::blockedVariants($length, [1, 2, 42]);
        $profile = Registry::fromArray(['default' => 'orders', 'profiles' => ['orders' => [
            'prefix' => 'ord', 'tag' => 1, 'current' => 2,
            'versions' => [2 => ['driver' => 'sqids', 'min_length' => $length, 'blocklist' => $blocked]],
        ]]])->profile();
        $code = 'ord_2_' . $blocked[0];
        self::assertNull($profile->tryDecode($code));
        self::assertFalse($profile->isValid($code));
        $this->expectException(NonCanonicalCode::class);
        $profile->decode($code);
    }

    public function testGenerationStillReportsExhaustedBlocklist(): void
    {
        $codec = new SqidsSequenceCodec(8, self::blockedVariants(8, [1, 2, 42]));
        $this->expectException(EncodingFailure::class);
        $codec->encode(1, 2, 42);
    }

    public function testUncompilableBlocklistFailsAtConstruction(): void
    {
        $this->expectException(InvalidConfiguration::class);
        new SqidsSequenceCodec(8, array_fill(0, 10000, 'example'));
    }

    public function testRuntimePatternFailureCannotDisableBlocklistFiltering(): void
    {
        $previousJit = ini_set('pcre.jit', '0');
        $code = (new SqidsSequenceCodec(8))->encode(1, 2, 42);
        $codec = new SqidsSequenceCodec(8, [$code]);
        $previous = ini_set('pcre.backtrack_limit', '0');
        try {
            $this->expectException(EncodingFailure::class);
            $codec->encode(1, 2, 42);
        } finally {
            ini_set('pcre.backtrack_limit', $previous);
            ini_set('pcre.jit', $previousJit);
        }
    }
}
