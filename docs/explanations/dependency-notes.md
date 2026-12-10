# Dependency Notes

This document records when and why we lock Composer or NPM dependencies to specific versions. When a package is constrained, document the package name, the locked version, and the reason for the constraint.

---

## Composer

## Npm

### `postcss-selector-parser` (override under `@tailwindcss/typography`)

- **Constraint:** `overrides` in `package.json`, `widgets/package.json` and `portals/package.json` force `@tailwindcss/typography`'s `postcss-selector-parser` to `^6.1.5` (locked at `6.1.6`).
- **Why:** `@tailwindcss/typography` `0.5.20` pins `postcss-selector-parser` to exactly `6.0.10`, which is affected by CVE-2026-104844 (GHSA-rj75-hqrm-r3gf). Because the pin is exact, a lockfile refresh cannot fix it, so an override is the only option until typography releases a fix.
- **Tickets:** ADVAPP-3180, ADVAPP-3181, ADVAPP-3182.
- **Upstream:** [tailwindlabs/tailwindcss-typography#431](https://github.com/tailwindlabs/tailwindcss-typography/pull/431) bumps the dependency to `^6.1.5` and is waiting on a maintainer. It is tracked by [issue #430](https://github.com/tailwindlabs/tailwindcss-typography/issues/430).
- **Once it merges and a typography release ships:**
    1. Bump `@tailwindcss/typography` in `package.json`, `widgets/package.json` and `portals/package.json` to the release that contains the fix.
    2. Delete the `overrides` entry from all three files.
    3. Refresh the three lockfiles, then run `npm run build` and check that `postcss-selector-parser` is `6.1.5` or newer with `npm ls postcss-selector-parser`.
    4. Remove this section.
