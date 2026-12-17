# Changelog

## 1.1.0 - Unreleased

- Add the readonly Reference value object and ReferenceCodec contract.
- Add exact UUIDv8 and Base64URL codecs with the shared 122-bit payload.
- Preserve null versus zero, signed metadata, full positive BIGINT IDs and byte equality.
- Reject malformed service/reserved bits, out-of-range fields and noncanonical pad bits.
- Add frozen reference vectors and independent boundary/negative/property checks.
- Preserve all 1.0 formats; no additional runtime dependency or legacy compatibility.

## 1.0.0 - Unreleased

- Independent contracts, typed errors, immutable profiles and atomic registry.
- Exact Base32/Base58/Base62, 36/63-bit F1, versioned radix and optional Sqids URLs.
- Printed serial numbers, Crockford checksums and explicit manual normalization.
- Batch encoding/decoding and self-contained compatibility fixtures.
- PHPUnit, PHPStan, isolated Docker execution and multi-version CI configuration.

