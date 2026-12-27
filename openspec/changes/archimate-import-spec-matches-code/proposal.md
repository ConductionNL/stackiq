# archimate-import spec matches the code

REQ-002 case 1 named `testRoundTrip()`, which `checkRoundTrip(filePath, mode)` replaced (archived change architecture-round-trip-check). The spec now names the real method and its two modes.

REQ-002 case 2 asked `isOperationInProgress()` to return true during an import. Import and export status tracking was never built: `isImportInProgress()` and `isExportInProgress()` always return false, and no method `isOperationInProgress()` exists. No caller or board asks for such a status, so the scenario is removed instead of building it. The always-false methods are left alone; removing them is not part of this change. A later story can add status tracking when a screen needs it.
