<!--
SPDX-License-Identifier: EUPL-1.2
Copyright (C) 2026 Conduction B.V.

SupportStateCell.vue

Table cell widget `supportState`: on a list of compliance claims, whether the
row's support is verified (a reviewer outside the supplier checked the
evidence), claimed (only the supplier's word) or does not meet, with the same
icon and label as the compliance matrix.

@spec openspec/specs/module-compliance-assessment/spec.md#requirement-catalog-can-be-filtered-by-supported-standard
-->

<template>
	<span
		v-if="state !== 'none'"
		class="support-state-cell"
		:class="`support-state-cell--${state}`"
		data-testid="support-state-cell"
		:data-state="state">
		<CheckCircle
			v-if="state === 'verified'"
			:size="16"
			class="support-state-cell__icon support-state-cell__icon--verified" />
		<CloseCircle
			v-else-if="state === 'not-met'"
			:size="16"
			class="support-state-cell__icon support-state-cell__icon--not-met" />
		<HelpCircle
			v-else
			:size="16"
			class="support-state-cell__icon support-state-cell__icon--claimed" />
		{{ label }}
	</span>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import CheckCircle from 'vue-material-design-icons/CheckCircle.vue'
import CloseCircle from 'vue-material-design-icons/CloseCircle.vue'
import HelpCircle from 'vue-material-design-icons/HelpCircle.vue'
import {
	CELL,
	dataOf,
	recordSupportState,
	resolveUuid,
} from '../../utils/complianceMatrix.js'

export default {
	name: 'SupportStateCell',

	components: { CheckCircle, CloseCircle, HelpCircle },

	props: {
		/** The cell value; the state is read from the whole row. */
		value: {
			type: [Boolean, String, Object, Array, Number],
			default: null,
		},

		/** The compliancy row, or the module row when `states` is given. */
		row: {
			type: Object,
			default: null,
		},

		/**
		 * Support state per module uuid (from `moduleSupportStates`), for a
		 * module list filtered on a standard: the row is then a module and its
		 * state is read here instead of from the row itself.
		 */
		states: {
			type: Object,
			default: null,
		},
	},

	computed: {
		/**
		 * @return {string} verified, claimed, not-met or none.
		 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-catalog-can-be-filtered-by-supported-standard
		 */
		state() {
			if (this.states) {
				const data = dataOf(this.row)
				const uuid = resolveUuid(
					this.row?.uuid ?? this.row?.id ?? data.uuid ?? data.id,
				)
				return this.states[uuid] ?? CELL.NONE
			}
			return recordSupportState(this.row)
		},

		/**
		 * @return {string} The translated label of the state.
		 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-catalog-can-be-filtered-by-supported-standard
		 */
		label() {
			if (this.state === CELL.VERIFIED) {
				return t('stackiq', 'Verified')
			}
			if (this.state === CELL.NOT_MET) {
				return t('stackiq', 'Does not meet')
			}
			return t('stackiq', 'Claimed')
		},
	},
}
</script>

<style scoped>
.support-state-cell {
	display: inline-flex;
	align-items: center;
	gap: 4px;
}

.support-state-cell__icon--verified {
	color: var(--color-success);
}

.support-state-cell__icon--claimed {
	color: var(--color-warning);
}

.support-state-cell__icon--not-met {
	color: var(--color-error);
}
</style>
