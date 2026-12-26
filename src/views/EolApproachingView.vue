<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<div class="eolView">
		<div class="eol-header">
			<h2 class="eol-title">
				{{ t('stackiq', 'EOL approaching') }}
			</h2>
			<p class="eol-intro" data-testid="eol-window">
				{{
					n(
						'stackiq',
						'Applications in use whose version ends support within the next day, earliest first.',
						'Applications in use whose version ends support within the next {days} days, earliest first.',
						windowDays,
						{ days: windowDays },
					)
				}}
			</p>
			<NcButton
				variant="tertiary"
				:aria-label="t('stackiq', 'Refresh data')"
				@click="loadData">
				<template #icon>
					<NcLoadingIcon v-if="loading" :size="20" />
					<Refresh v-else :size="20" />
				</template>
				{{ t('stackiq', 'Refresh') }}
			</NcButton>
		</div>

		<NcLoadingIcon v-if="loading" :size="40" class="eol-loading" />

		<NcEmptyContent
			v-else-if="rows.length === 0"
			:name="t('stackiq', 'No application in use ends support soon')">
			<template #icon>
				<ClockAlert :size="40" />
			</template>
		</NcEmptyContent>

		<table v-else class="eol-table">
			<thead>
				<tr>
					<th scope="col">
						{{ t('stackiq', 'End of support') }}
					</th>
					<th scope="col">
						{{ t('stackiq', 'Application') }}
					</th>
					<th scope="col">
						{{ t('stackiq', 'Version') }}
					</th>
					<th scope="col">
						{{ t('stackiq', 'Organisation') }}
					</th>
				</tr>
			</thead>
			<tbody>
				<tr v-for="row in rows" :key="row.uuid" class="eol-row">
					<td>{{ row.endDate }}</td>
					<td>
						<router-link
							:to="{
								name: 'GebruikDetail',
								params: { id: row.uuid },
							}">
							{{ row.appName }}
						</router-link>
					</td>
					<td>{{ row.versionLabel }}</td>
					<td>{{ row.organisationName }}</td>
				</tr>
			</tbody>
		</table>
	</div>
</template>

<script>
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { NcButton, NcEmptyContent, NcLoadingIcon } from '@nextcloud/vue'
import ClockAlert from 'vue-material-design-icons/ClockAlert.vue'
import Refresh from 'vue-material-design-icons/Refresh.vue'
import { useLiveCollections } from '../composables/useLiveCollections.js'
import { objectStore } from '../store/store.js'
import { eolWarningWindowDays } from '../utils/eolWarningWindow.js'
import {
	dataOf,
	eolApproachingUsages,
	indexByUuid,
	recordUuid,
	resolveUuid,
} from '../utils/lifecyclePhase.js'
import { fetchObjectTypeCollection } from '../utils/objectTypeCollection.js'

/**
 * @class EolApproachingView
 * @module Views
 * @copyright 2026 Conduction B.V.
 * @license EUPL-1.2
 *
 * The applications-in-use list with the "EOL approaching" filter applied:
 * the usages whose linked version ends support within the app setting
 * `eol_warning_window_days` (default 180), ordered by end-of-support date
 * ascending. A usage whose version already passed end-of-support is not
 * listed. The end-of-support date is read from the version; nothing is
 * copied onto the usage. The filter needs the version of each usage, which
 * OpenRegister's list search cannot join, so it runs over the collections
 * the same way the portfolio roadmap does.
 *
 * @spec openspec/specs/application-lifecycle-tracking/spec.md#scenario-eol-approaching-filter-respects-the-window
 */
export default {
	name: 'EolApproachingView',
	components: {
		ClockAlert,
		NcButton,
		NcEmptyContent,
		NcLoadingIcon,
		Refresh,
	},

	/**
	 * Refetch the collections this view reads when they change.
	 *
	 * @return {object} Empty; the subscriptions are side effects.
	 * @spec openspec/specs/realtime-updates-ui/spec.md
	 */
	setup() {
		useLiveCollections(objectStore, [
			'usage',
			'moduleVersion',
			'module',
			'organization',
		])
		return {}
	},

	data() {
		return {
			loading: true,
			loadError: null,
			windowDays: eolWarningWindowDays(),
		}
	},

	computed: {
		/**
		 * The filtered usages as table rows, earliest end-of-support first.
		 *
		 * @return {Array<object>} The rows.
		 * @spec openspec/specs/application-lifecycle-tracking/spec.md#scenario-eol-approaching-filter-respects-the-window
		 */
		rows() {
			const versions = this.index('moduleVersion')
			const modules = this.index('module')
			const organisations = this.index('organization')
			return eolApproachingUsages(
				objectStore.getCollection('usage')?.results || [],
				versions,
				this.windowDays,
				new Date(),
			).map(({ usage, version, endDate }) => {
				const data = dataOf(usage)
				const moduleUuid = resolveUuid(data.module)
				const organisationUuid = resolveUuid(data.consumer)
				return {
					uuid: recordUuid(usage),
					endDate,
					appName:
						modules[moduleUuid]?.name
						|| moduleUuid
						|| t('stackiq', 'Unknown application'),
					versionLabel: dataOf(version).version || '',
					organisationName:
						organisations[organisationUuid]?.name
						|| organisationUuid
						|| '',
				}
			})
		},
	},

	async mounted() {
		await this.loadData()
	},

	methods: {
		t,
		n,

		/**
		 * The records of one type in the store, by uuid.
		 *
		 * @param {string} type Object type slug.
		 * @return {object} UUID → record.
		 */
		index(type) {
			return indexByUuid(
				objectStore.getCollection(type)?.results || [],
				(record) => record,
			)
		},

		/**
		 * Load the usages, their versions, applications and organisations.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/application-lifecycle-tracking/spec.md#scenario-eol-approaching-filter-respects-the-window
		 */
		async loadData() {
			this.loading = true
			try {
				await Promise.all(
					['usage', 'moduleVersion', 'module', 'organization'].map(
						(type) => fetchObjectTypeCollection(objectStore, type),
					),
				)
			} catch (error) {
				// An unreadable collection leaves the list empty; the empty state says so.
				this.loadError = error
			} finally {
				this.loading = false
			}
		},
	},
}
</script>

<style scoped>
.eolView {
	padding: 16px 24px;
}

.eol-header {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px 16px;
	margin-bottom: 16px;
}

.eol-title {
	margin: 0;
}

.eol-intro {
	flex-basis: 100%;
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.eol-table {
	width: 100%;
	border-collapse: collapse;
}

.eol-table th,
.eol-table td {
	padding: 8px;
	text-align: start;
	border-bottom: 1px solid var(--color-border);
}

.eol-loading {
	margin: 40px auto;
}
</style>
