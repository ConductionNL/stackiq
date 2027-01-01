## 1. Registers

- [x] 1.1 Name the vng-gemma register on every property that references an element outside it (`lib/Settings/register.d/vng-gemma-element-pickers.json`), with the schema versions raised so the change deploys.

## 2. Tests

- [x] 2.1 A vitest check merges the register and its fragments and fails for an element reference without the register (`tests/vitest/registerElementPickers.spec.js`).
- [x] 2.2 The two Playwright scenarios of the story (`tests/e2e/workflows/connection-element-pickers.spec.ts`); they need nextcloud-vue with the fix of nextcloud-vue#3743.
