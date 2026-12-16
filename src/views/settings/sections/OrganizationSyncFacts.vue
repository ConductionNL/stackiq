<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
  -->
<!--
  The organisation sync card's facts (board SkSettingsData): the schedule,
  the last run, the next run and the last run's result line.

  @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-organisation-sync-card-shows-its-schedule-and-last-run-req-fe-312
-->
<template>
	<div class="org-sync-facts" data-testid="org-sync-facts">
		<NcNoteCard v-if="error" type="error">
			{{ error }}
		</NcNoteCard>
		<dl v-else class="org-sync-facts__list">
			<dt>{{ t('stackiq', 'Schedule') }}</dt>
			<dd data-fact="schedule">
				{{ loading ? '…' : schedule }}
			</dd>
			<dt>{{ t('stackiq', 'Last run') }}</dt>
			<dd data-fact="last-run">
				{{ loading ? '…' : lastRun }}
			</dd>
			<dt>{{ t('stackiq', 'Next run') }}</dt>
			<dd data-fact="next-run">
				{{ loading ? '…' : nextRun }}
			</dd>
		</dl>
		<p
			v-if="!loading && result"
			class="org-sync-facts__result"
			data-fact="result">
			{{ result }}
		</p>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcNoteCard } from '@nextcloud/vue'
import {
	fetchSyncFacts,
	lastRunLine,
	nextRunLine,
	resultLine,
	scheduleLabel,
} from '../../../utils/organisationSyncFacts.js'

export default {
	name: 'OrganizationSyncFacts',

	components: {
		NcNoteCard,
	},

	data() {
		return {
			facts: null,
			loading: true,
			error: null,
		}
	},

	computed: {
		/**
		 * The schedule as words.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-organisation-sync-card-shows-its-schedule-and-last-run-req-fe-312
		 */
		schedule() {
			return scheduleLabel(this.facts?.interval)
		},

		/**
		 * The last run's line.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-organisation-sync-card-shows-its-schedule-and-last-run-req-fe-312
		 */
		lastRun() {
			return lastRunLine(this.facts?.lastRun ?? null)
		},

		/**
		 * When the next run is due.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-organisation-sync-card-shows-its-schedule-and-last-run-req-fe-312
		 */
		nextRun() {
			return nextRunLine(this.facts)
		},

		/**
		 * The last run's result line.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-organisation-sync-card-shows-its-schedule-and-last-run-req-fe-312
		 */
		result() {
			return resultLine(this.facts?.lastRun ?? null)
		},
	},

	mounted() {
		this.load()
	},

	methods: {
		t,

		/**
		 * Read the facts again, after a manual sync too.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-organisation-sync-card-shows-its-schedule-and-last-run-req-fe-312
		 */
		async load() {
			this.loading = true
			this.error = null
			try {
				this.facts = await fetchSyncFacts()
			} catch (error) {
				this.error = error.message
			} finally {
				this.loading = false
			}
		},
	},
}
</script>

<style scoped>
.org-sync-facts {
	display: flex;
	flex-direction: column;
	gap: 8px;
	margin-bottom: 16px;
}

.org-sync-facts__list {
	display: grid;
	grid-template-columns: minmax(120px, max-content) 1fr;
	gap: 6px 24px;
	margin: 0;
}

.org-sync-facts__list dt,
.org-sync-facts__list dd {
	margin: 0;
	padding: 0;
	text-align: start;
}

.org-sync-facts__list dt {
	color: var(--color-text-maxcontrast);
}

.org-sync-facts__result {
	margin: 0;
	padding-top: 8px;
	border-top: 1px solid var(--color-border);
}
</style>
