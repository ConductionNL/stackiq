<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<!-- Tab Uitwisseling (board SkInstellingenUitwisseling): what the catalogue exchanges with other systems. -->
	<div class="stackiq-settings-tab" data-testid="stackiq-settings-tab-exchange">
		<FederationSettings />
		<ItsmExchange />
		<CatalogueWebhooks />
	</div>
</template>

<script>
import { defineComponent } from 'vue'
import CatalogueWebhooks from '../sections/CatalogueWebhooks.vue'
import FederationSettings from '../sections/FederationSettings.vue'
import ItsmExchange from '../sections/ItsmExchange.vue'

/**
 * The admin page's Exchange tab: catalogue federation, the service desk
 * exchange and the webhooks, in the board's order.
 *
 * @spec openspec/changes/admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */
export default defineComponent({
	name: 'ExchangeTab',
	/**
	 * The number of sections this tab holds, shown beside its label in the strip.
	 *
	 * @spec openspec/changes/admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
	 */
	sectionCount: 3,
	components: {
		CatalogueWebhooks,
		FederationSettings,
		ItsmExchange,
	},
})
</script>
