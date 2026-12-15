## Decisions

- Aliases, not a rename. The manifest step keeps `load-demo-data` so existing runbooks and the e2e spec keep working.
- The lock is Nextcloud's `ILockingProvider`, taken in the controller around the import. It is optional in the constructor so unit tests that do not care about it stay small.
- The Conduction cross-app example set (`lib/Settings/example-sets/conduction.json`) is not offered in the wizard yet. It creates accounts across apps and needs the OpenRegister HTTP path (lane env-example-sets-or-api) to run as the admin and show generated passwords once.
