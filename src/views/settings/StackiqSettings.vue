<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<CnAdminSettingsShell
		appId="stackiq"
		appName="Stackiq"
		title="Stackiq"
		:breadcrumbs="breadcrumbs"
		:docUrl="docUrl"
		:appVersion="versionInfo.appVersion || appVersion"
		:configuredVersion="versionInfo.configuredVersion || ''"
		:isUpToDate="versionInfo.versionsMatch !== false"
		:showReimport="false"
		look="board"
		:tabs="tabs"
		tabsVariant="underline"
		:sectionColumns="2"
		tabInFragment
		lazyTabs
		@tabChange="activeTabId = $event">
		<!-- Version-card maintenance actions (moved from the old VersionInformation section) -->
		<template #actions>
			<NcButton
				v-if="versionInfo.autoConfigCompleted === false"
				variant="secondary"
				:disabled="autoConfiguring"
				@click="consolidatedAutoConfigure">
				Auto Configure
			</NcButton>
			<NcButton
				class="ml-8"
				variant="error"
				:disabled="autoConfiguring"
				@click="handleForceUpdate">
				Force Update
			</NcButton>
			<NcButton
				v-if="versionInfo.autoConfigCompleted === true"
				class="ml-8"
				variant="tertiary"
				:disabled="autoConfiguring"
				@click="handleResetAutoConfig">
				Reset Auto-Config
			</NcButton>
		</template>

		<!-- Statistics Overview Section -->
		<StatisticsOverview />

		<!-- General Settings Section -->
		<AlwaysVisibleSection
			name="General Settings"
			description="Configure basic application settings"
			:loading="store.loadingGeneralSettings"
			loadingText="Loading general settings..."
			:showSaveButton="true"
			:showRefreshButton="true"
			:canSave="catalogLocationChanged"
			:saving="savingCatalogLocation"
			saveButtonText="Save General Settings"
			@save="saveGeneralSettings"
			@refresh="refreshGeneralSettings">
			<!-- Stackiq Location -->
			<div class="catalog-location-section">
				<h3>Stackiq Location</h3>
				<p>Set the base URL for your software catalog interface</p>

				<NcTextField
					v-model="catalogLocation"
					:label="t('stackiq', 'Stackiq Location URL')"
					:placeholder="t('stackiq', 'https://catalog.example.com')"
					:disabled="store.loading">
					<template #icon>
						<Web :size="16" />
					</template>
				</NcTextField>

				<div class="catalog-location-help">
					<p class="help-text">
						This URL will be used for external links to your software
						catalog. The system will append "/beheer" to this URL for
						management interfaces.
					</p>
				</div>
			</div>
		</AlwaysVisibleSection>

		<!-- Tab General (first tab, with the version card): the catalogue's own setup. -->
		<OpenRegisterIntegration />

		<!-- Background Jobs Configuration Section -->
		<CronjobConfiguration />

		<!-- The group lists and the mail transport, moved off the Access tab
		     (board SkAdminAccess draws only Rollen en groepen and E-mailsjablonen). -->
		<UserGroupsConfiguration part="groups" class="cn-settings-section--wide" />

		<EmailConfiguration part="transport" class="cn-settings-section--wide" />

		<template #tab-data>
			<DataTab />
		</template>

		<template #tab-exchange>
			<ExchangeTab />
		</template>

		<template #tab-access>
			<AccessTab />
		</template>
	</CnAdminSettingsShell>
</template>

