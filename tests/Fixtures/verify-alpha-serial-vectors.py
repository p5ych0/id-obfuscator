#!/usr/bin/env python3
"""Independent integer-only reference for the frozen serial-a3d7 vectors."""

import hashlib
import json
import pathlib
import sys

LETTERS = 26 ** 3
DIGITS = 10 ** 7
CAPACITY = LETTERS * DIGITS


def permute(number, reverse=False):
    assert 0 <= number < CAPACITY
    left, right = divmod(number, DIGITS)
    rounds = range(7, -1, -1) if reverse else range(8)
    for round_number in rounds:
        value = right if round_number % 2 == 0 else left
        message = f"p5id/a3d7|1|{round_number}|{value}".encode("ascii")
        digest = int.from_bytes(hashlib.sha256(message).digest()[:4], "big")
        modulus = LETTERS if round_number % 2 == 0 else DIGITS
        delta = digest % modulus
        if reverse:
            delta = -delta
        if round_number % 2 == 0:
            left = (left + delta) % modulus
        else:
            right = (right + delta) % modulus
    return left * DIGITS + right


def format_rank(number):
    left, right = divmod(number, DIGITS)
    letters = ""
    for _ in range(3):
        left, digit = divmod(left, 26)
        letters = chr(65 + digit) + letters
    assert left == 0
    return f"{letters} {right:07d}"


def reference():
    identifiers = [
        1, 2, 7, 26, 27, 42, 43, 676, 677, 17575, 17576, 17577,
        9999999, 10000000, 10000001, 68719476735, 68719476736,
        CAPACITY - 1, CAPACITY,
    ]
    output_ranks = [
        0, 1, DIGITS - 1, DIGITS, 26 * DIGITS - 1, 26 * DIGITS,
        676 * DIGITS - 1, 676 * DIGITS, (LETTERS - 1) * DIGITS,
        CAPACITY - 2, CAPACITY - 1,
    ]
    vectors = []
    for identifier in identifiers:
        rank = permute(identifier - 1)
        assert permute(rank, reverse=True) + 1 == identifier
        vectors.append({"id": str(identifier), "serial": format_rank(rank)})
    boundaries = []
    for rank in output_ranks:
        identifier = permute(rank, reverse=True) + 1
        assert permute(identifier - 1) == rank
        boundaries.append({"id": str(identifier), "serial": format_rank(rank)})
    return {
        "format": "serial-a3d7",
        "capacity": str(CAPACITY),
        "vectors": vectors,
        "output_boundaries": boundaries,
    }


if sys.argv[1:] == ["--print"]:
    print(json.dumps(reference(), indent=4))
elif len(sys.argv) == 1:
    fixture = pathlib.Path(__file__).with_name("alpha-serial-vectors.json")
    assert json.loads(fixture.read_text()) == reference(), "Frozen vectors differ"
    print("Independent serial-a3d7 reference matches all frozen vectors.")
else:
    raise SystemExit("Usage: verify-alpha-serial-vectors.py [--print]")
