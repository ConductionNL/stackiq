<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
  -->
<!--
  Check a model file: the admin picks an exchange file and a mode, and reads
  what the round trip through stackiq loses, per category.

  The card's round-trip line (board SkSettingsData) names the last
  check; View report shows its report, Check round trip opens the check.

  @spec openspec/changes/archive/2026-11-25-architecture-round-trip-check/specs/archimate-round-trip-check/spec.md#requirement-req-art-004-the-admin-settings-page-shall-show-the-round-trip-report
  @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/archimate-round-trip-check/spec.md#requirement-req-art-005-the-data-tab-shall-show-the-last-round-trip-check
-->
<template>
	<div class="round-trip-check">
		<!-- Board SkSettingsData: under a rule, the last check's line with
		     View report and Check round trip beside it. -->
		<div class="round-trip-check__last" data-testid="round-trip-last">
			<p class="round-trip-check__line" data-testid="round-trip-line">
				{{ line }}
			</p>
			<div class="round-trip-check__actions">
				<NcButton
					v-if="report"
					variant="tertiary"
					data-testid="round-trip-view-report"
					:aria-expanded="showReport ? 'true' : 'false'"
					@click="showReport = !showReport">
					{{
						showReport
							? t('stackiq', 'Hide report')
							: t('stackiq', 'View report')
					}}
				</NcButton>
				<NcButton
					variant="secondary"
					data-testid="round-trip-open-check"
					:aria-expanded="showForm ? 'true' : 'false'"
					@click="showForm = !showForm">
					{{ t('stackiq', 'Check round trip') }}
				</NcButton>
			</div>
		</div>

		<div
			v-if="showForm"
			class="round-trip-check__form"
			data-testid="round-trip-form">
			<h4>{{ t('stackiq', 'Check a model file') }}</h4>
			<p class="round-trip-check__hint">
				{{
					t(
						'stackiq',
						'See what an exchange file loses on its way through the import and the export.',
					)
				}}
			</p>

			<input
				type="file"
				accept=".xml,.archimate"
				data-testid="round-trip-file"
				:aria-label="t('stackiq', 'Model file to check')"
				@change="onFileChange" />

			<div
				class="round-trip-check__modes"
				role="radiogroup"
				:aria-label="t('stackiq', 'Check mode')">
				<NcCheckboxRadioSwitch
					v-model="mode"
					type="radio"
					name="round-trip-mode"
					:value="modes.before">
					{{ t('stackiq', 'Before import (nothing is written)') }}
				</NcCheckboxRadioSwitch>
				<NcCheckboxRadioSwitch
					v-model="mode"
					type="radio"
					name="round-trip-mode"
					:value="modes.against">
					{{ t('stackiq', 'Against the imported model') }}
				</NcCheckboxRadioSwitch>
			</div>

			<NcButton
				variant="secondary"
				data-testid="check"
				:disabled="!file || checking"
				@click="runCheck">
				<template #icon>
					<NcLoadingIcon v-if="checking" :size="20" />
				</template>
				{{ checking ? t('stackiq', 'Checking…') : t('stackiq', 'Check') }}
			</NcButton>
		</div>

		<NcNoteCard v-if="error" type="error">
			{{ error }}
		</NcNoteCard>

		<div
			v-if="report && showReport"
			class="round-trip-check__result"
			data-testid="round-trip-result">
			<NcNoteCard :type="summaryType">
				{{ summary }}
			</NcNoteCard>

			<table v-if="rows.length > 0" class="round-trip-check__table">
				<thead>
					<tr>
						<th scope="col">
							{{ t('stackiq', 'Category') }}
						</th>
						<th scope="col">
							{{ t('stackiq', 'In the file') }}
						</th>
						<th scope="col">
							{{ t('stackiq', 'After the round trip') }}
						</th>
						<th scope="col">
							{{ t('stackiq', 'Missing') }}
						</th>
						<th scope="col">
							{{ t('stackiq', 'Extra') }}
						</th>
						<th scope="col">
							{{ t('stackiq', 'Changed') }}
						</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="row in rows" :key="row.key" :data-category="row.key">
						<th scope="row">
							{{ row.label }}
						</th>
						<td>{{ row.source }}</td>
						<td>{{ row.result }}</td>
						<td>{{ row.missing }}</td>
						<td>{{ row.extra }}</td>
						<td>{{ row.changed }}</td>
					</tr>
				</tbody>
			</table>

			<details
				v-for="row in lossyRows"
				:key="'examples-' + row.key"
				class="round-trip-check__examples">
				<summary>
					{{
						t('stackiq', 'Examples: {category}', { category: row.label })
					}}
				</summary>
				<ul>
					<li
						v-for="example in row.examples"
						:key="example.kind + example.identifier">
						{{ exampleLine(example) }}
					</li>
				</ul>
			</details>
		</div>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcLoadingIcon,
	NcNoteCard,
} from '@nextcloud/vue'
import {
	checkRoundTrip,
	fetchLastRoundTrip,
	MODE_AGAINST_IMPORTED,
	MODE_BEFORE_IMPORT,
	roundTripLine,
	roundTripRows,
	roundTripSummary,
} from '../../../utils/archiMateRoundTrip.js'

