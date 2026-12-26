// @vitest-environment jsdom
/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The Contracten list's annualised cost cell: monthly x12, yearly x1, a
 * one-off amount marked as one-off, and empty without a cost.
 *
 * @spec openspec/specs/contract-administration/spec.md
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', () => ({
	getCanonicalLocale: () => 'nl-NL',
	translatePlural: (app, one, many, count) => (count === 1 ? one : many),
	translate: (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (m, key) => vars[key] ?? m),
}))

const { default: ContractCostCell } =
	await import('../../src/components/cells/ContractCostCell.vue')
const { default: cellWidgets } = await import('../../src/cellWidgets.js')

/**
 * The cell's text for one contract row.
 *
 * @param {object} row The contract row.
 * @return {string} The text.
 */
function cellText(row) {
	return mount(ContractCostCell, { props: { value: row.cost, row } }).text()
}

describe('ContractCostCell', () => {
	it('shows a monthly contract of 1000 as 12000 and a yearly one of 6000 as 6000', () => {
		expect(cellText({ cost: 1000, costPeriod: 'Monthly' })).toBe('12.000')
		expect(cellText({ cost: '6000', costPeriod: 'Annually' })).toBe('6.000')
	})

	it('marks a one-off amount as one-off instead of annualising it', () => {
		expect(cellText({ cost: 5000, costPeriod: 'One-off' })).toBe(
			'5.000 (one-off)',
		)
	})

	it('stays empty for a contract without a cost', () => {
		expect(cellText({ costPeriod: 'Monthly' })).toBe('')
	})

	it('is registered as the contractCost cell widget', () => {
		expect(cellWidgets.contractCost).toBe(ContractCostCell)
	})
})
