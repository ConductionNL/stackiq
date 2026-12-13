<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<!-- Tab Uitwisseling (board SkSettingsExchange): what the catalogue exchanges with other systems. -->
	<div class="stackiq-settings-tab" data-testid="stackiq-settings-tab-exchange">
		<FederationSettings class="cn-settings-section--wide" />
		<IntegrationsOverview />
		<ItsmExchange />
		<EnvironmentFeed />
		<CatalogueWebhooks class="cn-settings-section--wide" />
	</div>
</template>

<script>
import { defineComponent } from 'vue'
import CatalogueWebhooks from '../sections/CatalogueWebhooks.vue'
import EnvironmentFeed from '../sections/EnvironmentFeed.vue'
import FederationSettings from '../sections/FederationSettings.vue'
import IntegrationsOverview from '../sections/IntegrationsOverview.vue'
import ItsmExchange from '../sections/ItsmExchange.vue'

/**
 * The admin page's Exchange tab: catalogue federation, the integrations,
 * the service desk exchange, the environment feed and the webhooks, in the board's order.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */
export default defineComponent({
	name: 'ExchangeTab',
	components: {
		CatalogueWebhooks,
		EnvironmentFeed,
		FederationSettings,
		IntegrationsOverview,
		ItsmExchange,
	},
})
</script>
