# ID Obfuscator

[![Tests](https://github.com/p5ych0/id-obfuscator/actions/workflows/tests.yml/badge.svg)](https://github.com/p5ych0/id-obfuscator/actions/workflows/tests.yml)
[![Verified line coverage](https://img.shields.io/badge/verified_line_coverage-92.85%25-brightgreen)](#tests-and-coverage)
[![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4)](https://www.php.net/)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue)](LICENSE)

> **Warning. Some `short-url` codes look exactly like numeric IDs.** With the settings in this README, `"157"` decodes to order 458. If `/orders/157` used to open order 157, reusing that path for compact codes could open a different order. Keep existing numeric URLs and compact codes on separate paths when both are in use. Preserve case and leading zeros. The route determines the profile because `short-url` carries no type or version marker.

## Installation

[Packagist](https://packagist.org/packages/p5ych0/id-obfuscator) ·
[Laravel adapter](https://github.com/p5ych0/laravel-id-obfuscator)

Requirements: **PHP 8.3+ on a 64-bit platform**. The standard URL, serial and
reference codecs need no third-party runtime package or optional extension.

Install from Packagist. The constraint below accepts stable 1.1 and 1.2 releases.

```sh
composer require p5ych0/id-obfuscator:^1.1
```

No custom repository or prerelease stability setting is required. The package
manifest contains no private repository path or hardcoded release version.
All formats below are available since 1.1.0. Use 1.2 or later for the additional
serial diagnostics and typed Sqids matching failures.
Existing canonical RC1/RC2/RC3 outputs are preserved.

## Quick start

Use `short-url` for compact links when the route identifies the resource. Some
codes contain only digits. Give them a separate path if numeric links already
exist. Choose `radix-f1` when a copied code needs a resource prefix and version.

Save this as `example.php` next to your project's `vendor/` directory.

```php
<?php

declare(strict_types=1);

use P5ych0\IdObfuscator\Registry;

require __DIR__ . '/vendor/autoload.php';

$shortUrl = [
    'driver' => 'short-url',
    'alphabet' => 'CB1Aqayku37HspzE8olFgmxvjhdDw04962frcnbet5i',
    'multiplier' => 47,
    'offset' => 2341,
];
$config = [
    'default' => 'orders',
    'profiles' => ['orders' => ['current' => 1, 'versions' => [1 => $shortUrl]]],
];
$registry = Registry::fromArray($config);
$orders = $registry->profile();
$code = $orders->encode(42);

assert($code === 'E09');
assert($orders->decode($code) === 42);
assert($orders->tryDecode('42') === null);
assert($orders->encode(1) === 'vrc');
```

Run `php -d zend.assertions=1 example.php`. For a separate printed-number
workflow, see [printed numbers](#printed-numbers).

## Overview

**Keep integer database keys. Share compact or versioned public identifiers.**

`p5ych0/id-obfuscator` turns a positive integer into a public code and restores the
integer without a database lookup, network request or mapping table. Use it for
resource URLs, API identifiers and printed numbers while keeping existing primary
keys and foreign keys unchanged.

```text
Database ID 42  ->  E09  ->  Database ID 42
```

The same immutable settings always produce the same code. Compact URLs omit
type/version markers; the application selects their profile. Optional versioned
formats carry those markers for applications that need multiple readers.

> A public ID identifies a record. It does not authorize access or make the ID a
> secret. Keep application permissions and tenant restrictions. Use signed or
> random tokens for invitations, password resets and bearer credentials.

[Choose a format](#choose-a-format) · [Quick start](#quick-start) ·
[Everyday operations](#everyday-operations) · [Printed numbers](#printed-numbers) ·
[Sqids](#optional-versioned-urls-with-sqids) · [Structured references](#structured-references) ·
[Errors](#handling-invalid-input) · [Development](#development)

## Why use it?

- **Keep the schema.** Integer primary keys, joins and existing database indexes stay intact.
- **Decode before querying.** A malformed code can be rejected without a database request.
- **Choose URL length.** Use compact codes with explicit route context, or versioned codes that distinguish resource types themselves.
- **Choose a printed format.** Use configurable Feistel serials, or a checksummed serial with explicit input normalization.
- **Change formats deliberately.** Readers can accept several immutable versions while one version writes new codes.
- **Stay framework-independent.** The core works in any PHP application. A separate `p5ych0/laravel-id-obfuscator` package supplies Eloquent and Artisan integration.

## Choose a format

These are the supplied example settings, not interchangeable spellings of one format:

| Need | API / driver | Example | Input domain | Optional dependency |
|---|---|---|---|---|
| Original compact URLs | `short-url` profile | `E09` for 42; `vrc` for 1 | 1..196241958230952626 with defaults | None |
| Versioned resource URLs | `radix-f1` profile | `ord_1_0498N2nk5qABTh` for 42 | 1..PHP_INT_MAX | None |
| Shorter versioned URLs | `sqids` profile | `ord_2_cYuiauwM` for 42 | 1..PHP_INT_MAX | Sqids, mbstring, GMP or BCMath |
| Configurable printed serials | `serial-feistel` profile | `DAP 3146072` for 42 with defaults | Mask- and layout-dependent; default 1..68719476735 | None |
| Optional fixed three-letter layout | `serial-a3d7` profile | `AXQ 2227521` for 42 | 1..175760000000 | None |
| Printed numbers with a checksum | `serial-f1` profile | `25C9-YSQ0-H` for 42 | 1..68719476735 | None |
| Plain integer conversion | `RadixCodec` | Base62 `g` for 42 | 0..PHP_INT_MAX | None |
| ID plus small metadata | `ReferenceCodec` implementations | UUIDv8 or 22-character Base64URL | Positive ID, tag, optional value, flags | None |

Radix conversion alone does not scramble the number. F1 changes numeric order but
makes no claim of cryptographic secrecy or resistance to enumeration. Serial
checksums detect typing mistakes, not deliberate modification.

### Which would I choose in a real application?

The examples below use the exact settings in this README. Changing an alphabet,
tag, key or other format parameter can change the output.

| Real situation | Choose | What the user sees | Why this fits |
|---|---|---|---|
| A customer opens order 42 from an SMS | `short-url` | `/orders/E09` | A small link; the `/orders/` route tells the application which profile to use |
| A support tool receives codes copied from several resource types | `radix-f1` | `ord_1_0498N2nk5qABTh` | The `ord` prefix and version identify the expected reader; no optional dependencies |
| An API already uses versioned IDs but wants shorter codes | `sqids` | `ord_2_cYuiauwM` | Keep the profile/version envelope, with the optional Sqids dependency and a deliberate reader rollout |
| A repair shop prints job numbers on paper receipts | `serial-feistel` | Job 42: `DAP 3146072` with the additional profile settings | Explicit key and mask; also supports shorter two-letter and six-digit layouts |
| Several warehouses share an agreed Feistel key and number range | `serial-feistel`, `letters: true` | Item 42: `DAP 3146072` | Every participant freezes the same key, mask and printed widths |
| An internal catalog explicitly wants a fixed mapping without a key | `serial-a3d7` | Item 42: `AXQ 2227521` | Uses all 175760000000 three-letter/seven-digit strings; the same ID has the same code in every installation |
| A machine interface accepts decimal digits only | `serial-feistel`, `letters: false` | Item 42: `20433146072` | Fixed-width decimal text; preserve leading zeros instead of treating it as another integer |
| A customer reads a warranty number to support by phone | `serial-f1` | `25C9-YSQ0-H` | The final checksum helps detect entry mistakes; explicit normalization accepts a manually typed `25c9 ysqo h` |
| An internal export needs a compact representation of a counter | `RadixCodec` | Counter 42: Base62 `g` | Simple reversible base conversion; no profile, scrambling or type marker |
| A saved report identifies tenant 1, report 2 and revision 3 | `SqidsSequenceCodec` | `86Rf07` | One code for `[1, 2, 3]`; the application defines each position and enforces access |
| A partner accepts UUID fields and needs a source tag plus small metadata | `UuidV8Codec` | `1018185f-6430-8c93-acee-01fffffff403` | Carries ID 42, tag 1, value -12 and flags 3 in a UUIDv8 representation |
| The same reference travels in a compact JSON field | `Base64UrlCodec` | `EBgYX2QwjJOs7gH____0Aw` | The same reference bytes as the UUID, in 22 URL-safe characters |

For the first release of a web application, start with `short-url` when route
context is sufficient. Choose `radix-f1` when copied codes must carry their own
type/version markers. For printed documents, choose the required layout first,
then decide whether you need configurable Feistel parameters or a checksum.
The two three-letter formats look alike but produce different values; never
guess their decoder from appearance.

## Additional profiles

Continue the quick start with separate profiles for projects and printed tickets.

```php
$config['profiles']['projects'] = ['current' => 1, 'versions' => [1 => $shortUrl]];
$config['profiles']['tickets'] = [
    'current' => 1,
    'versions' => [1 => [
        'driver' => 'serial-feistel',
        'key' => 0xDC1FA093,
        'mask' => 0x3FFFF,
        'letters' => true,
    ]],
];
$registry = Registry::fromArray($config);
assert($registry->profile('projects')->encode(7) === 'qvj');
```

`Registry::fromArray()` validates the entire configuration before returning a
registry. Profiles are immutable. Changing the original configuration array does
not change an existing registry.

Compact profiles have one fixed version `1`, no prefix or tag, and never mix
other drivers. A compact code carries no model identity: the same settings and
ID produce the same code in different profiles. Select a profile from the route
or trusted application context. Versioned URL prefixes and tags must be unique
within a registry. Serial profiles have no URL prefix. Crockford serial slots
must be unique; each of `serial-feistel` and `serial-a3d7` has one fixed version
and may appear in one profile per registry. Unknown fields are rejected rather than ignored.

The compact alphabet accepts 2..64 unique URL-safe ASCII characters; its order
matters. The multiplier must be positive and the offset nonnegative. The maximum
ID is `intdiv(PHP_INT_MAX - offset, multiplier)`; encoding never overflows or
silently uses floating point. Code length grows with the ID and chosen base.
Freeze all three settings after issuing codes. See the
[compact format contract](docs/SHORT-URL-FORMAT.md) for exact parsing and the
historical floating-point limitation.

Within one immutable configuration, distinct supported IDs have distinct codes.
There is no checksum: a typo can decode successfully to another ID (`E09` is 42,
while `t09` is 59 with these settings). Changing the offset to 2388 makes `E09`
decode to 41. Keep exact case and choose the decoder from trusted context;
`tryDecode()` cannot detect a valid code supplied by mistake. See
[uniqueness and decoding mistakes](docs/SHORT-URL-FORMAT.md#uniqueness-and-decoding-mistakes)
for the proof, rejected inputs and cross-configuration limits.

## Everyday operations

### Decode one code, or inspect its version

Continue with the registry above:

```php
$id = $orders->decode('E09');
$optionalId = $orders->tryDecode('not-a-code');
$details = $orders->decodeDetailed('E09');

assert($id === 42);
assert($optionalId === null);
assert($details->profile === 'orders');
assert($details->version === 1 && $details->isCurrent);
```

`tryDecode()` catches only invalid-code errors. Missing dependencies, bad
configuration and write failures remain visible. See [Sqids blocklist limits](#sqids-blocklist-limits) for failures during canonical reading. `isValid()` checks the
format; it does not check whether a record exists or is accessible.

### Process a list without losing order or duplicates

For an invoice export, encode the order IDs in the same order as the rows. A
repeated order remains repeated; this is a conversion operation, not a query:

```php
$codes = $orders->encodeMany([42, 43, 42]);
$ids = $orders->decodeMany($codes);

assert($ids === [42, 43, 42]);
assert($orders->encodeMany([]) === []);
```

Batch methods accept lists, not associative arrays. The first failure throws
`BatchFailure` with a zero-based `index` and the underlying exception; no partial
result is returned.

### Convert an integer without a public-ID profile

```php
use P5ych0\IdObfuscator\Radix\Alphabet;
use P5ych0\IdObfuscator\Radix\RadixCodec;

assert(RadixCodec::base32()->encode(42) === '1A');
assert(RadixCodec::base58()->encode(42) === 'j');
assert(RadixCodec::base62()->encode(42) === 'g');

$binary = new RadixCodec(Alphabet::fromString('01'));
assert($binary->decode($binary->encode(42)) === 42);
```

Custom alphabets contain 2..64 unique ASCII letters, digits, `_` or `-`. Order is
part of the format. Minimal radix decoding rejects leading zero digits and integer
overflow. `encodeFixed()` and `decodeFixed()` provide explicitly fixed-width fields.
A custom alphabet does not modify the fixed alphabets of configured profile drivers.

## Printed numbers

Use the `tickets` profile from [additional profiles](#additional-profiles) when a repair receipt, warehouse
label or document needs a number controlled by your own Feistel settings:

```php
$tickets = $registry->profile('tickets');
$number = $tickets->encode(42);

assert($number === 'DAP 3146072');
assert($tickets->decode($number) === 42);
assert($registry->describe('tickets')['max_id'] === 68719476735);
```

The default layout has three uppercase Latin letters, one ASCII space and seven
zero-padded digits. Choose the key, mask and layout before issuing any numbers,
then keep them unchanged. The core requires an explicit mask; it never silently
shrinks a configured domain to make a number fit.

### Choose two or three letters and six or seven digits

All four layouts are included in 1.1.0. RC2 used only the default layout.
The table uses key `0xDC1FA093` and the largest supported mask that fits each
layout. Smaller valid masks reduce the allowed ID range.

| Real situation | Layout | ID 42 | Text capacity | Largest fitting mask | Maximum positive ID |
|---|---|---|---:|---|---:|
| A small service counter needs a compact receipt reference | `AA 999999` | `IF 475096` | 676000000 | `0x3FFF` (14 bits) | 268435455 |
| A warehouse label reserves two letters and a longer number | `AA 9999999` | `CI 5836012` | 6760000000 | `0xFFFF` (16 bits) | 4294967295 |
| A document template reserves three letters and six digits | `AAA 999999` | `KJA 787919` | 17576000000 | `0x1FFFF` (17 bits) | 17179869183 |
| A larger registry keeps the default printed layout | `AAA 9999999` | `DAP 3146072` | 175760000000 | `0x3FFFF` (18 bits) | 68719476735 |

Text capacity counts all possible strings; the Feistel mask determines the
actual supported IDs. With `b` mask bits, IDs are `1..2^(2b)-1`. The full
permutation domain must fit the selected layout, including the reserved zero
input. An oversized mask is rejected during registry construction, before any
ID is encoded. Formatting never truncates a result or reduces it modulo the
text capacity.

For a **new, separately selected** small-receipt workflow:

```php
$smallReceiptRegistry = Registry::fromArray([
    'default' => 'small_receipts',
    'profiles' => ['small_receipts' => [
        'current' => 1,
        'versions' => [1 => [
            'driver' => 'serial-feistel',
            'key' => 0xDC1FA093,
            'mask' => 0x3FFF,
            'letters' => true,
            'letter_count' => 2,
            'digit_count' => 6,
        ]],
    ]],
]);
$smallReceipts = $smallReceiptRegistry->profile();
assert($smallReceipts->encode(42) === 'IF 475096');
assert($smallReceipts->decode('IF 475096') === 42);
assert($smallReceiptRegistry->describe('small_receipts')['max_id'] === 268435455);
```

`letter_count` defaults to `3`; `digit_count` defaults to `7`. Both must be
integers with one of the supported values. Leading zeros are significant and
always preserved. Parsing accepts exactly the configured widths and one ASCII
space: no case folding, trimming, Unicode lookalikes or automatic repairs.
There is no checksum or embedded configuration marker. Use one immutable version
`1` and one `serial-feistel` profile per registry, selected by trusted application
context. Never try several decoders until one accepts an input.

### Use decimal text for a numeric-only interface

A separate fresh profile can use the same permutation with decimal output:

```php
$numericSettings = $config['profiles']['tickets']['versions'][1];
$numericSettings['letters'] = false;
$numericTickets = Registry::fromArray([
    'default' => 'numeric_tickets',
    'profiles' => ['numeric_tickets' => [
        'current' => 1, 'versions' => [1 => $numericSettings],
    ]],
])->profile();
assert($numericTickets->encode(42) === '20433146072');
assert($numericTickets->decode('20433146072') === 42);
```

Keep this result as text so leading zeros survive. Numeric mode permits masks of
2..31 bits and derives its decimal width from the mask. The optional printed
counts are validated but do not change numeric output or its domain. Changing
mode on an already-issued profile is not a migration procedure.

### Why different IDs do not collide

For one immutable configuration, the Feistel rounds form a reversible permutation
of the binary domain. Fixed-width base-26 letters and decimal digits uniquely
represent each permitted output rank. Composing these two one-to-one mappings
cannot assign the same serial to different supported IDs. The capacity check is
essential: taking a remainder or discarding characters to force a fit would lose
that property.

The source tests check independent vectors for every layout, exhaustive small
binary domains, every supported mask width, boundary keys, and deterministic
large-domain samples. These checks exercise the implementation; they do not
exhaustively enumerate the largest domains. The structural guarantee applies
**within one fixed configuration**. Different keys or configurations may assign
the same printed text to different IDs. There is no cryptographic secrecy or
access-control guarantee, and a syntactically valid typo may identify another ID.
See the [Feistel format contract](docs/FEISTEL-FORMAT.md).

### Optional fixed layout without a key

`serial-a3d7` remains available for applications that deliberately want the fixed
three-letter/seven-digit mapping and its complete text capacity:

```php
$fixedRegistry = Registry::fromArray([
    'default' => 'fixed_catalog',
    'profiles' => ['fixed_catalog' => [
        'current' => 1,
        'versions' => [1 => ['driver' => 'serial-a3d7']],
    ]],
]);
$fixedCatalog = $fixedRegistry->profile();
assert($fixedCatalog->encode(42) === 'AXQ 2227521');
assert($fixedCatalog->decode('AXQ 2227521') === 42);
assert($fixedRegistry->describe('fixed_catalog')['max_id'] === 175760000000);
```

This driver has a fixed algorithm and no configurable key: the same ID produces
the same number in every installation. It uses all `26³ × 10⁷` strings exactly
once for positive IDs, with no checksum or embedded version marker. It is a
separate algorithm from `serial-feistel`, despite the matching default layout.
Keep existing readers for numbers already issued with either driver; do not
reinterpret them. Its contract is [the fixed serial format](docs/SERIAL-FORMAT.md).

### Optional checksummed serials

The separate `serial-f1` driver remains available when detecting typing errors
matters more than the three-letter layout:

```php
use P5ych0\IdObfuscator\Format\SerialInput;

$checkedTickets = Registry::fromArray([
    'default' => 'checked_tickets',
    'profiles' => ['checked_tickets' => [
        'current' => 1,
        'versions' => [1 => ['driver' => 'serial-f1']],
    ]],
])->profile();

assert($checkedTickets->encode(8) === '23AK-F0ST-$');
assert($checkedTickets->encode(42) === '25C9-YSQ0-H');
assert($checkedTickets->tryDecode('25c9 ysqo h') === null);
assert($checkedTickets->decode(SerialInput::normalize('25c9 ysqo h')) === 42);
```

In `XXXX-XXXX-C`, the eight `X` positions carry Base32 data including the
version. The final `C` is a single check symbol from the 37-character check
alphabet. For example, in `23AK-F0ST-$` for ID 8, `$` is the check symbol.
The updated core describes these sets separately as `alphabet` and
`check_alphabet` at the top level and in each `version_details` entry.

Strict decoding accepts only `XXXX-XXXX-C`. Manual normalization removes only
ASCII spaces and hyphens, uppercases letters and maps O to 0 and I/L to 1. Then
call `decode()` to validate the checksum and ID. Normalization is never automatic
for URL input. The final symbol can include `*`, `~`, `$`, `=` or `U`, so serial
numbers are not the URL format. `SerialInput` applies only to `serial-f1`;
it does not normalize three-letter serials.

## Optional versioned URLs with Sqids

Install `sqids/sqids:~0.5.0`, mbstring and at least one of GMP or BCMath. The bridge
checks the installed version and extensions when the profile is built.

This is a separate versioned profile, not a reader added to a compact profile:

```php
$versionedConfig = ['default' => 'orders', 'profiles' => ['orders' => [
    'prefix' => 'ord', 'tag' => 1, 'current' => 1,
    'versions' => [
        1 => ['driver' => 'radix-f1'],
        2 => ['driver' => 'sqids', 'min_length' => 8, 'blocklist' => []],
    ],
]]];
$readers = Registry::fromArray($versionedConfig);
assert($readers->profile()->decode('ord_2_cYuiauwM') === 42);
assert($readers->profile()->encode(42) === 'ord_1_0498N2nk5qABTh');

// Switch writers only after every application node accepts both versions.
$versionedConfig['profiles']['orders']['current'] = 2;
$next = Registry::fromArray($versionedConfig)->profile();
assert($next->encode(42) === 'ord_2_cYuiauwM');
assert(!$next->decodeDetailed('ord_1_0498N2nk5qABTh')->isCurrent);
```

Keep the previous reader during rollback. Never edit an existing version's
alphabet, scope, tag, minimum length or blocklist. See [migration and rollback](MIGRATION.md).

For a single code representing several numbers, the separate
`Bridge\Sqids\SqidsSequenceCodec` accepts 1..8 nonnegative integers:

```php
use P5ych0\IdObfuscator\Bridge\Sqids\SqidsSequenceCodec;

$sequence = new SqidsSequenceCodec(minLength: 0, blocklist: []);
assert($sequence->encode(1, 2, 3) === '86Rf07');
assert($sequence->decode('86Rf07') === [1, 2, 3]);
```

This is distinct from `encodeMany()`, which returns one independent code per ID.

### Sqids blocklist limits

A blocklist can prevent Sqids from generating a code for some otherwise supported
integers. Keep it unchanged after issuing codes. Generation reports
`EncodingFailure` when every candidate is blocked or pattern matching fails;
reading a code that cannot be reproduced canonically reports `NonCanonicalCode`,
so profile `tryDecode()` returns `null`. A blocklist that exceeds PCRE compilation
limits is rejected during construction as `InvalidConfiguration`. Filtering is
never silently disabled by a pattern failure.

For diagnosis use `decode()` and catch `NonCanonicalCode`. If `getPrevious()`
returns an `EncodingFailure`, inspect its own `getPrevious()`. In the updated
core, an internal `P5ych0\IdObfuscator\Bridge\Sqids\BlocklistMatchFailure` carries the PCRE error
number in `getCode()`. Exhausted candidates retain the upstream
`InvalidArgumentException`. A plain canonical mismatch has no encoding cause.
`tryDecode()` discards this distinction. Keep codes and patterns out of logs.
Changing the outer exception would require a future major release.

## Structured references

Use this separate API when an integration requires a UUID or the reference must
carry a small amount of metadata:

For example, an inventory integration can define tag `1` as its warehouse-item
type, store an adjustment of `-12` in `value`, and interpret flags `3` as two
application-defined bits. The package transports these fields; the receiving
application defines their meaning. This is a deterministic reference, not a
randomly generated UUID.

```php
use P5ych0\IdObfuscator\Contracts\Reference;
use P5ych0\IdObfuscator\Reference\Base64UrlCodec;
use P5ych0\IdObfuscator\Reference\UuidV8Codec;

$reference = new Reference(id: 42, tag: 1, value: -12, flags: 3);
$uuid = (new UuidV8Codec())->encode($reference);
$compact = (new Base64UrlCodec())->encode($reference);
$restored = (new UuidV8Codec())->decode($uuid);

assert($uuid === '1018185f-6430-8c93-acee-01fffffff403');
assert($compact === 'EBgYX2QwjJOs7gH____0Aw');
assert($restored->id === 42 && $restored->value === -12);
```

Tag is 1..255, flags are 0..255 and value is null or a signed 32-bit integer.
Null and zero remain distinct. Both text forms encode the same sixteen bytes.
Decoding is strict: lowercase UUID, unpadded canonical Base64URL, valid service
and reserved bits. Metadata is readable and unauthenticated. Changing metadata
changes the reference; keep it fixed for permanent resource identifiers.

References do not use `Registry` profiles and do not select models. The
[wire-format contract](docs/REFERENCE-FORMAT.md) describes fields and rejection rules.

## Handling invalid input

```php
use P5ych0\IdObfuscator\Exception\BatchFailure;
use P5ych0\IdObfuscator\Exception\InvalidCode;

try {
    $orders->decode('not-a-code');
} catch (InvalidCode $error) {
    // Return the application's generic invalid-identifier response.
}

try {
    $orders->decodeMany([$orders->encode(42), 'not-a-code']);
} catch (BatchFailure $error) {
    assert($error->index === 1);
    assert($error->getPrevious() instanceof InvalidCode);
}
```

| Error family | Meaning |
|---|---|
| `InvalidCode` subclasses | Invalid grammar, wrong profile/version, checksum, range or canonicality |
| `InvalidValue` | Unsupported value supplied for encoding |
| `InvalidConfiguration`, `UnknownProfile`, `MissingDependency` | Configuration or environment problem |
| `EncodingFailure` | A configured encoder could not produce a code |
| `BatchFailure` | First failed list item, preserving its underlying exception |

Do not convert configuration failures into ordinary invalid-input responses.
For JSON boundaries, keep BIGINT values as decimal strings when passing them to
runtimes whose number type cannot represent every 64-bit integer exactly.

## Development

Development requires a **source checkout**. Distribution archives contain runtime
code and user documentation; they intentionally omit tests, tools, caches and locks.
From a source checkout of this package, run Composer and PHP in your development
container:

```sh
composer install
composer test
composer analyse
composer benchmark
php -n tools/no-dependencies.php
```

In the monorepository, the root Docker Compose service supplies the development
runtime. Its workspace Composer wrapper prepares local dependency overrides
without adding private paths to published manifests.

Source fixtures are self-contained. Tests cover fixed vectors, exact BIGINT
arithmetic, 100,000 seeded F1 samples per width, all checksum symbols, version
rollbacks and malformed references. The local verification below covers this
1.2.0 source. Production application behavior requires its own integration checks.

### Tests and coverage

Measured locally for **1.2.0** on **2026-12-18**, with PHP 8.5.13, PCOV 1.0.12 and PHPUnit 11.5.58:

| Metric | Result |
|---|---|
| PHPUnit tests | 887 passing |
| Assertions | 5,122,988 |
| Line coverage | 92.85% (714/769) |
| Coverage scope | All 56 PHP source files in `src/`; no vendor or test files |

These measurements include the stable-release audit, independent collision and
integer-boundary checks, and Sqids blocklist failure regressions.
The coverage badge records this measured source snapshot; the Tests badge shows
live public CI status for the repository's current revision.
PCOV measures line coverage, not branch or path coverage.

In the monorepository, run the optional coverage container:

```sh
docker compose --profile coverage run --build --rm php-coverage
```

Reports are written to `build/coverage/id-obfuscator/`: HTML, Clover, JUnit and
text. The coverage workflow publishes the same report formats as artifacts
retained for 14 days and adds a test/coverage run summary. Open the Tests badge
to inspect the exact commit and results of a hosted run.

Public API changes follow SemVer. Never change the interpretation of an issued
code: versioned formats need a new reader version; unmarked formats need a
separately selected profile or route. The original compact algorithm and numeric
Feistel permutation are available with explicit settings, but the old Laracrypt
API and its floating-point defects are not preserved. See [the changelog](CHANGELOG.md)
and [migration rules](MIGRATION.md).
