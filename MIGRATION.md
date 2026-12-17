# Format migration and rollback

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
Compatibility with the old
codebase is outside scope: these packages do not read old Shortener, Serial,
AES, SSL, serialized objects or UUIDPretender values.

## SemVer

Public API changes follow Composer SemVer. Parameter names are part of the API.
Any change that alters an issued identifier requires a new **format version**,
even when released as a Composer patch. Updating a dependency must not rewrite
expected vectors. Formats are not encryption or proof of authorization.
