<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<!-- Tab Gegevens (board SkSettingsData): what comes into the catalogue from files and feeds. -->
	<div class="stackiq-settings-tab" data-testid="stackiq-settings-tab-data">
		<ArchiMateImportExport class="cn-settings-section--wide" />
		<EolSyncSettings />
		<OrganizationSynchronization />
		<StandardsBulkUpdate />
		<ExampleData />
		<CmdbImport class="cn-settings-section--wide" />
	</div>
</template>

<script>
import { defineComponent } from 'vue'
import ArchiMateImportExport from '../sections/ArchiMateImportExport.vue'
import CmdbImport from '../sections/CmdbImport.vue'
import EolSyncSettings from '../sections/EolSyncSettings.vue'
import ExampleData from '../sections/ExampleData.vue'
import OrganizationSynchronization from '../sections/OrganizationSynchronization.vue'
import StandardsBulkUpdate from '../sections/StandardsBulkUpdate.vue'

/**
 * The admin page's Data tab: ArchiMate import and export, the end-of-life
 * feed, organisation synchronisation, the standards bulk update, the example
 * data and the CMDB import, in the board's order.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */
export default defineComponent({
	name: 'DataTab',
	components: {
		ArchiMateImportExport,
		CmdbImport,
		EolSyncSettings,
		ExampleData,
		OrganizationSynchronization,
		StandardsBulkUpdate,
	},
})
</script>
