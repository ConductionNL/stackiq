/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Unit tests for the annualised-cost contract utility.
 *
 * @spec openspec/changes/contract-administration/specs/contract-administration/spec.md
 */

import { describe, expect, it } from 'vitest'
import {
	annualisedCost,
	costLabel,
	isOneOff,
	isRunning,
	parseAmount,
	PERIOD,
	runningAnnualisedCost,
	totalAnnualisedCost,
} from '../../src/utils/contractCost.js'

describe('contractCost.parseAmount', () => {
	it('reads numbers and numeric strings', () => {
		expect(parseAmount(1000)).toBe(1000)
		expect(parseAmount('1000')).toBe(1000)
		expect(parseAmount('1000,50')).toBe(1000.5)
	})
	it('returns null for non-numeric', () => {
		expect(parseAmount('')).toBeNull()
		expect(parseAmount(null)).toBeNull()
		expect(parseAmount('abc')).toBeNull()
	})
})

describe('contractCost.annualisedCost', () => {
	it('annualises a monthly contract ×12', () => {
		expect(annualisedCost({ cost: 1000, costPeriod: PERIOD.MONTHLY })).toEqual({
			annual: 12000,
			oneOff: 0,
		})
	})
	it('passes a yearly contract through ×1', () => {
		expect(annualisedCost({ cost: 6000, costPeriod: PERIOD.YEARLY })).toEqual({
			annual: 6000,
			oneOff: 0,
		})
	})
	it('excludes a one-off from the annual figure', () => {
		expect(annualisedCost({ cost: 5000, costPeriod: PERIOD.ONEOFF })).toEqual({
			annual: 0,
			oneOff: 5000,
		})
	})
	it('yields zeros for unknown period or unparseable amount', () => {
		expect(annualisedCost({ cost: 100, costPeriod: 'Wekelijks' })).toEqual({
			annual: 0,
			oneOff: 0,
		})
		expect(annualisedCost({ cost: 'x', costPeriod: PERIOD.MONTHLY })).toEqual({
			annual: 0,
			oneOff: 0,
		})
		expect(annualisedCost({})).toEqual({ annual: 0, oneOff: 0 })
	})
	it('reads OR object envelopes', () => {
		expect(
			annualisedCost({
				object: { cost: 1000, costPeriod: PERIOD.MONTHLY },
			}),
		).toEqual({ annual: 12000, oneOff: 0 })
	})
})

describe('contractCost.totalAnnualisedCost', () => {
	it('sums annual and one-off separately across contracts', () => {
		const contracts = [
			{ cost: 1000, costPeriod: PERIOD.MONTHLY }, // 12000 annual
			{ cost: 6000, costPeriod: PERIOD.YEARLY }, // 6000 annual
			{ cost: 5000, costPeriod: PERIOD.ONEOFF }, // 5000 one-off
		]
		expect(totalAnnualisedCost(contracts)).toEqual({
			annual: 18000,
			oneOff: 5000,
		})
	})
	it('handles an empty list', () => {
		expect(totalAnnualisedCost([])).toEqual({ annual: 0, oneOff: 0 })
		expect(totalAnnualisedCost(undefined)).toEqual({ annual: 0, oneOff: 0 })
	})
})

describe('contractCost.isOneOff', () => {
	it('detects Eenmalig', () => {
		expect(isOneOff({ costPeriod: PERIOD.ONEOFF })).toBe(true)
		expect(isOneOff({ costPeriod: PERIOD.MONTHLY })).toBe(false)
	})
})

describe('contractCost.costLabel', () => {
	const format = (amount) => `EUR ${amount}`
	const oneOff = (amount) => `${amount} one-off`

	it('shows a monthly and a yearly contract per year, and marks a one-off', () => {
		expect(costLabel({ cost: 1000, costPeriod: PERIOD.MONTHLY }, { format, oneOffLabel: oneOff })).toBe('EUR 12000')
		expect(costLabel({ cost: 6000, costPeriod: PERIOD.YEARLY }, { format, oneOffLabel: oneOff })).toBe('EUR 6000')
		expect(costLabel({ cost: 500, costPeriod: PERIOD.ONEOFF }, { format, oneOffLabel: oneOff })).toBe('EUR 500 one-off')
	})

	it('shows nothing without an amount or a period', () => {
		expect(costLabel({ costPeriod: PERIOD.MONTHLY }, { format, oneOffLabel: oneOff })).toBe('')
		expect(costLabel({ cost: 10 }, { format, oneOffLabel: oneOff })).toBe('')
	})
})

describe('contractCost.runningAnnualisedCost', () => {
	it('totals only the active and expiring contracts', () => {
		const contracts = [
			{ status: 'Active', cost: 1000, costPeriod: PERIOD.MONTHLY },
			{ status: 'Expiring', cost: 6000, costPeriod: PERIOD.YEARLY },
			{ status: 'Expired', cost: 100, costPeriod: PERIOD.MONTHLY },
			{ status: 'In negotiation', cost: 50, costPeriod: PERIOD.YEARLY },
			{ status: 'Active', cost: 500, costPeriod: PERIOD.ONEOFF },
		]

		expect(runningAnnualisedCost(contracts)).toEqual({ annual: 18000, oneOff: 500 })
		expect(isRunning(contracts[2])).toBe(false)
		expect(runningAnnualisedCost(null)).toEqual({ annual: 0, oneOff: 0 })
	})
})

describe('contractCost.annualisedCostCell', () => {
	it('shows the Contracten index cost column per year, and marks a one-off', async () => {
		const { annualisedCostCell } = await import('../../src/utils/contractCost.js')
		const { default: formatters } = await import('../../src/formatters.js')

		expect(formatters.annualisedCost).toBe(annualisedCostCell)
		expect(annualisedCostCell(1000, { cost: 1000, costPeriod: PERIOD.MONTHLY }).replace(/\s/g, ' ')).toBe('€ 12.000')
		expect(annualisedCostCell(6000, { cost: 6000, costPeriod: PERIOD.YEARLY }).replace(/\s/g, ' ')).toBe('€ 6.000')
		expect(annualisedCostCell(500, { cost: 500, costPeriod: PERIOD.ONEOFF }).replace(/\s/g, ' ')).toBe('€ 500 one-off')
		expect(annualisedCostCell(null, {})).toBe('')
	})
})
