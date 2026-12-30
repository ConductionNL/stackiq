---
status: done
---

# concept-organizations-widget Specification

## Purpose
Registers the Concept Organisations dashboard widget, loading only its own webpack runtime and registrar plus the shared dashboard stylesheet through the Nextcloud asset framework under the stackiq application namespace. The shared vendor and nc-vue chunks load when the Dashboard draws the widget.

## Requirements
### Requirement: The widget SHALL load only its runtime, its registrar and the dashboard stylesheet (REQ-001)

`ConceptOrganisatiesWidget::load()` MUST register, in this order: (1) the widget's own webpack runtime `stackiq-widget-runtime`, (2) the widget entry `stackiq-conceptOrganisatiesWidget`. It MUST also register the `dashboardWidgets` stylesheet. The shared vendor and nc-vue chunks MUST NOT be registered by `load()`: Nextcloud runs `load()` for every enabled widget on every Dashboard, shown or not, so the chunks load when the Dashboard draws the widget. All registrations MUST go through `OCP\Util::addScript` / `OCP\Util::addStyle` using `Application::APP_ID` as the application namespace.

#### Scenario: Only the runtime and the registrar are registered
<!-- @e2e exclude covered by tests/Unit/Dashboard/ConceptOrganisatiesWidgetLoadTest.php::testItRegistersOnlyTheRuntimeAndTheRegistrar (phpunit) — `load()` is server-side asset registration with no driveable UI surface; the test reads the registered script list and goes red when a shared chunk is added back or the order changes -->

- GIVEN the widget is invoked by the dashboard framework
- WHEN `load()` executes
- THEN `Util::addScript` MUST register `"<APP_ID>-widget-runtime"` and then `"<APP_ID>-conceptOrganisatiesWidget"`
- AND `Util::addStyle` MUST be called once with file argument `"dashboardWidgets"`

#### Scenario: Application namespace is used
<!-- @e2e exclude covered by tests/Unit/Dashboard/ConceptOrganisatiesWidgetLoadTest.php::testTheScriptsBelongToTheAppAndBringTranslations and ::testItRegistersTheDashboardStylesheet (phpunit) — the tests assert that every script and the stylesheet are filed under the stackiq application id and go red when one is filed under another -->

- GIVEN `Application::APP_ID = "stackiq"`
- WHEN `load()` executes
- THEN every `Util::addScript` / `Util::addStyle` call MUST use `"stackiq"` as the `application` argument
