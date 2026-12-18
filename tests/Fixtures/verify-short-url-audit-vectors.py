#!/usr/bin/env python3
"""Verify the new affine-boundary/overflow fixtures using arbitrary precision."""
import json
from pathlib import Path


def render(number, alphabet):
    digits = []
    while number:
        number, digit = divmod(number, len(alphabet))
        digits.append(digit)
    return "".join(alphabet[sum(digits[:index + 1]) % len(alphabet)]
                   for index in range(len(digits)))


def integer(code, alphabet):
    positions = [alphabet.index(char) for char in code]
    digits = [(position - previous) % len(alphabet)
              for position, previous in zip(positions, [0] + positions[:-1])]
    assert len(digits) == 1 or digits[-1] != 0
    return sum(digit * len(alphabet) ** index for index, digit in enumerate(digits))


fixture = json.loads(Path(__file__).with_name("short-url-audit-vectors.json").read_text())
maximum = int(fixture["php_int_max"])
count = 0
for configuration in fixture["configurations"]:
    alphabet = configuration["alphabet"]
    multiplier = int(configuration["multiplier"])
    offset = int(configuration["offset"])
    assert int(configuration["maximum_id"]) == (maximum - offset) // multiplier
    for row in configuration["vectors"]:
        value = int(row["id"])
        transformed = value * multiplier + offset
        assert 0 < transformed <= maximum
        assert render(transformed, alphabet) == row["code"], row
        assert integer(row["code"], alphabet) == transformed, row
        count += 1
for row in fixture["overflows"]:
    assert render(maximum + 1, row["alphabet"]) == row["code"], row
    assert integer(row["code"], row["alphabet"]) == maximum + 1, row
print(f"Verified {count} independent affine boundary and {len(fixture['overflows'])} overflow vectors.")
