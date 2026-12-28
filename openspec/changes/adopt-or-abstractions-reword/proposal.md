# Reword four drifted adopt-or-abstractions scenarios

Four scenarios of `softwarecatalog-adopt-or-abstractions` describe a design the code does not use. This change rewords them so each can be held by a test.

- "ModuleComplianceService uses resolver" and "Sync services use resolver": the services ask the settings service (`RegisterConfigReaderInterface`), which reaches `RegisterResolverService` through `CatalogueLocator` with the legacy config as fallback. Their markers name `CatalogueLocatorResolverWiringTest`, and ConductionNL/stackiq#3257 for the register id that still bypasses the resolver.
- "Sync service stamps source language": `GebruikSyncService` writes no translated content, so the scenario is removed and the requirement says the sync half is not built.
- "Pre-release fallback": rewritten to what `orClient.js` does, stamping the organisation header only when the caller passes one, as the vitest suite asserts.

Refs ConductionNL/stackiq#3371.
