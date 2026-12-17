"""Independent integer reference for the configurable Feistel wire format."""

import json
from pathlib import Path


def permute(value, key, mask, inverse=False):
    bits = mask.bit_length()
    keys = []
    remaining = key
    while remaining:
        keys.extend([remaining & mask, ~(remaining & mask)])
        remaining >>= bits
        if remaining:
            keys.extend([remaining, ~remaining])
    rounds = min(8, max(2, len(keys) // 4 * 4))
    if inverse:
        keys = list(reversed(keys[:rounds]))
    left, right = value >> bits, value & mask
    for step in range(rounds):
        if step:
            left, right = right, left
        square = (left ^ keys[step]) ** 2
        right = (right ^ ((square >> bits) ^ (square & mask))) & mask
    return (left << bits) | right


def encode(value, key, mask, letters):
    number = permute(value, key, mask)
    if not letters:
        return str(number).zfill(len(str((mask + 1) ** 2 - 1)))
    prefix, digits = divmod(number, 10_000_000)
    alphabet = "ABCDEFGHIJKLMNOPQRSTUVWXYZ"
    return (alphabet[prefix // 676] + alphabet[prefix // 26 % 26]
            + alphabet[prefix % 26] + f" {digits:07d}")


if __name__ == "__main__":
    fixture = json.loads(Path(__file__).with_name("feistel-vectors.json").read_text())
    for row in fixture["vectors"]:
        value, key, mask = (int(row[name]) for name in ("id", "key", "mask"))
        expected = encode(value, key, mask, row["letters"])
        assert expected == row["code"], row
        assert permute(permute(value, key, mask), key, mask, True) == value, row
    print(f"Verified {len(fixture['vectors'])} independent configurable Feistel vectors.")
