<?php

declare(strict_types=1);

namespace P5ych0\IdObfuscator\Tests;

use P5ych0\IdObfuscator\Checksum\CrockfordChecksum;
use P5ych0\IdObfuscator\Exception\MalformedCode;
use P5ych0\IdObfuscator\Format\SerialInput;
use P5ych0\IdObfuscator\Radix\Alphabet;
use P5ych0\IdObfuscator\Radix\RadixCodec;
use P5ych0\IdObfuscator\Registry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SerialTest extends TestCase
{
    public function test_all_37_checksum_symbols_and_single_substitutions(): void
    {
        $checksum = new CrockfordChecksum();
        $radix = RadixCodec::base32();
        for ($number = 0; $number < 37; ++$number) {
            $body = $radix->encodeFixed($number, 8);
            $check = CrockfordChecksum::ALPHABET[$number];
            self::assertSame($check, $checksum->calculate($body));
            for ($position = 0; $position < 8; ++$position) {
                foreach (str_split(Alphabet::BASE32) as $replacement) {
                    if ($replacement === $body[$position]) {
                        continue;
                    }
                    $changed = substr_replace($body, $replacement, $position, 1);
                    self::assertFalse($checksum->verify($changed, $check));
                }
            }
        }
    }

    public function test_omissions_and_distinct_adjacent_transpositions(): void
    {
        $codec = Registry::fromArray(['default' => 'tickets', 'profiles' => [
            'tickets' => ['current' => 1, 'versions' => [1 => ['driver' => 'serial-f1']]],
        ]])->profile();
        $code = $codec->encode(42);
        for ($position = 0; $position < strlen($code); ++$position) {
            self::assertNull($codec->tryDecode(substr_replace($code, '', $position, 1)));
        }
        $raw = str_replace('-', '', $code);
        for ($position = 0; $position < 7; ++$position) {
            if ($raw[$position] === $raw[$position + 1]) {
                continue;
            }
            $changed = $raw;
            [$changed[$position], $changed[$position + 1]] = [$changed[$position + 1], $changed[$position]];
            self::assertNull($codec->tryDecode(substr($changed, 0, 4).'-'.substr($changed, 4, 4).'-'.$changed[8]));
        }
    }

    public function test_normalization_is_explicit_and_preserves_check_symbols(): void
    {
        self::assertSame('25C9-YSQ0-H', SerialInput::normalize('25c9 ysqo h'));
        self::assertSame('1111-1111-U', SerialInput::normalize('iLlI iLlI u'));
        foreach (str_split('*~$=U') as $check) {
            self::assertSame('25C9-YSQ0-'.$check, SerialInput::normalize('25c9ysqo'.$check));
        }
    }

    public static function malformedInput(): iterable
    {
        foreach (["25c9\tysqo h", "25c9 ysqo h\n", "25c9\u{00a0}ysqo h", str_repeat(' ', 65), '25c9ysqohx'] as $input) {
            yield [$input];
        }
    }

    #[DataProvider('malformedInput')]
    public function test_normalization_rejects_other_whitespace_and_extra_bytes(string $input): void
    {
        $this->expectException(MalformedCode::class);
        SerialInput::normalize($input);
    }
}
