<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<!-- Board SkSettingsData, card "Standaarden in bulk bijwerken": what the
	     run reads, and one button that brings every application's standards in line. -->
	<NcSettingsSection
		:name="t('stackiq', 'Update standards in bulk')"
		:description="
			t(
				'stackiq',
				'Brings the standards of every application in line with their compliance claims in one run',
			)
		"
		data-testid="stackiq-standards-bulk-update">
		<p v-if="!configured && !loading" class="standards-bulk-update__empty">
			{{
				t(
					'stackiq',
					'The catalogue register is not configured yet, so there is nothing to update.',
				)
			}}
		</p>
		<dl v-else class="standards-bulk-update__facts">
			<dt>{{ t('stackiq', 'Compliance claims') }}</dt>
			<dd data-testid="standards-bulk-update-count">
				{{ loading ? '…' : complianceCount.toLocaleString() }}
			</dd>
			<dt>{{ t('stackiq', 'Overdue') }}</dt>
			<dd data-testid="standards-bulk-update-overdue">
				{{ overdueLine }}
			</dd>
		</dl>
		<div class="standards-bulk-update__actions">
			<NcButton
				variant="secondary"
				:disabled="!configured || loading || syncing"
				@click="dialogOpen = true">
				<template #icon>
					<NcLoadingIcon v-if="syncing" :size="20" />
					<SyncIcon v-else :size="20" />
				</template>
				{{ t('stackiq', 'Update all') }}
			</NcButton>
		</div>

		<BulkSyncDialog
			:open="dialogOpen"
			:complianceCount="complianceCount"
			@update:open="dialogOpen = $event"
			@loadingChange="syncing = $event"
			@synced="refreshAll" />
	</NcSettingsSection>
</template>

<script>
import axios from '@nextcloud/axios'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcLoadingIcon, NcSettingsSection } from '@nextcloud/vue'
import { defineComponent } from 'vue'
import SyncIcon from 'vue-material-design-icons/Sync.vue'
import BulkSyncDialog from '../../../modals/BulkSyncDialog.vue'
import { useSettingsStore } from '../../../store/modules/settings.js'

/**
 * The Data tab's standards bulk update card: the number of compliance claims
 * the run reads, and "Update all", which opens the bulk sync dialog. It reads
 * the object counts the settings store already holds and loads them only when
 * nothing has loaded them yet.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */
export default defineComponent({
	name: 'StandardsBulkUpdate',

	components: {
		BulkSyncDialog,
		NcButton,
		NcLoadingIcon,
		NcSettingsSection,
		SyncIcon,
	},

	/**
	 * The shared settings store, which holds the object counts.
	 *
	 * @return {{store: object}} The store.
	 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
	 */
	setup() {
		return { store: useSettingsStore() }
	},

	data() {
		return {
			dialogOpen: false,
			syncing: false,
			overdue: null,
			overdueLoading: true,
		}
	},

	computed: {
		/**
		 * The Compliancy row of the object statistics, or null.
		 *
		 * @return {object|null} The row.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		complianceRow() {
			return (
				(this.store.formattedStatistics || []).find(
					(row) => row.type === 'Compliancy',
				) || null
			)
		},

		/**
		 * Whether the catalogue register is configured, so there is something to update.
		 *
		 * @return {boolean} True when configured.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		configured() {
			return (
				this.complianceRow !== null && this.complianceRow.configured === true
			)
		},

		/**
		 * The number of compliance claims the run reads.
		 *
		 * @return {number} The count, 0 when unknown.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		complianceCount() {
			return this.complianceRow ? this.complianceRow.count : 0
		},

		/**
		 * The overdue line (board SkSettingsData, Achterstallig): how many
		 * applications' standards are out of step with their compliance
		 * claims, as the daily count or the last Update all left it.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
		 */
		overdueLine() {
			if (this.overdueLoading) {
				return '…'
			}
			if (this.overdue === null) {
				return t('stackiq', 'Not counted yet')
			}
			return n(
				'stackiq',
				'%n application whose standards are out of step with its compliance claims',
				'%n applications whose standards are out of step with their compliance claims',
				this.overdue.overdue,
			)
		},

		/**
		 * Whether the object counts are loading.
		 *
		 * @return {boolean} True while loading.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		loading() {
			return this.store.loadingStatistics === true
		},
	},

	/**
	 * Load the object counts when no other section has: the statistics are
	 * shared, so a tab opened after General adds no request.
	 *
	 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
	 */
	mounted() {
		if (
			!this.loading
			&& !(this.store.statistics && this.store.statistics.timestamp)
		) {
			this.refresh()
		}
		this.loadOverdue()
	},

	methods: {
		t,
		n,

		/**
		 * Reload the object counts, after a run or when none are loaded.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		async refresh() {
			await this.store.loadStatistics()
		},

		/**
		 * Read the stored overdue count; a failure leaves it uncounted.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
		 */
		async loadOverdue() {
			this.overdueLoading = true
			try {
				const { data } = await axios.get(
					generateUrl('/apps/stackiq/api/standards/overdue'),
				)
				this.overdue = data?.overdue ?? null
			} catch {
				this.overdue = null
			} finally {
				this.overdueLoading = false
			}
		},

		/**
		 * After Update all: the object counts and the overdue count again.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
		 */
		async refreshAll() {
			await Promise.all([this.refresh(), this.loadOverdue()])
		},
	},
})
</script>

<style scoped>
.standards-bulk-update__facts {
	display: grid;
	grid-template-columns: max-content 1fr;
	gap: 8px 16px;
	margin: 0;
}

.standards-bulk-update__facts dt {
	color: var(--color-text-maxcontrast);
}

.standards-bulk-update__facts dd {
	margin: 0;
}

.standards-bulk-update__empty {
	color: var(--color-text-maxcontrast);
}

.standards-bulk-update__actions {
	margin-top: 12px;
}
</style>
