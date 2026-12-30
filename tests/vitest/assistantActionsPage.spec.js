/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Assistant actions page is manifest config over the shared logs page:
 * it reads OpenRegister's audit list with the `mcp.` action prefix and the
 * `stackiq.` tool prefix, pages by cursor, and filters on tool, user and period.
 *
 * @spec openspec/changes/declarative-pages/specs/assistant-insight/spec.md
 */

import { describe, expect, it } from 'vitest'
import manifest from '../../src/manifest.json'

const page = manifest.pages.find((candidate) => candidate.id === 'AssistantActions')

describe('Assistant actions page', () => {
	it('is a logs page, not a custom component', () => {
		expect(page.type).toBe('logs')
		expect(page.component).toBeUndefined()
		expect(page.route).toBe('/assistant-actions')
	})

	it("reads the audit list in cursor mode, limited to the assistant's stackiq tool calls", () => {
		expect(page.config.source).toBe('/apps/openregister/api/audit-trails')
		expect(page.config.sourceFilters).toBe(true)
		expect(page.config.cursorPagination).toBe(true)
		expect(page.config.filter).toEqual({
			actionPrefix: 'mcp.',
			toolPrefix: 'stackiq.',
		})
	})

	it('filters on tool, user and period, sending the period as from and to', () => {
		const controls = Object.fromEntries(
			page.config.filterControls.map((control) => [control.key, control]),
		)
		expect(controls.tool.type).toBe('text')
		expect(controls.actor.type).toBe('text')
		expect(controls.period.type).toBe('dateRange')
		expect(controls.period.range).toEqual({ fromParam: 'from', toParam: 'to' })
	})

	it('shows when, user, tool, record and outcome, and opens a row for its detail', () => {
		expect(page.config.columns.map((column) => column.key)).toEqual([
			'created',
			'userName',
			'toolId',
			'objectUuid',
			'resultSummary.errorClass',
		])
		expect(page.config.rowDetail).toBe(true)
	})
})
