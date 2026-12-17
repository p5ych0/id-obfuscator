#!/usr/bin/env python3
"""Independent integer reference; verifies but never rewrites frozen fixtures."""

import json
from pathlib import Path


def encode(value, alphabet, multiplier, offset):
    value = value * multiplier + offset
    digits = []
    while value:
        value, digit = divmod(value, len(alphabet))
        digits.append(digit)
    positions = []
    previous = 0
    for digit in digits:
        previous = (previous + digit) % len(alphabet)
        positions.append(alphabet[previous])
    return "".join(positions)


def decode(code, alphabet, multiplier, offset):
    previous = 0
    value = 0
    for power, char in enumerate(code):
        current = alphabet.index(char)
        digit = (current - previous) % len(alphabet)
        value += digit * len(alphabet) ** power
        previous = current
    quotient, remainder = divmod(value - offset, multiplier)
    assert remainder == 0 and quotient > 0
    return quotient


fixture = json.loads(Path(__file__).with_name("short-url-vectors.json").read_text())
count = 0
for config in fixture["configurations"]:
    alphabet = config["alphabet"]
    multiplier = int(config["multiplier"])
    offset = int(config["offset"])
    maximum = (int(fixture["php_int_max"]) - offset) // multiplier
    assert maximum == int(config["maximum_id"])
    for vector in config["vectors"]:
        value = int(vector["id"])
        assert 1 <= value <= maximum
        assert encode(value, alphabet, multiplier, offset) == vector["code"]
        assert decode(vector["code"], alphabet, multiplier, offset) == value
        count += 1
print(f"Independent short URL reference: {count} frozen vectors verified.")
