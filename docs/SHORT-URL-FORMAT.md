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

## Uniqueness and decoding mistakes

For one unchanged valid configuration, two different supported IDs cannot produce
the same code. This is an exact property of the format, not a probability estimate:

1. A positive multiplier makes `id * multiplier + offset` injective. The declared
   maximum prevents integer overflow; no reduction modulo a fixed domain occurs.
2. Every positive integer has one minimal base-N digit sequence.
3. Cumulative alphabet positions are reversible: adjacent position differences
   recover every original digit. The alphabet contains no duplicate symbols.
4. Decoding rejects redundant most-significant zero digits and requires an exact
   re-encoding, so alternate spellings cannot alias an accepted ID.

The multiplier does not need to be prime or coprime with the alphabet length.
These guarantees depend on retaining the exact, case-sensitive code and selecting
the same alphabet, multiplier and offset used to issue it.

Successful decoding does **not** establish that the intended code or configuration
was supplied. There is no checksum, embedded profile/version or authentication:

| Situation | Concrete result | Application handling |
|---|---|---|
| One-character typing error with default settings | `E09` is ID 42, but `t09` is a valid code for ID 59 | A valid result can identify another record; use confirmation or a checksummed format where manual entry matters |
| A different offset is selected | `E09` is ID 42 with offset 2341, but ID 41 with offset 2388, keeping the default alphabet and multiplier 47 | Freeze settings and select the decoder from trusted route/application context |
| A URL is lowercased | `DbF` is ID 905, while `dbf` is ID 1496 with default settings | Preserve exact case in URLs, storage and comparisons |
| Different models share settings and ID 42 | Both produce `E09` | The route supplies the model; the code is not globally unique across models or databases |
| Redundant last symbol | `E099` is rejected rather than treated as `E09` | Keep the original text; do not strip or normalize symbols |
| Malformed input | Whitespace, foreign symbols, overflow or a nonintegral decoded ID is rejected | `decode()` throws an `InvalidCode` subtype; `tryDecode()` returns `null` |

Not every substitution, insertion, deletion or case change is rejected: some
modified strings are other canonical codes. Divisibility is a format check, not a
checksum. Do not use lowercased URLs, case-insensitive storage comparisons or
successive decoder guesses to resolve a code. A numeric-looking string may also
be a valid code for a configured alphabet; it is never a fallback raw database ID.
Laravel bindings and existence validation cannot detect an accepted typo that
selects another existing, accessible record. Keep model/tenant scopes and policies;
use a checksum to help detect typing errors and signed or random tokens when
authenticity or secrecy is required.

The audit tests independently enumerate small code spaces, check canonical
uniqueness, exercise all supported alphabet sizes and integer boundaries, and
retain explicit accepted-typo and wrong-configuration regressions. Large integer
domains are sampled, not exhaustively enumerated; the injectivity argument above
is what establishes uniqueness throughout each supported domain.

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
