# Format migration and rollback

For versioned `radix-f1`, `sqids` and `serial-f1` profiles:

1. Add the new version and its dependencies to every reader while keeping the
   existing `current`. Never modify old prefix, tag, alphabet, blocklist, scope,
   minimum length or version settings. Freeze application vectors as fixtures.
2. Rebuild configuration caches and restart long-lived workers. Verify both
   versions resolve the same record with the same tenant scope and policy.
3. Only after all readers accept both versions, switch `current` to the new one.
   Track counts by profile/version without logging raw identifiers.
4. For rollback, restore the previous `current` and retain both readers and their
   dependencies. Deploying code that lacks a newly issued format breaks links.

Decoding does not redirect or rewrite signed URLs. Applications may construct a
new URL from `decodeDetailed()->id` only after checking access and signature.
Retire a reader only under the application's agreed link-expiration policy.
Never reuse a retired serial version slot.

Structured UUIDv8 references are available starting with release 1.1 as separate
codecs. They do not replace or reinterpret existing URL or serial profiles.
The `short-url` driver, introduced in RC2, restores the original integer shortener
algorithm, and `serial-feistel` restores its configurable numeric permutation.
Verify issued-code fixtures before migrating: floating-point defects and the
historical letter representation are not preserved. The old package API, AES,
SSL, serialized objects and UUIDPretender values remain outside scope.

## Unmarked compact and Feistel profiles

`short-url` and `serial-feistel` accept only fixed version `1`. Their text carries
no version marker, so the rollout above does not apply. Freeze the alphabet,
multiplier, offset, key, mask and mode of any issued format. If parameters must
change, use a separately selected profile/registry and explicit route or workflow
context. Keep the old context available for old links and printed documents.
Do not silently regenerate configuration from changed environment values or try
several decoders until a value happens to pass.

## SemVer

### Three-letter printed serials

The `serial-a3d7` driver, introduced in RC2, uses a separate profile with exactly one version,
`1`. Its `AAA 9999999` grammar carries neither a version marker nor a checksum.
It cannot share a profile with `serial-f1` or URL drivers. Keep the old profile
available explicitly if your application has issued its codes, and choose the
appropriate profile from application context. Do not reinterpret an existing
profile's version or try multiple decoders until one accepts an input.

This restores the requested visual layout, not the old Laracrypt encoding or its
position-specific letter mapping. Seven digits are fixed regardless of any old
Feistel mask. Its full specification is in [the serial format](docs/SERIAL-FORMAT.md).

### Versioning policy

Public API changes follow Composer SemVer. Parameter names are part of the API.
Any change that alters an issued identifier requires a new **format version**
or explicit context for an unmarked format, even when released as a Composer
patch. Updating a dependency must not rewrite
expected vectors. Formats are not encryption or proof of authorization.
