"""Independent big-integer reference for configurable Feistel serial layouts.

Run without arguments to verify the frozen fixture. This file does not import PHP
or its original reference helper. XOR rounds and fixed-width text are separately
invertible; the formatter never reduces the permuted rank modulo its capacity.
"""
import json
from pathlib import Path


def keys_for(key, bits):
    mask = (1 << bits) - 1
    chunks = []
    cursor = key
    while cursor:
        chunks += [cursor & mask, ~(cursor & mask)]
        cursor //= 1 << bits
        if cursor:
            chunks += [cursor, ~cursor]
    count = min(8, max(2, (len(chunks) // 4) * 4))
    return chunks[:count]


def transform(value, key, bits, inverse=False):
    base = 1 << bits
    mask = base - 1
    rounds = keys_for(key, bits)
    if inverse:
        rounds.reverse()
    left, right = divmod(value, base)
    for index, round_key in enumerate(rounds):
        if index:
            left, right = right, left
        squared = (left ^ round_key) ** 2
        high, low = divmod(squared, base)
        right = (right ^ high ^ low) & mask
    return left * base + right


def format_rank(rank, letters, digits):
    assert 0 <= rank < 26 ** letters * 10 ** digits
    prefix, suffix = divmod(rank, 10 ** digits)
    text = ""
    for _ in range(letters):
        prefix, digit = divmod(prefix, 26)
        text = chr(65 + digit) + text
    assert prefix == 0
    return text + " " + str(suffix).zfill(digits)


def parse_rank(code, letters, digits):
    assert len(code) == letters + 1 + digits and code[letters] == " "
    prefix = 0
    for char in code[:letters]:
        assert "A" <= char <= "Z"
        prefix = prefix * 26 + ord(char) - 65
    suffix = code[letters + 1:]
    assert all("0" <= char <= "9" for char in suffix)
    return prefix * 10 ** digits + int(suffix)


if __name__ == "__main__":
    fixture = json.loads(Path(__file__).with_name("feistel-layout-vectors.json").read_text())
    for row in fixture["vectors"]:
        key, mask, value = (int(row[name]) for name in ("key", "mask", "id"))
        bits = mask.bit_length()
        rank = transform(value, key, bits)
        assert str(rank) == row["rank"], row
        assert format_rank(rank, row["letter_count"], row["digit_count"]) == row["code"], row
        assert parse_rank(row["code"], row["letter_count"], row["digit_count"]) == rank, row
        assert transform(rank, key, bits, True) == value, row
    print(f"Verified {len(fixture['vectors'])} independent Feistel layout vectors.")
