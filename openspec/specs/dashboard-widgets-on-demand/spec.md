# dashboard-widgets-on-demand Specification

## Purpose
Every Nextcloud Dashboard load with stackiq enabled pays only for a tiny registrar; the concept-organisaties widget's code loads when the Dashboard draws it.

## Requirements

### Requirement: A Dashboard without the stackiq widget loads none of its code

The concept-organisaties Dashboard widget SHALL load Vue, pinia, its
component, nextcloud-vue and the library CSS only when the Dashboard draws
it. The scripts every Dashboard loads for it SHALL only be the webpack runtime
and the registrar that registers the widget id with `OCA.Dashboard`.

#### Scenario: The widget is not on the layout

@e2e tests/e2e/spec-coverage/dashboard-widgets-on-demand.spec.ts
- **GIVEN** a user whose Dashboard layout does not hold the concept-organisaties widget
- **WHEN** the Dashboard loads
- **THEN** stackiq-shared-nc-vue.js and stackiq-shared-vendor.js are not requested

#### Scenario: The widget is on the layout

@e2e tests/e2e/spec-coverage/dashboard-widgets-on-demand.spec.ts
- **GIVEN** a user whose Dashboard layout holds the concept-organisaties widget
- **WHEN** the Dashboard draws it
- **THEN** its chunk loads and the widget renders as before