export default {
	name: 'ArchiMateRoundTripCheck',

	components: {
		NcButton,
		NcCheckboxRadioSwitch,
		NcLoadingIcon,
		NcNoteCard,
	},

	data() {
		return {
			file: null,
			mode: MODE_BEFORE_IMPORT,
			modes: { before: MODE_BEFORE_IMPORT, against: MODE_AGAINST_IMPORTED },
			checking: false,
			report: null,
			error: null,
			showForm: false,
			showReport: false,
		}
	},

	computed: {
		/**
		 * The board's round-trip line for the last check.
		 *
		 * @return {string}
		 *
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/archimate-round-trip-check/spec.md#requirement-req-art-005-the-data-tab-shall-show-the-last-round-trip-check
		 */
		line() {
			return roundTripLine(this.report)
		},

		/**
		 * One row per category of the report.
		 *
		 * @return {Array<object>}
		 *
		 * @spec openspec/changes/archive/2026-11-25-architecture-round-trip-check/specs/archimate-round-trip-check/spec.md#requirement-req-art-004-the-admin-settings-page-shall-show-the-round-trip-report
		 */
		rows() {
			return roundTripRows(this.report)
		},

		/**
		 * The rows with losses and examples, each shown as an expandable list.
		 *
		 * @return {Array<object>}
		 *
		 * @spec openspec/changes/archive/2026-11-25-architecture-round-trip-check/specs/archimate-round-trip-check/spec.md#requirement-req-art-004-the-admin-settings-page-shall-show-the-round-trip-report
		 */
		lossyRows() {
			return this.rows.filter((row) => row.lossy && row.examples.length > 0)
		},

		/**
		 * The summary line of the report.
		 *
		 * @return {string}
		 *
		 * @spec openspec/changes/archive/2026-11-25-architecture-round-trip-check/specs/archimate-round-trip-check/spec.md#requirement-req-art-004-the-admin-settings-page-shall-show-the-round-trip-report
		 */
		summary() {
			return roundTripSummary(this.report)
		},

		/**
		 * The note type of the summary: warning for losses or a model not imported, success otherwise.
		 *
		 * @return {string}
		 *
		 * @spec openspec/changes/archive/2026-11-25-architecture-round-trip-check/specs/archimate-round-trip-check/spec.md#requirement-req-art-004-the-admin-settings-page-shall-show-the-round-trip-report
		 */
		summaryType() {
			if (this.report?.imported === false) {
				return 'warning'
			}
			return this.rows.some((row) => row.lossy) ? 'warning' : 'success'
		},
	},

	/**
	 * Read the last check for the card's round-trip line.
	 *
	 * @return {Promise<void>}
	 *
	 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/archimate-round-trip-check/spec.md#requirement-req-art-005-the-data-tab-shall-show-the-last-round-trip-check
	 */
	async mounted() {
		try {
			const last = await fetchLastRoundTrip()
			// A check that answered while the request ran wins.
			if (this.report === null) {
				this.report = last
			}
		} catch (error) {
			this.error = error.message
		}
	},

	methods: {
		t,

		/**
		 * Keep the picked file and drop an earlier result.
		 *
		 * @param {Event} event The change event of the file input.
		 * @return {void}
		 *
		 * @spec openspec/changes/archive/2026-11-25-architecture-round-trip-check/specs/archimate-round-trip-check/spec.md#requirement-req-art-004-the-admin-settings-page-shall-show-the-round-trip-report
		 */
		onFileChange(event) {
			this.file = event.target.files?.[0] ?? null
			this.error = null
		},

		/**
		 * Run the check on the picked file in the chosen mode.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/archive/2026-11-25-architecture-round-trip-check/specs/archimate-round-trip-check/spec.md#requirement-req-art-004-the-admin-settings-page-shall-show-the-round-trip-report
		 */
		async runCheck() {
			if (!this.file) {
				return
			}
			this.checking = true
			this.error = null
			try {
				this.report = await checkRoundTrip(this.file, this.mode)
				this.showReport = true
			} catch (error) {
				this.error = error.message
			} finally {
				this.checking = false
			}
		},

		/**
		 * One example as a line: what happened, the identifier, the name and the changed fields.
		 *
		 * @param {object} example An example from the report.
		 * @return {string}
		 *
		 * @spec openspec/changes/archive/2026-11-25-architecture-round-trip-check/specs/archimate-round-trip-check/spec.md#requirement-req-art-004-the-admin-settings-page-shall-show-the-round-trip-report
		 */
		exampleLine(example) {
			const kinds = {
				missing: t('stackiq', 'Missing'),
				extra: t('stackiq', 'Extra'),
				changed: t('stackiq', 'Changed'),
			}
			const name = example.name ? ` (${example.name})` : ''
			const fields =
				Array.isArray(example.fields) && example.fields.length > 0
					? `: ${example.fields.join(', ')}`
					: ''
			return `${kinds[example.kind] ?? example.kind}: ${example.identifier}${name}${fields}`
		},
	},
}
</script>

<style scoped>
.round-trip-check {
	margin-top: 24px;
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.round-trip-check__last {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 8px 16px;
	padding-top: 16px;
	border-top: 1px solid var(--color-border);
}

.round-trip-check__line {
	flex: 1 1 320px;
	margin: 0;
}

.round-trip-check__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.round-trip-check__form {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.round-trip-check__hint {
	color: var(--color-text-maxcontrast);
}

.round-trip-check__table {
	border-collapse: collapse;
	width: 100%;
}

.round-trip-check__table th,
.round-trip-check__table td {
	padding: 4px 8px;
	border-bottom: 1px solid var(--color-border);
	text-align: start;
}
</style>
