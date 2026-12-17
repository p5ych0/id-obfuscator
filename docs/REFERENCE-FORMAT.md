# Structured reference format 1

Core package 1.1 introduces `Contracts\Reference`, `Contracts\ReferenceCodec`,
`Reference\UuidV8Codec` and `Reference\Base64UrlCodec`. These are separate from
single-ID profiles. Existing radix, Sqids and serial vectors do not change.

The readonly value object exposes `id`, `tag`, `value` and `flags`. The codecs
validate values on encode. Constructor parameter names support named arguments.
Decode returns the complete value object; callers decide which tags are meaningful
for their application. A tag does not select an Eloquent model automatically.

## Fields and byte order

The custom payload has 122 bits, read from most significant to least significant:

| Payload bit offset | Width | Meaning |
|---|---|---|
| 0 | 4 | Structure version 1 |
| 4 | 8 | Tag, 1..255 |
| 12 | 1 | Presence of metadata value |
| 13 | 5 | Reserved zeros |
| 18 | 64 | F1 of the positive ID, width 63, scope `ref.{tag}.1`; high bit zero |
| 82 | 32 | Signed value in network-order two's complement; zero bits for null |
| 114 | 8 | Flags, 0..255 |

ID is in 1..PHP_INT_MAX. Value is null or -2147483648..2147483647. Zero with
presence 1 is distinct from null with presence 0. No unsigned 64-bit integer is
converted into a PHP integer; the permuted ID's high bit is checked before reading
the lower 63 bits. No GMP, BCMath, OpenSSL, UUID or framework dependency is needed.

The UUID wire form takes the first 48 payload bits, inserts version `1000`, takes
12 more, inserts variant `10`, then appends the remaining 62. The result is sixteen
bytes. UUID output uses lowercase hexadecimal groups 8-4-4-4-12. Base64URL output
encodes those same bytes without padding and has exactly 22 ASCII characters.

The outer UUID version/variant follow [RFC 9562 section 5.8](https://www.rfc-editor.org/rfc/rfc9562.html#section-5.8).
The custom field allocation above belongs to this package. URL-safe encoding and
canonical pad bits follow [RFC 4648 sections 3.5 and 5](https://www.rfc-editor.org/rfc/rfc4648.html#section-5).

## Strict decoding

No trimming, case folding, URN prefixes, braces, whitespace or Base64 padding is
accepted. Both codecs verify exact re-encoding. Base64 aliases that decode to the
same bytes but have nonzero unused bits are rejected.

| Condition | Exception |
|---|---|
| Invalid encode field range | InvalidValue |
| Invalid text grammar/length, UUID service bits, reserved bits, absent value with nonzero data | MalformedCode |
| Unknown structure version | UnsupportedVersion |
| Zero tag, high ID field bit, decoded ID zero | OutOfRange |
| Noncanonical re-encoding, including unused Base64 pad bits | NonCanonicalCode |

Decoding exceptions derive from InvalidCode. Neither codec adds profile selection,
legacy autodetection or a numeric fallback. The integer-only batch and tryDecode
contracts do not apply to ReferenceCodec.

Metadata is readable and unauthenticated. Changing it changes the reference, and
a valid reference does not prove access rights. Keep metadata fixed for permanent
resource identifiers and apply authorization after decoding.

## Source verification

`tests/Fixtures/reference-vectors.json` in a source checkout contains the seven
unchanged reference examples supplied with the specification. ReferenceVectorTest
checks both representations and byte equality, 1024 deterministic references,
all tags/flags and independent permutation-field boundaries. ReferenceValidationTest
checks invalid arguments, all reserved bits, service bits, null combinations,
zero/out-of-range IDs, text grammar and all fifteen noncanonical last-character
aliases for a fixed Base64URL value. The php -n and clean Composer consumer checks
also exercise the new codecs without optional extensions.
