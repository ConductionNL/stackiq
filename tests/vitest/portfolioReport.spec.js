/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Unit tests for the portfolio-rationalization-time report's pure
 * display-formatting utilities.
 *
 * Covers the quadrant colour map (NL Design System tokens, never a hardcoded
 * hex for an unknown key) and the currency formatter's zero/falsy degrade.
 * Grouping, the overlap list and the CSV link moved to the report endpoint
 * and the manifest page (declarative-pages-g3-1-portfolio-report).
 *
 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md
 */

import { describe, expect, it } from 'vitest'
import {
	formatCurrency,
	quadrantColor,
} from '../../src/utils/portfolioReport.js'

const QUADRANTS = ['Tolerate', 'Invest', 'Migrate', 'Eliminate', 'Unclassified']

describe('quadrantColor', () => {
	it('returns a distinct NL Design System token per quadrant', () => {
		const colors = QUADRANTS.map((key) => quadrantColor(key))
		expect(new Set(colors).size).toBe(5)
		colors.forEach((c) => expect(c).toMatch(/^var\(--color-/))
	})

	it('falls back to the primary element colour for an unknown key', () => {
		expect(quadrantColor('NotARealQuadrant')).toBe(
			'var(--color-primary-element)',
		)
	})
})

describe('formatCurrency', () => {
	it('renders an em dash for zero/falsy amounts', () => {
		expect(formatCurrency(0)).toBe('—')
		expect(formatCurrency(null)).toBe('—')
		expect(formatCurrency(undefined)).toBe('—')
	})

	it('formats a positive amount as a euro figure', () => {
		const result = formatCurrency(12000)
		expect(result).toContain('12')
		expect(result).not.toBe('—')
	})
})
