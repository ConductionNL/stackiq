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
import { annualisedCost, isOneOff, parseAmount } from '../../utils/contractCost.js'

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
			const contract = {
				...(this.row ?? {}),
				cost: this.value ?? this.row?.cost,
			}
			if (parseAmount(contract.cost) === null) {
				return ''
			}
			const cost = annualisedCost(contract)
			const format = new Intl.NumberFormat(getCanonicalLocale())
			if (isOneOff(contract) === true) {
				return t('stackiq', '{amount} (one-off)', {
					amount: format.format(cost.oneOff),
				})
			}
			return format.format(cost.annual)
		},
	},
}
</script>
