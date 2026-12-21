<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<!-- Board SkSettingsData, card "Voorbeeldgegevens": what loading puts
	     in place, and one button that loads it. -->
	<NcSettingsSection
		:name="t('stackiq', 'Example data')"
		:description="
			t(
				'stackiq',
				'Puts a set of examples in place, so a new installation can be tried right away',
			)
		"
		data-testid="stackiq-example-data">
		<p v-if="loading" class="example-data__loading">
			<NcLoadingIcon :size="20" />
		</p>
		<NcNoteCard
			v-else-if="dataset && contents"
			type="info"
			data-testid="example-data-contents">
			{{ contents }}
		</NcNoteCard>
		<NcNoteCard
			v-else-if="dataset"
			type="info"
			data-testid="example-data-contents">
			{{
				n(
					'stackiq',
					'Loads {count} example object for every schema this app supplies. Safe to run more than once.',
					'Loads {count} example objects for every schema this app supplies. Safe to run more than once.',
					dataset.objectCount,
					{ count: dataset.objectCount },
				)
			}}
		</NcNoteCard>
		<p v-else class="example-data__none" data-testid="example-data-none">
			{{ t('stackiq', 'This installation ships no example data.') }}
		</p>
		<div class="example-data__actions">
			<NcButton
				variant="secondary"
				data-testid="example-data-load"
				:disabled="loading || installing || !dataset"
				@click="load">
				<template #icon>
					<NcLoadingIcon v-if="installing" :size="20" />
					<TrayArrowUp v-else :size="20" />
				</template>
				{{ t('stackiq', 'Load example data') }}
			</NcButton>
		</div>
	</NcSettingsSection>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import {
	NcButton,
	NcLoadingIcon,
	NcNoteCard,
	NcSettingsSection,
} from '@nextcloud/vue'
import { defineComponent } from 'vue'
import TrayArrowUp from 'vue-material-design-icons/TrayArrowUp.vue'
import { apiRequest } from '../../../utils/adminApi.js'

/** The dataset id that means "load nothing" (DemoDataServiceInterface::NONE_DATASET). */
const NONE_DATASET = 'none'

/** The schema slugs the board's card names, in its order: applications, organisations, connections, contracts. */
const NAMED_SCHEMAS = ['module', 'organization', 'connection', 'catalogContract']

/**
 * The Data tab's example data card: it reads the datasets the setup wizard
 * offers, says how many objects the shipped one carries, and loads it through
 * the same setup action the wizard's Load button posts.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/tasks.md#2-1
 * @spec openspec/specs/first-time-setup/spec.md
 */
export default defineComponent({
	name: 'ExampleData',
	components: {
		NcButton,
		NcLoadingIcon,
		NcNoteCard,
		NcSettingsSection,
		TrayArrowUp,
	},

	/**
	 * @return {object} Component data.
	 */
	data() {
		return {
			loading: true,
			installing: false,
			dataset: null,
		}
	},

	computed: {
		/**
		 * The board's sentence naming what loading puts in place (so many
		 * applications, organisations, connections and contracts), or null when
		 * the dataset does not carry all four, so the card falls back to the total.
		 *
		 * @return {string|null} The sentence.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		contents() {
			const perSchema = (this.dataset && this.dataset.objectsPerSchema) || {}
			const [modules, organisations, connections, contracts] =
				NAMED_SCHEMAS.map((slug) => Number(perSchema[slug]) || 0)
			if (!modules || !organisations || !connections || !contracts) {
				return null
			}
			return t(
				'stackiq',
				'Loads {applications}, {organisations}, {connections} and {contracts}, among {total} example objects. Safe to run more than once.',
				{
					applications: n(
						'stackiq',
						'{count} application',
						'{count} applications',
						modules,
						{ count: modules },
					),
					organisations: n(
						'stackiq',
						'{count} organisation',
						'{count} organisations',
						organisations,
						{ count: organisations },
					),
					connections: n(
						'stackiq',
						'{count} connection',
						'{count} connections',
						connections,
						{ count: connections },
					),
					contracts: n(
						'stackiq',
						'{count} contract',
						'{count} contracts',
						contracts,
						{ count: contracts },
					),
					total: this.dataset.objectCount,
				},
			)
		},
	},

	/**
	 * Read the datasets on mount.
	 *
	 * @return {Promise<void>}
	 */
	async mounted() {
		await this.loadDatasets()
	},

	methods: {
		t,
		n,

		/**
		 * Read the datasets the setup status offers and keep the first one
		 * that loads something.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/tasks.md#2-1
		 */
		async loadDatasets() {
			this.loading = true
			try {
				const status = await apiRequest('setup/status')
				const datasets = Array.isArray(status.datasets)
					? status.datasets
					: []
				this.dataset =
					datasets.find(
						(dataset) =>
							dataset.id !== NONE_DATASET && dataset.objectCount > 0,
					) || null
			} catch (error) {
				this.dataset = null
				showError(
					t('stackiq', 'Could not read the example data')
						+ ': '
						+ error.message,
				)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Load the example dataset through the setup action.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/tasks.md#2-1
		 */
		async load() {
			if (!this.dataset) {
				return
			}
			this.installing = true
			try {
				const result = await apiRequest('setup/action/load-demo-data', {
					method: 'POST',
					body: { dataset: this.dataset.id },
				})
				if (result.success === false) {
					throw new Error(result.message || '')
				}
				showSuccess(t('stackiq', 'Example data loaded'))
			} catch (error) {
				showError(
					t('stackiq', 'Could not load the example data')
						+ ': '
						+ error.message,
				)
			} finally {
				this.installing = false
			}
		},
	},
})
</script>

<style scoped>
.example-data__actions {
	display: flex;
	gap: 8px;
	margin-top: 12px;
}

.example-data__none {
	color: var(--color-text-maxcontrast);
}
</style>
