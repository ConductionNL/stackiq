# Tasks

- [x] 1. `EnvironmentReportSender` builds the body from the installed apps and the server version and posts it with the bearer token, sending nothing when unconfigured and logging a failure (REQ-ERS-001, REQ-ERS-002). Test: `tests/Unit/Service/Environment/EnvironmentReportSenderTest.php`.
- [x] 2. `EnvironmentReportSendJob`, a daily TimedJob registered in `appinfo/info.xml`, calls the sender. Test: `tests/Unit/BackgroundJob/EnvironmentReportSendJobTest.php`.
- [x] 3. Docs: the self-hosted section of `docs/features/client-environments.md` names the two settings.
- [x] 4. `EnvironmentReportSender` refuses a report URL that is not https, with a warning naming the setting (REQ-ERS-003, stackiq#3304). Test: `tests/Unit/Service/Environment/EnvironmentReportSenderTest.php`.
