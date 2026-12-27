# The archimate-import spec describes what ships

REQ-002 named `testRoundTrip()` and `isOperationInProgress()`, and neither exists. The round trip is `checkRoundTrip(filePath, mode)` (archived in architecture-round-trip-check). Import status tracking was never built, because no caller or board asks for it, so the case is removed. `isImportInProgress()` stays as it is.

Spec only, no behaviour change.
