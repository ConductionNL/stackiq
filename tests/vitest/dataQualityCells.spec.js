/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The cells of the Data quality table: rounded completeness, missing fields
 * or "Nothing", the confirmation date or "Never".
 *
 * @spec openspec/changes/declarative-pages-report-data-quality/specs/catalogue-data-quality/spec.md
 */

import { describe, expect, it, vi } from 'vitest'
import {
	completenessPercent,
	confirmedDate,
	missingFieldList,
} from '../../src/utils/dataQualityCells.js'

vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

describe('Data quality cells', () => {
	it('rounds a completeness fraction to a whole percentage', () => {
		expect(completenessPercent(0.666)).toBe('67%')
		expect(completenessPercent(1)).toBe('100%')
		expect(completenessPercent(null)).toBe('0%')
	})

	it('lists the missing fields, or says nothing is missing', () => {
		expect(missingFieldList(['Owner', 'Version'])).toBe('Owner, Version')
		expect(missingFieldList([])).toBe('Nothing')
		expect(missingFieldList(undefined)).toBe('Nothing')
	})

	it('shows the confirmation date, "Never" without one, and an unreadable value as given', () => {
		expect(confirmedDate(null)).toBe('Never')
		expect(confirmedDate('2026-11-25T10:00:00Z')).toBe(
			new Date('2026-11-25T10:00:00Z').toLocaleDateString(),
		)
		expect(confirmedDate('not a date')).toBe('not a date')
	})
})
