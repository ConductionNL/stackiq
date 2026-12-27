# platform-properties Specification

## Purpose

What stackiq gets from the platform it runs on, independent of any one page: where it runs, how its data is reached, where its look comes from, how entries reach outside systems, how history is kept and how the store extends it. Covers rows share-self-hosted, share-rest-api, ops-own-house-style, share-lifecycle-conditional-sync, share-webhooks, ins-audit-trail and ops-plugins.

## Requirements

### Requirement: The catalogue runs on the customer's own Nextcloud (REQ-PLAT-001)

stackiq SHALL install and run as a Nextcloud app on a server the customer operates, with OpenRegister as its only required app. It SHALL NOT need a service run by Conduction or another vendor to start, store data or serve its pages. Provider: Nextcloud; stackiq inherits hosting by being a Nextcloud app (`appinfo/info.xml`, licence EUPL-1.2).

#### Scenario: An installation without access to vendor services
- GIVEN a Nextcloud server with OpenRegister and no route to any Conduction service
- WHEN an administrator enables stackiq and loads the catalogue register
- THEN the dashboard, the Applications page and an application's detail page load and an application can be created

#### Scenario: The licence is declared

<!-- @e2e exclude covered by tests/Unit/LicenceDeclarationTest.php::testTheAppStoreLicenceIsTheShippedLicence (phpunit) — the licence is a property of the repository files; the test reads LICENSE and appinfo/info.xml and asserts both name EUPL-1.2 -->

- GIVEN the repository at any release tag
- WHEN `LICENSE` and `appinfo/info.xml` are read
- THEN both name the EUPL-1.2

### Requirement: Catalogue data is read and written through a REST API (REQ-PLAT-002)

Every catalogue entity SHALL be an OpenRegister object, so OpenRegister's objects API (`/apps/openregister/api/objects/{register}/{schema}`) reads and writes it under the schema's authorization rules. stackiq's own routes under `/api/*` SHALL apply the same rules, and the stackiq pages SHALL use the same API as an outside client. Provider: OpenRegister.

#### Scenario: An outside client reads applications
<!-- @e2e exclude covered by tests/Unit/Settings/ModuleReadAuthorizationTest.php (phpunit) — OpenRegister applies the module schema's read rules for both the objects API and the Applications page; the test reads the shipped schema and asserts an outside client reads only published applications, a supplier only its own organisation, and a manager all -->

- GIVEN a signed-in user with read access to the module schema
- WHEN the client calls GET on the objects API for the catalogue register and the module schema
- THEN it receives the same applications the Applications page lists for that user

#### Scenario: A write without rights is refused
<!-- @e2e exclude covered by tests/Unit/Settings/UsageWriteAuthorizationTest.php::testAUserWithoutAWriteGroupIsRefused (phpunit) — the refusal is OpenRegister's, applying the usage schema's authorization lists; the test reads the shipped schema and asserts a user in no listed group may not create, update or delete a usage, and that no write list names an open group -->

- GIVEN a user without write access to the usage schema
- WHEN the client posts a usage to the objects API
- THEN the call is refused and no usage is stored

<!-- @e2e exclude partly covered by tests/Unit/Service/UsageWriteAuthorizationShapeTest.php (phpunit): the usage schema restricts create, update and delete to named groups, so a user in none of them is refused by OpenRegister. The refusal itself is OpenRegister's and is not exercised here -->

### Requirement: The look comes from the theme, not the code (REQ-PLAT-003)

stackiq's styles SHALL use the Nextcloud theme variables (and through them the NL Design System tokens thematiq supplies) for colours, fonts and radii, and SHALL NOT hard-code colour values in components except as the fallback of a `var()`. Provider: Nextcloud theming; stackiq inherits it through the CSS variables.

