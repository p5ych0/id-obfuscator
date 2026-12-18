# Configurable Feistel serial format

`serial-feistel` exposes the original configurable integer Feistel permutation
through an immutable registry profile. RC2 introduced three-letter/seven-digit
and numeric output. RC3 adds two or
three letters and six or seven digits. Existing RC2 default outputs are unchanged.
The driver is distinct from the fixed F1 URL and Crockford algorithms.

## Parameters

| Parameter | Accepted values | Default or example |
|---|---|---|
| `key` | Required integer from `(mask + 1) / 2` through `0xFFFFFFFF` | Example `0xDC1FA093` |
| `mask` | Required integer with 2..31 consecutive low one bits; the full domain must fit letter mode | Example `0x3FFFF` |
| `letters` | Required boolean selecting printed letters or numeric text | Example `true` |
| `letter_count` | Optional integer `2` or `3`, available since RC3 | Default `3` |
| `digit_count` | Optional integer `6` or `7`, available since RC3 | Default `7` |

Printed counts are validated in both modes. They affect only letter mode; numeric
mode derives its width and limit from the mask. The core requires an explicit
mask and never silently adjusts a supplied configuration to fit the text.

## Exact capacities and ID limits

For a mask with `b` bits, the permutation domain is `0..2^(2b)-1`, and supported
public IDs are `1..2^(2b)-1`. With `L` letters and `D` digits, text capacity is
`26^L × 10^D`. Letter mode requires the **entire** binary domain to fit:

`2^(2b) <= 26^L × 10^D`

The largest allowed masks for the four layouts are:

| Layout | Text capacity | Largest fitting mask | Maximum positive ID | Default-key ID 42 |
|---|---:|---|---:|---|
| `AA 999999` | 676000000 | `0x3FFF` (14 bits) | 268435455 | `IF 475096` |
| `AA 9999999` | 6760000000 | `0xFFFF` (16 bits) | 4294967295 | `CI 5836012` |
| `AAA 999999` | 17576000000 | `0x1FFFF` (17 bits) | 17179869183 | `KJA 787919` |
| `AAA 9999999` | 175760000000 | `0x3FFFF` (18 bits) | 68719476735 | `DAP 3146072` |

The examples use key `0xDC1FA093`. Smaller valid masks reduce the ID limit. An
oversized mask is rejected while constructing the configuration, even if a
particular small ID would happen to produce text that fits. The formatter never
truncates characters or reduces the final rank modulo text capacity.

The zero input is reserved, and its permuted text is rejected as a public ID.
Other ranks, including zero itself when produced from a positive ID, remain
valid. Unused strings above the configured binary domain are rejected. Text
capacity therefore differs from the count of supported positive IDs.

Numeric mode accepts up to 31 mask bits and supports at most
`4611686018427387903`. Parameter bounds keep every operation within exact signed
64-bit arithmetic; the implementation never relies on floating-point conversion.

## Text representations

In letter mode, divide the permuted rank by `10^D`. Encode the quotient as exactly
`L` base-26 uppercase Latin letters, with `AA` or `AAA` representing zero. Encode
the remainder as exactly `D` decimal digits. Join them with one ASCII space and
preserve leading zeros. This conversion is one-to-one across the text domain.

In numeric mode, represent the permuted rank in decimal, padded to the decimal
width of the maximum ID. With the default key and 18-bit mask, ID 42 is
`20433146072` (11 characters). Printed count options do not change this result.
Keep it as text so leading zeros survive.

Parsing is strict: no case folding, trimming, Unicode lookalikes, repaired spaces
or alternate widths. Neither representation has a checksum, embedded version or
configuration marker. A correctly shaped typo may identify a different valid ID.

## Collision guarantee and test evidence

For one fixed key and mask, the original round-key schedule derives 2, 4 or 8
rounds. Each round keeps one half and XORs the other with a function of that
unchanged half; applying the same operation restores it. Swapping halves is also
reversible. Reversing the round order therefore gives an inverse for every value
in the binary domain. This property does not require the round function itself
to be invertible.

The fixed-width formatter uniquely represents each permitted rank. Since the
full permutation domain fits the text domain, composing the permutation and
formatter is injective: two different supported IDs cannot produce the same
serial **under the same immutable configuration**. Different keys or profiles
may reuse the same text for different IDs; they are not globally disjoint.

Source tests supplement this structural argument with independent vectors,
exhaustive small-domain checks, every supported mask width and key boundary,
deterministic large-domain uniqueness/round-trip samples, decimal/letter
transitions, strict parsing and overflow rejection. They do not exhaustively
enumerate the largest domains and do not establish cryptographic secrecy.
This remains reversible obfuscation, not encryption or authorization.

Source checkouts contain the original `tests/Fixtures/feistel-vectors.json` and
its independent verifier. The additional width fixtures are
`tests/Fixtures/feistel-layout-vectors.json` and
`tests/Fixtures/verify-feistel-layout-vectors.py`; the latter uses Python integer
arithmetic independently of PHP. Collision and parsing checks live in
`tests/FeistelCollisionTest.php` and `tests/FeistelLayoutTest.php`.

## Choosing and migrating a profile

Use `serial-feistel` for printed identifiers controlled by explicit application
settings. The optional `serial-a3d7` driver uses a different fixed permutation,
no configurable key and all `175760000000` three-letter/seven-digit combinations.
It shares a formatter, not the Feistel mapping; identical visual layouts cannot
identify the correct decoder.

Only one `serial-feistel` profile is allowed per registry, with fixed version `1`.
It cannot mix drivers or add another reader version. Keep key, mask, mode and both
printed counts immutable after issuing numbers. A change needs an explicitly
selected profile/registry and document or workflow context. Keep the old context
for issued numbers; never try successive decoders until one accepts an input.

The numeric permutation retains the original algorithm for supported parameters.
The printed base-26 layout deliberately differs from the historical
position-specific letter representation. No old package API compatibility is
promised. See [migration and rollback](../MIGRATION.md).
