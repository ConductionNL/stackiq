<!--
SPDX-License-Identifier: EUPL-1.2
Copyright (C) 2026 Conduction B.V.

ContractCostCell.vue

Table cell widget `contractCost`: on the Contracten list, the contract's
annualised cost (monthly x12, yearly x1), or its amount marked as one-off.
Derived from contractCost.js, never stored.

@spec openspec/specs/contract-administration/spec.md#requirement-annualised-cost-is-derived-and-totalled
-->

<template>
	<span class="contract-cost-cell" data-testid="contract-cost-cell">{{
		label
	}}</span>
</template>

<script>
import { getCanonicalLocale, translate as t } from '@nextcloud/l10n'
import { costFigure } from '../../utils/contractCost.js'

export default {
	name: 'ContractCostCell',

	props: {
		/** The cell value: the contract's cost. */
		value: {
			type: [Number, String],
			default: null,
		},

		/** The contract row. */
		row: {
			type: Object,
			default: null,
		},
	},

	computed: {
		/**
		 * @return {string} The annualised cost, the one-off amount, or empty without a cost.
		 * @spec openspec/specs/contract-administration/spec.md#requirement-annualised-cost-is-derived-and-totalled
		 */
		label() {
			const figure = costFigure(
				{ ...(this.row ?? {}), cost: this.value ?? this.row?.cost },
				getCanonicalLocale(),
			)
			if (figure === null) {
				return ''
			}
			return figure.oneOff
				? t('stackiq', '{amount} (one-off)', { amount: figure.amount })
				: figure.amount
		},
	},
}
</script>
