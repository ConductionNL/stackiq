<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<!-- Tab Gegevens (board SkInstellingenGegevens): what comes into the catalogue from files and feeds. -->
	<div class="stackiq-settings-tab" data-testid="stackiq-settings-tab-data">
		<ArchiMateImportExport />
		<EolSyncSettings />
		<OrganizationSynchronization />
		<CmdbImport />
	</div>
</template>

<script>
import { defineComponent } from 'vue'
import ArchiMateImportExport from '../sections/ArchiMateImportExport.vue'
import CmdbImport from '../sections/CmdbImport.vue'
import EolSyncSettings from '../sections/EolSyncSettings.vue'
import OrganizationSynchronization from '../sections/OrganizationSynchronization.vue'

/**
 * The admin page's Data tab: ArchiMate import and export, the end-of-life
 * feed, organisation synchronisation and the CMDB import, in the board's order.
 *
 * @spec openspec/changes/admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */
export default defineComponent({
	name: 'DataTab',
	/**
	 * The number of sections this tab holds, shown beside its label in the strip.
	 *
	 * @spec openspec/changes/admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
	 */
	sectionCount: 4,
	components: {
		ArchiMateImportExport,
		CmdbImport,
		EolSyncSettings,
		OrganizationSynchronization,
	},
})
</script>
