# Preserve boolean checkbox wire values

- Date: 2026-12-30
- Status: Accepted

## Context

UI form checkbox value maps can contain booleans, numbers or strings. Casting booleans directly to strings changed `true` to `1` and `false` to an empty string. Core controllers that expect the literal `true`, including synonym group merging, did not recognize the submitted value.

## Decision

`UiComponent/FormDefinitionReader.php` serializes boolean map values as `true` and `false`. Numeric and string values retain their existing string representation, including empty strings and leading zeroes. Missing map entries retain their existing numeric-string defaults.

The reader also preserves the UI field description as text so controls whose visible caption is supplied through that metadata can retain their accessible name.

## Consequences

- Boolean checkbox maps now match the wire representation expected by core form controllers.
- Numeric and string maps, public method signatures, layout and configuration are unchanged.
- Custom controllers relying on the previous accidental boolean conversion must accept the corrected boolean text.