<script>
import { CnAdminSettingsShell } from '@conduction/nextcloud-vue'
import { showError } from '@nextcloud/dialogs'
import { loadState } from '@nextcloud/initial-state'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcTextField } from '@nextcloud/vue'
import { defineComponent } from 'vue'
import Web from 'vue-material-design-icons/Web.vue'
import AlwaysVisibleSection from '../../components/AlwaysVisibleSection.vue'
import CronjobConfiguration from './sections/CronjobConfiguration.vue'
import EmailConfiguration from './sections/EmailConfiguration.vue'
import OpenRegisterIntegration from './sections/OpenRegisterIntegration.vue'
import StatisticsOverview from './sections/StatisticsOverview.vue'
import UserGroupsConfiguration from './sections/UserGroupsConfiguration.vue'
import AccessTab from './tabs/AccessTab.vue'
import DataTab from './tabs/DataTab.vue'
import ExchangeTab from './tabs/ExchangeTab.vue'
import { settingsStore } from '../../store/store.js'
import {
	FORCE_UPDATE_TEXTS,
	reportActionResult,
	reportAutoConfigResult,
	RESET_AUTO_CONFIG_TEXTS,
} from './autoConfigFeedback.js'

/**
 * Stackiq Settings component
 *
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2
 * @version  1.0.0
 */