#### Scenario: An organisation applies its house style
- GIVEN an administrator sets a primary colour in Nextcloud theming
- WHEN a user opens the stackiq dashboard and the Applications page
- THEN buttons, links and active menu items use that colour
- @e2e exclude covered by tests/vitest/stylelintThemeColours.spec.js::'finds no hard-coded colour in the components under src/' (vitest); the primary colour is Nextcloud theming's and reaches stackiq through its CSS variables, so stackiq's part is that no component under src/ hard-codes a colour, which that test asserts through the repository's stylelint config

#### Scenario: A hard-coded colour is added

<!-- @e2e exclude covered by tests/vitest/stylelintThemeColours.spec.js::'fails on a hex colour outside a var() fallback' (vitest) — the scenario is about the lint run, not a page; the test lints a component with a bare hex colour through the repository's stylelint config and asserts one error on that line -->

- GIVEN a component under `src/` with a hex colour outside a `var()` fallback
- WHEN stylelint runs
- THEN it fails on that line

### Requirement: Entries go to outside systems only from a chosen lifecycle state (REQ-PLAT-004)

An administrator SHALL be able to choose, per outside system, the lifecycle state from which stackiq sends an application ("Pas versturen vanaf levenscyclusstatus" on board SkSettingsExchange). Applications in an earlier state SHALL stay in stackiq. Provider: OpenRegister flows (an `object.updated` trigger and a filter node on the lifecycle status) and integriq's source call; stackiq ships the outbound flow template and writes the chosen state into its filter.

#### Scenario: An application in planning is not sent

<!-- @e2e exclude covered by tests/Unit/Service/ItsmExchangeLifecycleThresholdTest.php::testByDefaultAPlannedApplicationIsNotSent and ::testTheStatesSentFollowTheLifecycle (phpunit) — a message reaching an outside service desk cannot be observed from a browser; stackiq's part is the filter on the outbound flow, and the tests assert it leaves out planned applications and go red when the default state changes -->
- GIVEN the service desk exchange is set up with threshold "In gebruik"
- WHEN a user saves an application in use with lifecycle state "Gepland"
- THEN no message is sent to the service desk

#### Scenario: The application reaches the threshold

<!-- @e2e exclude covered by tests/Unit/Service/ItsmExchangeLifecycleThresholdTest.php::testByDefaultAPlannedApplicationIsNotSent and ::testTheStatesSentFollowTheLifecycle (phpunit) - sending once is OpenRegister's flow engine; stackiq's part is the outbound filter, and the tests assert the in-production state and every later state are in the filter, from the chosen threshold on -->
- GIVEN the same exchange
- WHEN the lifecycle state of that application changes to "In gebruik"
- THEN the outbound flow sends the application to the service desk once

#### Scenario: The threshold is changed

<!-- @e2e exclude covered by tests/Unit/Service/ItsmExchangeLifecycleThresholdTest.php::testTheSetUpUsesTheChosenStateAndTheStatusReadsIt and ::testAChosenStateGoesIntoTheOutboundFilterOnly (phpunit) — the published flow's filter is stackiq's output to OpenRegister, not a page; the tests assert the chosen state lands in the outbound filter only and in the stored setting -->
- GIVEN an administrator on the exchange settings
- WHEN they choose "Concept" and save
- THEN the filter of the published outbound flow uses "Concept" from the next change on

### Requirement: Another system is notified when a catalogue entry changes (REQ-PLAT-005)

The exchange settings SHALL show a Webhooks section that lists the webhooks on catalogue schemas with address, events and last delivery, and lets an administrator add, edit and remove one. A webhook SHALL fire on the chosen events (for example "Applicatie gewijzigd", "Contract gewijzigd", "Gebruik aangemaakt"). Provider: OpenRegister webhooks (delivery, retries, signing); stackiq lists and creates them for its own register and schemas only.

#### Scenario: An administrator adds a webhook
<!-- @e2e exclude covered by tests/vitest/catalogueWebhooks.spec.js 'shows an empty state with Add webhook, and adds one through OpenRegister' (vitest) — the form posts to OpenRegister's webhooks API filtered to the catalogue register and the module schema, then the list is read again and shows it; mutation-checked -->
- GIVEN an administrator on the exchange settings
- WHEN they add a webhook with an address and the event "Applicatie gewijzigd"
- THEN the webhook is stored in OpenRegister for the module schema and appears in the list

