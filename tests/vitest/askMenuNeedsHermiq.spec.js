/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Ask entry is shown only where hermiq is installed.
 *
 * @spec openspec/specs/assistant-insight/spec.md#scenario-hermiq-is-missing
 */

import { describe, expect, it } from 'vitest'
import manifest from '../../src/manifest.json'

describe('the Ask menu entry', () => {
	it('is shown only when hermiq is installed', () => {
		const entries = manifest.menu.filter((entry) => entry.route === 'Ask')
		expect(entries).toHaveLength(1)
		expect(entries[0].visibleIf).toEqual({ appInstalled: 'hermiq' })
	})

	it('has no second way in from the menu', () => {
		const labelled = manifest.menu.filter((entry) =>
			/^Ask\b/.test(entry.label ?? ''),
		)
		expect(labelled.map((entry) => entry.id)).toEqual(['Ask'])
	})
})
