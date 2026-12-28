# fe-settings-ui matches the code

REQ-FE-310 "Navigation configuration panel" described `Configuration.vue`, which fetches the configuration and saves edits. That component no longer exists in `src/`, and neither `appinfo/routes.php` nor `SettingsController` has a navigation configuration route. The admin page is now the tabbed `CnAdminSettingsShell` (REQ-FE-311), and none of its four tabs holds a navigation configuration section.

The requirement and its only scenario, "Save navigation configuration", are removed instead of building a panel nobody asked for. It was the one fe-settings-ui scenario without a test, and it had none because there is nothing to test. If a navigation setting is wanted again, a story for it brings the requirement back with its test.

Refs ConductionNL/stackiq#3395 (part of ConductionNL/stackiq#3027).
