# Compact URL format

`short-url` restores the original compact integer algorithm with exact integer
arithmetic. It is available starting with `1.1.0-rc.2`.

## Configuration and domain

Configure an explicit ordered `alphabet`, positive `multiplier` and nonnegative
`offset`. The alphabet contains 2..64 unique URL-safe ASCII letters, digits,
underscores or hyphens. Defaults used in the README are:

- Alphabet: `CB1Aqayku37HspzE8olFgmxvjhdDw04962frcnbet5i` (43 symbols).
- Multiplier: `47`.
- Offset: `2341`.
- Maximum ID: `intdiv(PHP_INT_MAX - offset, multiplier)`, or
  `196241958230952626` with these settings on 64-bit PHP.

At least ID 1 must fit. Zero and negative IDs are not supported. A registry
profile has exactly one version, `1`, without prefix or tag. Multiple compact
profiles may coexist, but the code does not identify its profile. Route or trusted
application context selects it. Equal settings and IDs produce equal codes.

## Encoding

1. Calculate `number = id * multiplier + offset` within the signed integer range.
2. Start the alphabet position at zero. Read base-N digits least significant first.
3. Add each digit to the preceding position modulo the alphabet length, and emit
   the character at that position. Divide the remaining number with `intdiv()`.
4. Stop when no digits remain. There is no padding or fixed output length.

Default examples: ID 1 is `vrc`, 7 is `qvj`, 42 is `E09`, 43 is `Ffc`, and
the maximum ID is `txivotHmAc65`. These are case-sensitive values.

## Decoding and validation

Recover base-N digits from adjacent alphabet-position differences, then rebuild
the integer with overflow checks. Subtract the offset and require exact
divisibility by the multiplier and a positive ID. Re-encoding must reproduce the
input exactly. Empty input, unknown symbols, more than 63 symbols, redundant
most-significant zero digits, overflow and nonintegral IDs are rejected.

The reader never trims or normalizes case. Numeric text is not a fallback to a
database ID; it is accepted only if it is itself a canonical code for the chosen
alphabet and parameters. A successfully decoded ID does not prove that a record
exists or that the caller may access it.

## Compatibility and migration

Freeze all parameters once codes are issued. There is no marker to distinguish
new parameters from old ones, so changing them requires a separately selected
profile or URL route. Do not try successive decoders until one accepts a value.

The original implementation used floating-point division, which can lose integer
precision for large IDs. This implementation preserves the integer algorithm,
not erroneous historical outputs. For example, ID `191642537334986` encodes
exactly as `ic695ouf4q`. Existing applications should freeze their own issued-code
fixtures and verify them before migration. The old arbitrary length restriction
is not retained. No claim of cryptographic secrecy is made.

Frozen examples live in `tests/Fixtures/short-url-vectors.json`; the independent
Python verifier is `tests/Fixtures/verify-short-url-vectors.py` in source checkouts.
