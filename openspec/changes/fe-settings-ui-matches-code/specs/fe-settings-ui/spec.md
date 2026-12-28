## REMOVED Requirements

### Requirement: Navigation configuration panel (REQ-FE-310)

**Reason**: `Configuration.vue` is gone and no route saves a navigation configuration. The admin page is the tabbed `CnAdminSettingsShell` (REQ-FE-311), whose tabs hold no navigation configuration section, so the scenario "Save navigation configuration" describes a panel the app does not have.

**Migration**: None. Nothing stored a navigation configuration through this panel. A story that wants the setting back adds the requirement again with its test.