export default defineComponent({
	name: 'StackiqSettings',
	components: {
		CnAdminSettingsShell,
		NcButton,
		NcTextField,
		OpenRegisterIntegration,
		StatisticsOverview,
		CronjobConfiguration,
		EmailConfiguration,
		UserGroupsConfiguration,
		AlwaysVisibleSection,
		DataTab,
		ExchangeTab,
		AccessTab,
		Web,
	},

	/**
	 * @spec openspec/specs/fe-settings-ui/spec.md
	 */
	setup() {
		// Use the settings store
		return {
			store: settingsStore,
		}
	},

	/**
	 * Component data
	 *
	 * @return {object} Component data
	 */
	data() {
		return {
			appVersion: loadState('stackiq', 'version', 'Unknown'),
			savingCatalogLocation: false,
			catalogLocation: '',
			autoConfiguring: false,
			activeTabId: 'general',
			docUrl: 'https://stackiq.conduction.nl/docs/intro',
		}
	},

	computed: {
		/**
		 * The admin page's tab strip. The boards SkSettingsData,
		 * SkSettingsExchange and SkAdminAccess draw Data, Exchange and
		 * Access; General comes first and holds the version card and the
		 * sections no board draws (ADR-004 Settings, admin-settings-tabs). The
		 * ids are the address fragment (`#exchange`), keep them once shipped.
		 *
		 * Each tab carries the number of sections it draws, as the boards show
		 * beside each label.
		 *
		 * @return {Array<{id: string, label: string, count: number}>} The tabs, in order.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		tabs() {
			return [
				{ id: 'general', label: t('stackiq', 'General'), count: 5 },
				{ id: 'data', label: t('stackiq', 'Data'), count: 6 },
				{ id: 'exchange', label: t('stackiq', 'Exchange'), count: 4 },
				{ id: 'access', label: t('stackiq', 'Access'), count: 4 },
			]
		},

		/**
		 * The board header's path under the title: Administration settings
		 * (linking to the admin settings), the app, then the open tab.
		 *
		 * @return {Array<{label: string, href?: string}>} The crumbs.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		breadcrumbs() {
			const open =
				this.tabs.find((tab) => tab.id === this.activeTabId) || this.tabs[0]
			return [
				{
					label: t('stackiq', 'Administration settings'),
					href: generateUrl('/settings/admin'),
				},
				{ label: 'Stackiq' },
				{ label: open.label },
			]
		},

		/**
		 * Version info from the settings store, used to drive the shell's version card
		 * (configured version + up-to-date badge) and the maintenance action buttons.
		 *
		 * @return {object} Version information
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		versionInfo() {
			return this.store.versionInfo || {}
		},

		/**
		 * Check if catalog location has changed
		 *
		 * @return {boolean} True if catalog location has changed
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		catalogLocationChanged() {
			return (
				this.catalogLocation !== (this.store.settings.catalogLocation || '')
			)
		},
	},

	/**
	 * Watch for changes in the store's catalogLocation
	 */
	watch: {
		'store.settings.catalogLocation': {
			/**
			 * @param newValue
			 * @spec openspec/specs/fe-settings-ui/spec.md
			 */
			handler(newValue) {
				if (newValue !== undefined && newValue !== null) {
					this.catalogLocation = newValue
				}
			},

			immediate: true,
		},

		'store.loadingGeneralSettings': {
			/**
			 * @param newValue
			 * @param oldValue
			 * @spec openspec/specs/fe-settings-ui/spec.md
			 */
			handler(newValue, oldValue) {
				// When loading finishes, update the catalog location
				if (oldValue === true && newValue === false) {
					this.catalogLocation = this.store.settings.catalogLocation || ''
				}
			},
		},
	},

	/**
	 * Load settings data when component is created
	 *
	 * @spec openspec/specs/fe-settings-ui/spec.md
	 */
	async created() {
		await this.store.loadSettings()
		// Initialize catalog location from store
		this.catalogLocation = this.store.settings.catalogLocation || ''
	},

	methods: {
		t,

		/**
		 * Handle catalog location input change
		 *
		 * @param {string} value - New catalog location value
		 * @return {void}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		onCatalogLocationChange(value) {
			this.catalogLocation = value
		},

		/**
		 * Save general settings using the centralized settings store
		 *
		 * @async
		 * @return {Promise<void>}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		async saveGeneralSettings() {
			this.savingCatalogLocation = true
			try {
				// First update the store with the new catalog location value
				await this.store.updateCatalogLocation(this.catalogLocation)
				// Then use the settings store's centralized save method
				await this.store.saveConfiguration()
				console.info('General settings saved successfully')
			} catch (error) {
				console.error('Failed to save general settings:', error)
			} finally {
				this.savingCatalogLocation = false
			}
		},

		/**
		 * Refresh general settings from the store
		 *
		 * @async
		 * @return {Promise<void>}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		async refreshGeneralSettings() {
			try {
				await this.store.loadGeneralConfig()
				// Reset the local catalog location to match the store
				this.catalogLocation = this.store.settings.catalogLocation || ''
			} catch (error) {
				console.error('Failed to refresh general settings:', error)
			}
		},

		/**
		 * Perform consolidated auto-configuration using the settings store.
		 * Feedback is surfaced via toast notifications.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		async consolidatedAutoConfigure() {
			this.autoConfiguring = true
			try {
				const result = await this.store.consolidatedAutoConfigure()
				reportAutoConfigResult(result)
				await this.store.loadVersionInfo()
			} catch (error) {
				console.error('Failed to perform auto-configuration:', error)
				showError('Failed to perform auto-configuration: ' + error.message)
			} finally {
				this.autoConfiguring = false
			}
		},

		/**
		 * Force a full re-import and version sync via the settings store.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		async handleForceUpdate() {
			this.autoConfiguring = true
			try {
				const result = await this.store.forceUpdate()
				await this.store.loadVersionInfo()
				reportActionResult(result, FORCE_UPDATE_TEXTS)
			} finally {
				this.autoConfiguring = false
			}
		},

		/**
		 * Reset the auto-config completed flag via the settings store.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		async handleResetAutoConfig() {
			this.autoConfiguring = true
			try {
				const result = await this.store.resetAutoConfig()
				await this.store.loadVersionInfo()
				reportActionResult(result, RESET_AUTO_CONFIG_TEXTS)
			} finally {
				this.autoConfiguring = false
			}
		},
	},
})
</script>

<style scoped>
.catalog-location-section {
	margin-bottom: 2rem;
	max-width: 500px;
}

.catalog-location-help {
	margin-top: 0.5rem;
	margin-bottom: 1rem;
}

.help-text {
	font-size: 12px;
	color: var(--color-text-lighter);
	margin: 0;
}

.loading-text {
	text-align: center;
	color: var(--color-text-lighter);
	margin-top: 1rem;
	font-size: 14px;
}

.ml-8 {
	margin-left: 8px;
}
</style>
