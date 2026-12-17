# ID Obfuscator

**Keep integer database keys. Share stable, versioned public identifiers.**

`p5ych0/id-obfuscator` turns a positive integer into a public code and restores the
integer without a database lookup, network request or mapping table. Use it for
resource URLs, API identifiers and printed numbers while keeping existing primary
keys and foreign keys unchanged.

```text
Database ID 42  ->  ord_1_0498N2nk5qABTh  ->  Database ID 42
```

The same profile and version always produce the same code. Profiles distinguish
resource types; format versions let applications change future links while still
reading links already issued.

> A public ID identifies a record. It does not authorize access or make the ID a
> secret. Keep application permissions and tenant restrictions. Use signed or
> random tokens for invitations, password resets and bearer credentials.

[Choose a format](#choose-a-format) · [Quick start](#quick-start) ·
[Everyday operations](#everyday-operations) · [Printed numbers](#printed-numbers) ·
[Sqids](#optional-shorter-urls-with-sqids) · [Structured references](#structured-references) ·
[Errors](#handling-invalid-input) · [Development](#development)

## Why use it?

- **Keep the schema.** Integer primary keys, joins and existing database indexes stay intact.
- **Decode before querying.** A malformed code can be rejected without a database request.
- **Separate resource types.** An order code is rejected by a project profile.
- **Choose how people enter an ID.** Use strict URL codes or printed numbers with an explicit normalization step and checksum.
- **Change formats deliberately.** Readers can accept several immutable versions while one version writes new codes.
- **Stay framework-independent.** The core works in any PHP application. A separate `p5ych0/laravel-id-obfuscator` package supplies Eloquent and Artisan integration.

## Choose a format

These are the supplied example settings, not interchangeable spellings of one format:

| Need | API / driver | Example | Input domain | Optional dependency |
|---|---|---|---|---|
| Versioned resource URLs | `radix-f1` profile | `ord_1_0498N2nk5qABTh` for 42 | 1..PHP_INT_MAX | None |
| Shorter resource URLs | `sqids` profile | `ord_2_cYuiauwM` for 42 | 1..PHP_INT_MAX | Sqids, mbstring, GMP or BCMath |
| Numbers entered by people | `serial-f1` profile | `25C9-YSQ0-H` for 42 | 1..68719476735 | None |
| Plain integer conversion | `RadixCodec` | Base62 `g` for 42 | 0..PHP_INT_MAX | None |
| ID plus small metadata | `ReferenceCodec` implementations | UUIDv8 or 22-character Base64URL | Positive ID, tag, optional value, flags | None |

Radix conversion alone does not scramble the number. F1 changes numeric order but
makes no claim of cryptographic secrecy or resistance to enumeration. Serial
checksums detect typing mistakes, not deliberate modification.

## Installation

Requirements: **PHP 8.3+ on a 64-bit platform**. The standard URL, serial and
reference codecs need no third-party runtime package or optional extension.

After a stable release is published:

```sh
composer require p5ych0/id-obfuscator:^1.1
```

The current tree is an unpublished release candidate. For local candidate testing,
the consuming project must use the supplied local Composer repository metadata and
explicitly allow the candidate version. The package manifest contains no private
repository path, forced development stability or hardcoded release version.

## Quick start

Save this as `example.php` next to the consuming project's `vendor/` directory:

```php
<?php

declare(strict_types=1);

use P5ych0\IdObfuscator\Registry;

require __DIR__.'/vendor/autoload.php';

$config = [
    'default' => 'orders',
    'profiles' => [
        'orders' => [
            'prefix' => 'ord', 'tag' => 1, 'current' => 1,
            'versions' => [1 => ['driver' => 'radix-f1']],
        ],
        'projects' => [
            'prefix' => 'prj', 'tag' => 2, 'current' => 1,
            'versions' => [1 => ['driver' => 'radix-f1']],
        ],
        'tickets' => [
            'current' => 1,
            'versions' => [1 => ['driver' => 'serial-f1']],
        ],
    ],
];

$registry = Registry::fromArray($config);
$orders = $registry->profile();
$code = $orders->encode(42);

assert($code === 'ord_1_0498N2nk5qABTh');
assert($orders->decode($code) === 42);
assert($registry->profile('projects')->encode(7) === 'prj_1_08H8p0LWgFH868');
assert($orders->tryDecode('42') === null);
assert(!$registry->profile('projects')->isValid($code));
```

Run assertion-based examples with `php -d zend.assertions=1 example.php`.
`Registry::fromArray()` validates the entire configuration before returning a
registry. Profiles are immutable. Changing the original configuration array does
not change an existing registry.

Profile names identify application uses. URL prefixes and tags must be unique
within a registry. Serial profiles have no URL prefix; their version slots must
be unique across all serial profiles. Unknown fields are rejected rather than ignored.

## Everyday operations

### Decode one code, or inspect its version

Continue with the registry above:

```php
$id = $orders->decode('ord_1_0498N2nk5qABTh');
$optionalId = $orders->tryDecode('not-a-code');
$details = $orders->decodeDetailed('ord_1_0498N2nk5qABTh');

assert($id === 42);
assert($optionalId === null);
assert($details->profile === 'orders');
assert($details->version === 1 && $details->isCurrent);
```

`tryDecode()` catches only invalid-code errors. Missing dependencies, bad
configuration and generation failures remain visible. `isValid()` checks the
format; it does not check whether a record exists or is accessible.

### Process a list without losing order or duplicates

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

Use the `tickets` profile from the quick start:

```php
use P5ych0\IdObfuscator\Format\SerialInput;

$tickets = $registry->profile('tickets');
$number = $tickets->encode(42);

assert($number === '25C9-YSQ0-H');
assert($tickets->tryDecode('25c9 ysqo h') === null);
assert($tickets->decode(SerialInput::normalize('25c9 ysqo h')) === 42);
```

Strict decoding accepts only `XXXX-XXXX-C`. Manual normalization removes only
ASCII spaces and hyphens, uppercases letters and maps O to 0 and I/L to 1. Then
call `decode()` to validate the checksum and ID. Normalization is never automatic
for URL input. The final symbol can include `*`, `~`, `$`, `=` or `U`, so serial
numbers are not the URL format.

## Optional shorter URLs with Sqids

Install `sqids/sqids:~0.5.0`, mbstring and at least one of GMP or BCMath. The bridge
checks the installed version and extensions when the profile is built.

Add a reader version to the quick-start configuration while preserving version 1:

```php
$config['profiles']['orders']['versions'][2] = [
    'driver' => 'sqids', 'min_length' => 8, 'blocklist' => [],
];
$readers = Registry::fromArray($config);
assert($readers->profile()->decode('ord_2_cYuiauwM') === 42);
assert($readers->profile()->encode(42) === 'ord_1_0498N2nk5qABTh');

// Switch writers only after every application node accepts both versions.
$config['profiles']['orders']['current'] = 2;
$next = Registry::fromArray($config)->profile();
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

## Structured references

Use this separate API when an integration requires a UUID or the reference must
carry a small amount of metadata:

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
rollbacks and malformed references. The local test report belongs to the
monorepository; this README makes no claim that hosted CI or a production
application has been verified.

Public API changes follow SemVer. Any change to an issued code requires a new
**format version**, even if the Composer release is a patch. Old Laracrypt formats
and APIs are outside scope. See [the changelog](CHANGELOG.md) and [migration rules](MIGRATION.md).
