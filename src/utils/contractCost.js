/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * contractCost — annualised cost derivation for catalog contracts.
 *
 * A contract carries `kosten` (amount) and `kostenPeriode` (period). The
 * portfolio question "what does this application cost per year" needs a
 * single comparable annual figure:
 *
 *   - `Maandelijks` (monthly) → amount × 12
 *   - `Jaarlijks`   (yearly)  → amount × 1
 *   - `Eenmalig`    (one-off) → EXCLUDED from the annual figure (annualising a
 *     one-off is a lie); reported separately as a one-off.
 *
 * Derived figures are never persisted — they are computed at render time
 * (design Decision: no stored derived costs).
 *
 * @module utils/contractCost
 * @author Ruben Linde
 * @copyright 2026 Conduction B.V.
 * @license EUPL-1.2
 *
 * @spec openspec/specs/contract-administration/spec.md
 */

import { translate } from '@nextcloud/l10n'
import { dataOf } from './lifecyclePhase.js'

/**
 * Period constants matching the contract schema's `kostenPeriode` enum.
 *
 * @type {{MONTHLY: string, YEARLY: string, ONEOFF: string}}
 */
export const PERIOD = Object.freeze({
	MONTHLY: 'Monthly',
	YEARLY: 'Annually',
	ONEOFF: 'One-off',
})

/**
 * Coerce a cost value to a finite number, or null when not derivable.
 *
 * @param {*} value A raw `kosten` value (number or numeric string).
 * @return {number|null} The numeric amount, or null.
 *
 * @spec openspec/specs/contract-administration/spec.md
 */
export function parseAmount(value) {
	if (typeof value === 'number' && Number.isFinite(value)) {
		return value
	}
	if (typeof value === 'string' && value.trim() !== '') {
		const n = Number(value.replace(',', '.'))
		return Number.isFinite(n) ? n : null
	}
	return null
}

/**
 * Annualised cost of a single contract.
 *
 * Returns `{ annual, oneOff }`:
 *   - `annual` — the per-year figure for `Maandelijks`/`Jaarlijks`, else 0;
 *   - `oneOff` — the amount for `Eenmalig`, else 0.
 * An unknown/absent period or unparseable amount yields zeros (never throws).
 *
 * @param {object} contract A contract record (OR object or data bag).
 * @return {{annual: number, oneOff: number}} The split cost.
 *
 * @spec openspec/specs/contract-administration/spec.md
 */
export function annualisedCost(contract) {
	const data = dataOf(contract)
	const amount = parseAmount(data.cost)
	if (amount === null) {
		return { annual: 0, oneOff: 0 }
	}

	switch (data.costPeriod) {
		case PERIOD.MONTHLY:
			return { annual: amount * 12, oneOff: 0 }
		case PERIOD.YEARLY:
			return { annual: amount, oneOff: 0 }
		case PERIOD.ONEOFF:
			return { annual: 0, oneOff: amount }
		default:
			// Unknown period: do not annualise an amount we can't classify.
			return { annual: 0, oneOff: 0 }
	}
}

/**
 * Total annualised cost across a set of contracts.
 *
 * @param {Array<object>} contracts Contract records.
 * @return {{annual: number, oneOff: number}} Summed split cost.
 *
 * @spec openspec/specs/contract-administration/spec.md
 */
export function totalAnnualisedCost(contracts) {
	return (contracts || []).reduce(
		(acc, contract) => {
			const { annual, oneOff } = annualisedCost(contract)
			return { annual: acc.annual + annual, oneOff: acc.oneOff + oneOff }
		},
		{ annual: 0, oneOff: 0 },
	)
}

/**
 * Whether a contract is a one-off (Eenmalig) — useful for marking it in lists.
 *
 * @param {object} contract A contract record.
 * @return {boolean} True when the contract's period is Eenmalig.
 *
 * @spec openspec/specs/contract-administration/spec.md
 */
export function isOneOff(contract) {
	return dataOf(contract).costPeriod === PERIOD.ONEOFF
}

/**
 * The statuses of a contract that still runs, and so counts toward what an
 * application costs per year.
 *
 * @type {Array<string>}
 */
export const RUNNING_STATUSES = Object.freeze(['Active', 'Expiring'])

/**
 * Whether a contract still runs (status Active or Expiring).
 *
 * @param {object} contract A contract record.
 * @return {boolean} True when it counts toward the yearly total.
 *
 * @spec openspec/specs/contract-administration/spec.md
 */
export function isRunning(contract) {
	return RUNNING_STATUSES.includes(dataOf(contract).status)
}

/**
 * The cost of one contract as a list shows it: the annualised amount for a
 * monthly or yearly contract, the amount marked as one-off for a one-off
 * contract, and '' when there is no amount.
 *
 * @param {object} contract A contract record.
 * @param {{format: function(number): string, oneOffLabel: function(string): string}} labels
 *   How an amount is formatted, and how a formatted amount is marked as one-off ("{amount} one-off").
 * @return {string} The label.
 *
 * @spec openspec/specs/contract-administration/spec.md
 */
export function costLabel(contract, { format, oneOffLabel }) {
	const { annual, oneOff } = annualisedCost(contract)
	if (oneOff > 0) {
		return oneOffLabel(format(oneOff))
	}
	return annual > 0 ? format(annual) : ''
}

/**
 * What an application's running contracts cost per year together.
 *
 * @param {Array<object>} contracts The application's contracts.
 * @return {{annual: number, oneOff: number}} The summed split cost of the running ones.
 *
 * @spec openspec/specs/contract-administration/spec.md
 */
export function runningAnnualisedCost(contracts) {
	return totalAnnualisedCost((contracts || []).filter(isRunning))
}

/**
 * Cell formatter for a contract list's cost column: the contract's cost per
 * year, or its amount marked as one-off (`formatter: "annualisedCost"`).
 *
 * @param {*} _value The raw `cost` value (the row carries what is needed).
 * @param {object} row The contract.
 * @return {string} The label.
 *
 * @spec openspec/specs/contract-administration/spec.md
 */
export function annualisedCostCell(_value, row) {
	return costLabel(row, { format: formatEuro, oneOffLabel: (amount) => translate('stackiq', '{amount} one-off', { amount }) })
}

/**
 * An amount in euros without decimals, as the portfolio report shows it.
 *
 * @param {number} amount The amount.
 * @return {string} The label.
 */
function formatEuro(amount) {
	try {
		return new Intl.NumberFormat('nl-NL', { style: 'currency', currency: 'EUR', maximumFractionDigits: 0 }).format(amount)
	} catch {
		return `€ ${Math.round(amount)}`
	}
}
