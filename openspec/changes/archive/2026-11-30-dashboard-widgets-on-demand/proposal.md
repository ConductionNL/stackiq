# Proposal: dashboard-widgets-on-demand

## Why

Nextcloud's Dashboard runs `load()` of every enabled widget on every Dashboard
page, whether the user shows the widget or not. The concept-organisaties
widget added the webpack runtime, the shared vendor chunk, the shared
nextcloud-vue chunk and its own entry (which imported the widget component,
Vue, pinia and the whole library CSS), so every Dashboard load of every user
paid for it. Same lever as dossiq#7480 and pipelinq#4408 (nextcloud-vue#2563
documents it).

## What

`load()` adds only the webpack runtime and the widget's entry, which registers
the widget id with `OCA.Dashboard`. Vue, pinia, the component, nextcloud-vue
and its CSS load as an async chunk (`src/conceptOrganisatiesWidgetApp.js`)
when the Dashboard draws the widget.