#### Scenario: A change is delivered
<!-- @e2e exclude covered in part by tests/vitest/catalogueWebhooks.spec.js 'takes the later of the last success and the last failure as the last delivery' and 'colours the last delivery: none yet, delivered or failed' (vitest): the Webhooks list shows when the last delivery happened and whether it succeeded. Sending the message when an application changes is OpenRegister's webhook engine, not this app's code, so no test here sends one; and the list shows no HTTP status code (src/utils/catalogueWebhooks.js `lastDelivery` returns only the time and ok), so the scenario's 'status code' needs rewriting or the column adding (story ConductionNL/stackiq#3027) -->
- GIVEN that webhook
- WHEN a user changes an application
- THEN the address receives a message, and the list shows the status code and time of the last delivery

#### Scenario: A webhook of another app stays out
<!-- @e2e exclude covered by tests/vitest/catalogueWebhooks.spec.js "lists only the catalogue register's webhooks with address, events and last delivery" (vitest) — a webhook on another register and an unfiltered one are left out; mutation-checked -->
- GIVEN OpenRegister holds a webhook on another app's register
- WHEN the Webhooks section loads
- THEN that webhook is not listed

### Requirement: Every record keeps its history (REQ-PLAT-006)

Each catalogue detail page SHALL have a History tab that shows who changed the record, what changed and when, read from OpenRegister's audit trail for that object. Provider: OpenRegister audit trail; stackiq declares the tab (`widget type audit`) on its detail pages.

#### Scenario: A user reads an application's history
- GIVEN an application that a colleague changed yesterday
- WHEN the user opens the application and the History tab
- THEN the change is listed with the colleague's name, the changed fields and the time

#### Scenario: Every detail page has the tab

<!-- @e2e exclude covered by tests/vitest/manifestHistoryTabs.spec.js::'%s has a tab drawn by the audit widget' (vitest) — the scenario reads the merged manifest; the test builds it from src/manifest.json and src/manifest.d and asserts one audit-widget tab on every detail page -->

- GIVEN the merged manifest
- WHEN its detail pages are read
- THEN each one declares a History tab with an audit widget

### Requirement: The store adds configuration published by others (REQ-PLAT-007)

The Marketplace page SHALL list the configuration sets and flows for stackiq that the configured registry offers, and let an administrator install one. Without a registry it SHALL show only the app's built-in items and make no network call. Provider: the OpenRegister store plane; stackiq declares the page and its store types (`openregister.configset`, `openregister.flows`) and writes no store controller.

#### Scenario: No registry is configured
<!-- @e2e exclude covered by ConductionNL/nextcloud-vue tests/components/CnStorePage.spec.js "falls back to the app's own items when no registry is configured" (jest) — the store page the Marketplace route renders shows the built-in items and the not-configured notice when the engine answers not_configured; the only request it makes is to the app's own store endpoint (stubFetch records it), never to an outside host. stackiq declares the page in src/manifest.json (id FeaturesRoadmap, config.store) and writes no store controller -->
- GIVEN a default install
- WHEN an administrator opens the Marketplace page
- THEN the built-in items are listed and no outside request is made

#### Scenario: An administrator installs a flow
<!-- @e2e exclude covered in part by tests/vitest/featuresRoadmapTabs.spec.js 'hands the store list the app, title and description the Store page had' and 'shows Install to an administrator' (vitest): the Extensions tab renders the store list for this app and offers Install to an administrator only. The install itself and the appearance of the flow on the Flows page belong to OpenRegister's store plane (CnStorePage; the manifest note names ADR-114 Decision 4), which this app does not implement, so no test here installs a flow -->
- GIVEN a registry that offers a stackiq flow
- WHEN the administrator installs it
- THEN the flow appears on the Flows page
