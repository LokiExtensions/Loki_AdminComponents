# Conditional required fields

Run `conditional-required-field.spec.ts` with Chromium against an installed test shop with this revision of `Loki_AdminComponents` enabled. Magento renders the form and grid fields in the adminhtml area. The fixture supplies initial state and captures submissions instead of persisting an admin record. The field templates, component types, shared visibility logic, and bundled Alpine CSP runtime come from the installed modules.

The standard Hersir Playwright runner sets `MAGENTO_ROOT` and includes PHP CLI. The GitHub workflow supplies `PHP_CONTAINER` for rendering in its PHP service. Both render fresh fixture HTML on every run; neither requires a saved snapshot, additional environment variables, or an admin login.
