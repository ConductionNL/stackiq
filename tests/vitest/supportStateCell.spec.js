// @vitest-environment jsdom

/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A list of compliance claims says per row whether the support is verified
 * (a reviewer outside the supplier checked the evidence), claimed or does not
 * meet, with the label the compliance matrix uses (module-compliance-assessment,
 * "Buyer shortlists modules by standard").
 *
 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-catalog-can-be-filtered-by-supported-standard
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
	translatePlural: (app, one, many, count) => (count === 1 ? one : many),
}))

const { default: SupportStateCell } =
	await import('../../src/components/cells/SupportStateCell.vue')
const { recordSupportState } = await import('../../src/utils/complianceMatrix.js')
const { default: cellWidgets } = await import('../../src/cellWidgets.js')

const verified = {
	module: 'module-openzaak',
	evidence: 'Testrapport ZGW 1.5',
	verifiedBy: 'L. de Koning',
}
const claimed = { module: 'module-suite', evidence: 'Opgave leverancier' }
const notMet = { ...verified, result: 'does-not-meet' }

describe('recordSupportState', () => {
	it('reads verified only with evidence and a reviewer', () => {
		expect(recordSupportState(verified)).toBe('verified')
		expect(recordSupportState({ object: verified })).toBe('verified')
	})

	it('reads claimed with evidence but no reviewer, or a reviewer but no evidence', () => {
		expect(recordSupportState(claimed)).toBe('claimed')
		expect(recordSupportState({ module: 'm', verifiedBy: 'L. de Koning' })).toBe(
			'claimed',
		)
	})

	it('reads does not meet when the record says so', () => {
		expect(recordSupportState(notMet)).toBe('not-met')
	})

	it('reads none without a record', () => {
		expect(recordSupportState(null)).toBe('none')
	})
})

describe('SupportStateCell', () => {
	const cell = (row) => mount(SupportStateCell, { props: { value: row?.verifiedBy ?? null, row } })

	it('labels a verified row Verified', () => {
		const wrapper = cell(verified)
		expect(wrapper.attributes('data-state')).toBe('verified')
		expect(wrapper.text()).toBe('Verified')
	})

	it('labels a row with only the supplier\'s word Claimed', () => {
		const wrapper = cell(claimed)
		expect(wrapper.attributes('data-state')).toBe('claimed')
		expect(wrapper.text()).toBe('Claimed')
	})

	it('labels a row that does not meet the standard so', () => {
		expect(cell(notMet).text()).toBe('Does not meet')
	})

	it('renders nothing without a row', () => {
		expect(cell(null).find('[data-testid="support-state-cell"]').exists()).toBe(
			false,
		)
	})

	it('is the supportState cell widget the standard page names', async () => {
		expect(cellWidgets.supportState).toBe(SupportStateCell)
		const manifest = (await import('../../src/manifest.json')).default
		const page = manifest.pages.find((p) => p.id === 'StandaardDetail')
		const claims = page.config.widgets.find((w) => w.id === 'st-compliance')
		expect(
			claims.content.columns.find((c) => c.widget === 'supportState'),
		).toMatchObject({ key: 'result', label: 'Support' })
	})

	it('lists the reviewer and the review date of each claim beside its support', async () => {
		const manifest = (await import('../../src/manifest.json')).default
		const page = manifest.pages.find((p) => p.id === 'StandaardDetail')
		const claims = page.config.widgets.find((w) => w.id === 'st-compliance')
		const keys = claims.content.columns.map((c) => c.key)
		expect(keys).toEqual(expect.arrayContaining(['result', 'verifiedBy', 'verifiedAt']))
		expect(new Set(keys).size).toBe(keys.length)
		expect(claims.content.columns.find((c) => c.key === 'verifiedBy').label).toBe('Reviewed by')
		expect(claims.content.columns.find((c) => c.key === 'verifiedAt').label).toBe('Reviewed on')
	})
})
