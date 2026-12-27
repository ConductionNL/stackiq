## ADDED Requirements

### Requirement: A self-hosted instance sends its versions to the operator (REQ-ERS-001)

When the app settings `report_target_url` and `report_target_token` are both set, the system MUST send, once a day, a POST to `report_target_url` with the header `Authorization: Bearer <report_target_token>` and the JSON body `{nextcloudVersion, apps: [{id, version, enabled}]}`, listing every installed app. It MUST send no other fields. When either setting is empty it MUST send nothing.

#### Scenario: A configured instance reports its apps
@e2e exclude a background job with no UI; covered in EnvironmentReportSenderTest
- **GIVEN** a Nextcloud 32.0.3 instance with stackiq configured with the operator's report URL and token
- **AND** the apps `pipelinq` 1.6.0 (enabled) and `keepiq` 0.4.0 (disabled) installed
- **WHEN** the report job runs
- **THEN** it posts `nextcloudVersion` 32.0.3 and both apps with their version and enabled state to the report URL with the token as bearer

#### Scenario: An unconfigured instance sends nothing
@e2e exclude a background job with no UI; covered in EnvironmentReportSenderTest
- **GIVEN** stackiq with no report URL or no report token
- **WHEN** the report job runs
- **THEN** no request is made

### Requirement: A failed report does not break the cron pass (REQ-ERS-002)

When the report URL does not answer or answers an error, the system MUST log a warning naming the status and MUST NOT throw; the next daily run tries again.

#### Scenario: The operator does not answer
@e2e exclude a background job with no UI; covered in EnvironmentReportSenderTest
- **GIVEN** a configured instance whose report URL answers 401
- **WHEN** the report job runs
- **THEN** a warning is logged and the job ends normally

### Requirement: The report is only sent over https (REQ-ERS-003)

The report carries the token as a bearer header, so the system MUST send it only when `report_target_url` is an `https://` URL. For any other URL it MUST make no request and MUST log a warning naming the setting `report_target_url`.

#### Scenario: A plain-http report URL is refused
@e2e exclude a background job with no UI; covered in EnvironmentReportSenderTest::testAPlainHttpReportUrlIsRefusedAndNamed
- **GIVEN** stackiq configured with `report_target_url` `http://stackiq.example.org/apps/stackiq/api/environments/report` and a token
- **WHEN** the report job runs
- **THEN** no request is made
- **AND** a warning names the setting `report_target_url`

#### Scenario: An https report URL is sent as before
@e2e exclude a background job with no UI; covered in EnvironmentReportSenderTest::testAnHttpsReportUrlIsSentWithTheBearerToken
- **GIVEN** an `https://` report URL and a token
- **WHEN** the report job runs
- **THEN** the report is posted with the token as bearer
