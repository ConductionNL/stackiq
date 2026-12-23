<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<!--
 - Environment feed admin section (environment-status-feed): choose an integriq
 - source and whether it is an instance we run or a self-hosted one, then set up
 - the flows that keep its environment current. The source and its credential
 - live in integriq; this section never sees them. Admin-gated server-side by
 - #[AuthorizedAdminSetting(StackiqAdmin::class)] on every endpoint it calls.
 -->

<template>
	<AlwaysVisibleSection
		id="section-environment-feed"
		:name="t('stackiq', 'Environment feed')"
		:description="
			t(
				'stackiq',
				'Keep client environments current from their Nextcloud instances. Add the instance as a source in integriq first; stackiq never holds its password.',
			)
		"
		:loading="loading"
		:loadingText="t('stackiq', 'Loading the environment feed…')">
		<NcNoteCard v-if="status.available === false" type="warning">
			{{
				t(
					'stackiq',
					"OpenRegister's flow engine is not available, so the environment feed cannot run.",
				)
			}}
		</NcNoteCard>

		<ul
			v-if="sources.length > 0"
			class="environment-feed-sources"
			data-testid="environment-feed-sources">
			<li v-for="entry in sources" :key="entry.ref">
				{{
					t('stackiq', '{host}: {kind}, set up on {date}', {
						host: entry.host,
						kind: kindLabel(entry.kind),
						date: entry.date,
					})
				}}
			</li>
		</ul>

		<div class="environment-feed-form">
			<NcSelect
				v-model="kind"
				:options="kinds"
				label="label"
				:clearable="false"
				:inputLabel="t('stackiq', 'Kind of environment')" />
			<p class="help-text">
				{{ kindHelp }}
			</p>
			<NcTextField
				v-model="source"
				:label="t('stackiq', 'Integriq source')"
				:helperText="
					t('stackiq', 'The slug of the instance source in integriq.')
				" />
			<NcButton
				variant="primary"
				:disabled="!kind || source.trim() === '' || saving"
				@click="setUp">
				<template #icon>
					<NcLoadingIcon v-if="saving" :size="20" />
					<SwapHorizontal v-else :size="20" />
				</template>
				{{ t('stackiq', 'Set up the feed') }}
			</NcButton>
		</div>

		<NcNoteCard v-if="refusal" type="error">
			{{ refusal }}
		</NcNoteCard>
	</AlwaysVisibleSection>
</template>

<script>
import { showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import {
	NcButton,
	NcLoadingIcon,
	NcNoteCard,
	NcSelect,
	NcTextField,
} from '@nextcloud/vue'
import { defineComponent } from 'vue'
import SwapHorizontal from 'vue-material-design-icons/SwapHorizontal.vue'
import AlwaysVisibleSection from '../../../components/AlwaysVisibleSection.vue'
import { apiRequest } from '../../../utils/adminApi.js'

/**
 * Environment feed set-up, one integriq source at a time.
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-001-integriq-feeds-environments-without-stackiq-holding-a-credential
 */
export default defineComponent({
	name: 'EnvironmentFeed',
	components: {
		AlwaysVisibleSection,
		NcButton,
		NcLoadingIcon,
		NcNoteCard,
		NcSelect,
		NcTextField,
		SwapHorizontal,
	},

	data() {
		return {
			loading: true,
			saving: false,
			status: { sources: {} },
			kind: null,
			source: '',
			refusal: '',
		}
	},

	computed: {
		/**
		 * @return {Array<{id: string, label: string}>} The kinds the server offers, labelled.
		 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-001-integriq-feeds-environments-without-stackiq-holding-a-credential
		 */
		kinds() {
			return (this.status.kinds || ['instance', 'self-hosted']).map((id) => ({
				id,
				label: this.kindLabel(id),
			}))
		},

		/**
		 * @return {string} What the chosen kind reads, and how often.
		 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-003-every-source-has-an-interval-and-late-data-reads-as-stale
		 */
		kindHelp() {
			const helps = this.kindHelps()
			return helps[this.kind && this.kind.id] || helps.instance
		},

		/**
		 * @return {Array<{ref: string, host: string, kind: string, date: string}>} The set-up sources.
		 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-001-integriq-feeds-environments-without-stackiq-holding-a-credential
		 */
		sources() {
			return Object.entries(this.status.sources || {}).map(
				([ref, source]) => ({
					ref,
					host: source.host || source.source || ref,
					kind: source.kind,
					date: source.setUpAt
						? new Date(source.setUpAt).toLocaleDateString()
						: '',
				}),
			)
		},
	},

	async mounted() {
		await this.load()
	},

	methods: {
		t,

		/**
		 * @param {string} kind The kind id.
		 * @return {string} Its label.
		 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-001-integriq-feeds-environments-without-stackiq-holding-a-credential
		 */
		kindLabel(kind) {
			const labels = {
				platform: t('stackiq', 'Platform we run'),
				'self-hosted': t('stackiq', 'Self-hosted by the client'),
			}
			return labels[kind] || t('stackiq', 'Instance we run')
		},

		/**
		 * @return {{[kind: string]: string}} What each kind reads, and how often.
		 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-003-every-source-has-an-interval-and-late-data-reads-as-stale
		 */
		kindHelps() {
			return {
				platform: t(
					'stackiq',
					'Reads every environment on the platform, with its version and apps, from the platform portal every hour.',
				),

				'self-hosted': t(
					'stackiq',
					'Reads the public version once a day. Nothing is installed on the client.',
				),

				instance: t(
					'stackiq',
					'Reads the version, apps and users every hour, and checks that the instance answers every 5 minutes.',
				),
			}
		},

		/**
		 * Read the set-up sources.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-001-integriq-feeds-environments-without-stackiq-holding-a-credential
		 */
		async load() {
			this.loading = true
			try {
				this.status = await apiRequest('environments/feed')
				this.kind = this.kinds[0] || null
			} catch (error) {
				this.refusal = error.message
			} finally {
				this.loading = false
			}
		},

		/**
		 * Set up the feed for the chosen source; show what the server refused, word for word.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-001-integriq-feeds-environments-without-stackiq-holding-a-credential
		 */
		async setUp() {
			this.saving = true
			this.refusal = ''
			try {
				const result = await apiRequest('environments/feed', {
					method: 'POST',
					body: { kind: this.kind.id, source: this.source.trim() },
				})
				showSuccess(
					t('stackiq', 'The feed for {host} is set up.', {
						host: result.host,
					}),
				)
				this.source = ''
				this.status = await apiRequest('environments/feed')
			} catch (error) {
				this.refusal = error.message
			} finally {
				this.saving = false
			}
		},
	},
})
</script>

<style scoped>
.environment-feed-form {
	display: flex;
	flex-direction: column;
	gap: 12px;
	max-width: 560px;
}

.help-text {
	color: var(--color-text-maxcontrast);
}
</style>
