<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
  -
  - Integrations card of the Exchange tab (board SkSettingsExchange,
  - card "Integraties"): stackiq's outside connections as integriq last worked
  - them out, each with why and when, and a status chip; Add integration opens
  - integriq's Connections overview, Check all has integriq probe them now,
  - All integrations opens the Integrations page.
  -->
<template>
	<AlwaysVisibleSection
		id="section-integrations"
		:name="t('stackiq', 'Integrations')"
		:description="
			t(
				'stackiq',
				'The outside connections of stackiq, added and checked from one overview (through integriq)',
			)
		"
		:loading="loading"
		:loadingText="t('stackiq', 'Loading integrations…')">
		<NcNoteCard v-if="error" type="warning">
			{{ error }}
		</NcNoteCard>
		<NcNoteCard
			v-if="checkMessage"
			:type="checkFailed ? 'error' : 'success'"
			data-testid="integrations-check-result">
			{{ checkMessage }}
		</NcNoteCard>

		<p
			v-else-if="rows.length === 0"
			class="integrations-empty"
			data-testid="integrations-empty">
			{{
				t(
					'stackiq',
					'Integriq has not listed the connections of stackiq yet.',
				)
			}}
		</p>

		<ul v-else class="integrations-list">
			<li
				v-for="row in rows"
				:key="row.id || row.slug"
				class="integrations-item"
				:data-testid="'integration-' + (row.key || row.slug)">
				<span class="integrations-text">
					<span class="integrations-name">{{ row.title || row.key }}</span>
					<span class="integrations-line">{{ line(row) }}</span>
				</span>
				<span
					class="integrations-chip"
					:class="'integrations-chip--' + tone(row)">
					{{ label(row) }}
				</span>
			</li>
		</ul>

		<template v-if="!loading" #bodyActions>
			<NcButton
				variant="secondary"
				:disabled="unavailable"
				data-testid="integrations-add"
				@click="openIntegriq">
				<template #icon>
					<Plus :size="20" />
				</template>
				{{ t('stackiq', 'Add integration') }}
			</NcButton>
			<NcButton
				variant="secondary"
				:disabled="unavailable || checking || rows.length === 0"
				data-testid="integrations-check-all"
				@click="checkAll">
				<template #icon>
					<NcLoadingIcon v-if="checking" :size="20" />
					<Refresh v-else :size="20" />
				</template>
				{{ t('stackiq', 'Check all') }}
			</NcButton>
			<NcButton
				variant="tertiary"
				:disabled="unavailable"
				:href="integrationsPageUrl"
				data-testid="integrations-all">
				<template #icon>
					<PowerPlugOutline :size="20" />
				</template>
				{{ t('stackiq', 'All integrations') }}
			</NcButton>
		</template>
	</AlwaysVisibleSection>
</template>

<script>
import axios from '@nextcloud/axios'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcLoadingIcon, NcNoteCard } from '@nextcloud/vue'
import { defineComponent } from 'vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import PowerPlugOutline from 'vue-material-design-icons/PowerPlugOutline.vue'
import Refresh from 'vue-material-design-icons/Refresh.vue'
import AlwaysVisibleSection from '../../../components/AlwaysVisibleSection.vue'
import { createConnectionHandlers } from '../../../services/connectionRegistry.js'
import {
	APP_CONNECTIONS_PATH,
	CHECK_ALL_PATH,
	connectionLine,
	connectionRows,
	INTEGRATIONS_PAGE_PATH,
	statusTone,
	toneLabel,
} from '../../../utils/integrationsOverview.js'

/**
 * The Exchange tab's Integrations card.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */
