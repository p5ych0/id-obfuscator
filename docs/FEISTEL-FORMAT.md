# Configurable Feistel serial format

`serial-feistel` exposes the original configurable integer Feistel permutation
through an immutable registry profile. It is available starting with
`1.1.0-rc.2` and is distinct from the fixed F1 URL and Crockford algorithms.

## Parameters and capacity

All three parameters are required in registry configuration:

| Parameter | Accepted values | README example |
|---|---|---|
| `key` | Integer from `(mask + 1) / 2` through `0xFFFFFFFF` | `0xDC1FA093` |
| `mask` | Integer with 2..31 consecutive low one bits | `0x3FFFF` (18 bits) |
| `letters` | Boolean; letter mode permits at most 18 mask bits | `true` |

For a mask with `b` bits, IDs are `1..2^(2b)-1`. The default maximum is
`68719476735`; numeric mode with a 31-bit mask permits `4611686018427387903`.
The zero permutation input is reserved and its encoded value is not a public ID.
Parameter bounds keep every operation within exact signed 64-bit arithmetic.

The original round-key schedule derives 2, 4 or 8 rounds from the supplied key.
Forward and inverse use the same mask-bounded square-and-XOR round function.
The executable definition is `ConfigurableFeistelPermutation`; independent frozen
vectors verify the original numeric permutation. This is reversible obfuscation,
not encryption or an authorization mechanism.

## Text representations

With `letters: true`, divide the permuted number by `10000000`. Encode the
quotient as three base-26 uppercase Latin letters (`AAA` represents zero) and
the remainder as exactly seven decimal digits, with one ASCII space between them.
Default ID 42 is `DAP 3146072`.

With `letters: false`, represent the permuted number in decimal, padded to the
decimal width of the maximum ID. Default ID 42 is `20433146072` (11 characters).
Keep this value as text so leading zeros are preserved.

Parsing is strict: no case folding, whitespace repair, trimming or alternate
widths. Letter-shaped values outside the configured mask domain are rejected.
Neither representation has a checksum, embedded version or profile marker.

## Choosing and migrating a profile

Use this driver when applications must share explicit Feistel settings. Use
`serial-a3d7` instead when the requirement is the visual layout with its full
`175760000000` capacity and no configurable key. These drivers share a formatter,
not a permutation; the same ID produces different serials.

Only one `serial-feistel` profile is allowed per registry, with fixed version `1`.
It cannot mix drivers or add another reader version. Keep key, mask and mode
immutable after issuing numbers. A change needs explicit application context
for a separate profile/registry; never infer the format from the letters alone.

The numeric permutation retains the original algorithm for supported parameters.
The seven-digit letter layout intentionally differs from the historical
eight-digit and position-specific letter representation. No old API compatibility
is promised. Fixtures are in `tests/Fixtures/feistel-vectors.json` with an
independent Python verifier in source checkouts.
