# Three-letter serial format: serial-a3d7

This format is available starting with `1.1.0-rc.2`.

## Text and domain

The canonical grammar is exactly `[A-Z]{3} [0-9]{7}`: three uppercase ASCII
letters, one ASCII space and seven decimal digits. Leading zeros are required.
The alphabet order is `ABCDEFGHIJKLMNOPQRSTUVWXYZ`. No case, whitespace or
lookalike normalization is performed.

There are `26³ × 10⁷ = 175760000000` distinct strings. All of them are used:
the accepted ID range is **1..175760000000**, inclusive. IDs outside it are
rejected, never truncated or reduced modulo the domain. A valid-looking typo
therefore denotes another ID; this format has no checksum.

## Exact integer mapping

Let `L = 17576`, `R = 10000000` and `N = L × R`. Subtract one from the positive
ID to obtain a rank in `0..N-1`. Split it into `left = intdiv(rank, R)` and
`right = rank % R`.

Perform eight rounds numbered 0 through 7. For an even round the input is
`right`; for an odd round it is `left`. Hash the ASCII string
`p5id/a3d7|1|{round}|{input}` with SHA-256. Numbers in that string use ordinary
decimal notation without leading zeros. Interpret the first four digest bytes
as an unsigned, big-endian 32-bit integer `h`.

- Even round: `left = (left + h % L) % L`.
- Odd round: `right = (right + h % R) % R`.

Convert the resulting `left` to three base-26 letters, with `A = 0` and leading
`A` characters. Append one space and the resulting `right` as seven decimal
digits. The maximum ID is not lexicographically the last string.

For decoding, parse both fields and reverse rounds 7 through 0. Recalculate the
same `h` using the unchanged opposite field, then subtract its reduced value
modulo the updated field's base, keeping the result nonnegative. Recombine the
rank as `left × R + right` and add one to recover the ID. Each round is invertible,
so the complete mapping is bijective without retries, cycle walking or collisions.
All arithmetic fits in signed 64-bit PHP integers.

## Profile identity and versioning

The grammar has no embedded profile identity or version. The registry permits
one `serial-a3d7` profile with exactly one immutable version, `1`, and no URL
prefix or tag. The same profile cannot mix other drivers. Callers select it
explicitly. A future incompatible encoding needs a distinguishable format or
separate, unambiguous application context; trying several decoders is not safe.

This deterministic permutation is obfuscation, not encryption or authentication.
It does not preserve old Laracrypt values, positional letter subsets or mask-based
lengths. The existing `serial-f1` driver retains its separate Crockford/checksum
contract.

## Fixed examples

| ID | Serial |
|---|---|
| 1 | `DBL 6518169` |
| 7 | `NHI 0075801` |
| 42 | `AXQ 2227521` |
| 175760000000 | `XSI 4500507` |

Source tests include independent Python-generated vectors, domain boundaries,
canonical parsing failures and deterministic permutation samples.