export default defineComponent({
	name: 'IntegrationsOverview',
	components: {
		AlwaysVisibleSection,
		NcButton,
		NcLoadingIcon,
		NcNoteCard,
		Plus,
		PowerPlugOutline,
		Refresh,
	},

	data() {
		return {
			loading: true,
			error: '',
			unavailable: false,
			rows: [],
			checking: false,
			checkMessage: '',
			checkFailed: false,
		}
	},

	computed: {
		/**
		 * @return {string} The Integrations page, preset to stackiq's rows.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		integrationsPageUrl() {
			return generateUrl(INTEGRATIONS_PAGE_PATH)
		},
	},

	async mounted() {
		await this.load()
	},

	methods: {
		t,

		/**
		 * Read stackiq's connection rows from integriq through OpenRegister.
		 * Without integriq the objects API answers 404: the card says so and
		 * its buttons stay off.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		async load() {
			this.loading = true
			this.error = ''
			this.unavailable = false
			try {
				const { data } = await axios.get(generateUrl(APP_CONNECTIONS_PATH), {
					params: { app: 'stackiq', _limit: 50 },
				})
				this.rows = connectionRows(data)
			} catch (error) {
				this.rows = []
				if (error?.response?.status === 404) {
					this.unavailable = true
					this.error = t(
						'stackiq',
						'Integriq is not installed, so there is no overview of the integrations.',
					)
				} else {
					this.error = t(
						'stackiq',
						'Could not load the integrations: {message}',
						{ message: error.message },
					)
				}
			} finally {
				this.loading = false
			}
		},

		/**
		 * @param {object} row An app_connection row.
		 * @return {string} The line under its name.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		line(row) {
			return connectionLine(row, (text, vars) => t('stackiq', text, vars))
		},

		/**
		 * @param {object} row An app_connection row.
		 * @return {string} Its chip tone.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		tone(row) {
			return statusTone(row.status)
		},

		/**
		 * @param {object} row An app_connection row.
		 * @return {string} Its chip's words.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		label(row) {
			return toneLabel(statusTone(row.status), (text) => t('stackiq', text))
		},

		/**
		 * Check all (board SkSettingsExchange, Alles controleren): integriq
		 * probes stackiq's linked connections now, then the card reads its
		 * rows again. An integriq without the route answers 404.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-check-all-probes-stackiqs-connections-now-req-fe-313
		 */
		async checkAll() {
			this.checking = true
			this.checkMessage = ''
			this.checkFailed = false
			try {
				const { data } = await axios.post(generateUrl(CHECK_ALL_PATH), {
					app: 'stackiq',
				})
				const probed = Number(data?.probed ?? 0)
				this.checkMessage =
					probed === 0
						? t(
								'stackiq',
								'No integration has a linked source to check.',
							)
						: n(
								'stackiq',
								'Checked {count} integration.',
								'Checked {count} integrations.',
								probed,
								{ count: probed },
							)
				await this.load()
			} catch (error) {
				this.checkFailed = true
				this.checkMessage =
					error?.response?.status === 404
						? t(
								'stackiq',
								'This version of integriq cannot check the integrations yet.',
							)
						: t(
								'stackiq',
								'Could not check the integrations: {message}',
								{
									message:
										error?.response?.data?.error
										|| error.message,
								},
							)
			} finally {
				this.checking = false
			}
		},

		/**
		 * Open integriq's Connections overview on the link-a-source dialog.
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		openIntegriq() {
			createConnectionHandlers({
				generateUrl,
				assign: (url) => window.location.assign(url),
			}).openIntegriqConnections()
		},
	},
})
</script>

<style scoped>
.integrations-empty {
	color: var(--color-text-maxcontrast);
	margin: 0;
}

.integrations-list {
	list-style: none;
	margin: 0;
	padding: 0;
}

.integrations-item {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 12px;
	padding: 8px 0;
	border-bottom: 1px solid var(--color-border);
}

.integrations-text {
	display: flex;
	flex-direction: column;
	gap: 2px;
	min-width: 0;
}

.integrations-name {
	font-weight: 600;
}

.integrations-line {
	font-size: 12px;
	color: var(--color-text-maxcontrast);
}

.integrations-chip {
	flex-shrink: 0;
	padding: 2px 8px;
	border-radius: var(--border-radius-pill, 999px);
	font-size: 12px;
	white-space: nowrap;
	background: var(--color-background-dark);
	color: var(--color-main-text);
}

.integrations-chip--ok {
	background: var(--color-success, #2d7b41);
	color: var(--color-primary-element-text, #fff);
}

.integrations-chip--warning {
	background: var(--color-warning, #a37200);
	color: var(--color-primary-element-text, #fff);
}

.integrations-chip--error {
	background: var(--color-error, #c9302c);
	color: var(--color-primary-element-text, #fff);
}
</style>
