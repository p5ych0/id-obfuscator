# Changelog

## 1.2.0 - 2026-12-18

- Clarify numeric-looking compact links, installation and migration. Update Composer metadata.
- Include the check alphabet, layout, checksum and embedded slot in `serial-f1` diagnostics.
- Preserve the PCRE runtime error as a typed cause of Sqids encoding failures.
- Avoid duplicate canonical re-encoding for `radix-f1`, `serial-f1` and Sqids.
  Preserve the full compact and configurable Feistel checks.
- Separate URL envelope parsing and reference payload checks from ID restoration.
- Measure median round-trip timings, including both configurable Feistel output modes.

## 1.1.0 - 2026-12-18

- Publish the first stable release, preserving canonical outputs from all candidates.
- Reject Sqids input with no canonical blocklist-compatible encoding as an invalid
  code; keep generation failures explicit and nullable readers predictable.
- Reject blocklists that cannot compile and fail safely on runtime PCRE errors.
- Re-audit format inverses, canonical parsing, BIGINT bounds and frozen vectors;
  update the measured test and coverage results.


## 1.1.0-rc.3

- Document compact-code uniqueness, accepted typing mistakes and wrong-configuration
  decoding; retain strict canonical parsing and immutable issued-code settings.
- Expand independent short-URL collision, malformed-input and integer-boundary tests.

- Make configurable Feistel the primary printed-number example; retain the fixed
  `serial-a3d7` mapping as an explicit optional format.
- Add optional `letter_count` (2 or 3) and `digit_count` (6 or 7) to Feistel profiles.
- Reject masks whose entire permutation domain cannot fit the chosen text layout,
  preserving exact output rather than truncating or reducing it modulo capacity.
- Preserve existing RC2 default serials, numeric output and frozen format vectors.
- Add independent layout vectors, exhaustive small-domain collision checks,
  large-domain samples, key/mask boundaries and strict formatter regressions.
- Document configuration-scoped uniqueness and explicit migration between layouts.

## 1.1.0-rc.2

- Restore compact `short-url` codes with explicit alphabet, multiplier and offset,
  exact integer arithmetic, canonical parsing and parameter-dependent limits.
- Add `serial-feistel` with configurable key, mask and letter/numeric mode.
- Share the strict three-letter/seven-digit formatter between printed drivers.
- Document practical format choices, exact outputs and unmarked-format migration.

- Add `serial-a3d7`: exactly three uppercase Latin letters, a space and seven digits.
- Use the complete 175760000000-number domain with a reversible integer permutation.
- Reject out-of-range IDs and noncanonical input; expose the exact limit in diagnostics.
- Keep the published URL, Crockford and structured-reference formats unchanged.
- Separate registry validation and profile construction into focused internal helpers.

## Initial structured-reference and utility development

- Add the readonly Reference value object and ReferenceCodec contract.
- Add exact UUIDv8 and Base64URL codecs with the shared 122-bit payload.
- Preserve null versus zero, signed metadata, full positive BIGINT IDs and byte equality.
- Reject malformed service/reserved bits, out-of-range fields and noncanonical pad bits.
- Add frozen reference vectors and independent boundary/negative/property checks.
- Preserve all 1.0 formats; no additional runtime dependency or legacy compatibility.

## Initial core and adapter development

- Independent contracts, typed errors, immutable profiles and atomic registry.
- Exact Base32/Base58/Base62, 36/63-bit F1, versioned radix and optional Sqids URLs.
- Printed serial numbers, Crockford checksums and explicit manual normalization.
- Batch encoding/decoding and self-contained compatibility fixtures.
- PHPUnit, PHPStan, isolated Docker execution and multi-version CI configuration.

