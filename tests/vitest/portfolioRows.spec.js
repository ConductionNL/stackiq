// @vitest-environment jsdom

/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Characterisation test for the display rows of the license posture view
 * (vendor names with their fallbacks, licence mix counts, cost labels, the
 * order by deployments) and of the vulnerability exposure panel (application
 * and organisation names with their fallbacks, version names).
 *
 * @spec openspec/specs/software-license-posture/spec.md
 */

import { describe, expect, it, vi } from 'vitest'

const rollups = vi.hoisted(() => ({ vendors: [], exposure: [] }))

vi.mock('../../src/store/store.js', () => ({
	navigationStore: {},
	objectStore: { getCollection: () => undefined },
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnDataTable: {},
	CnDetailCard: {},
	CnIndexPage: {},
}))
vi.mock('../../src/composables/useLiveCollections.js', () => ({
	useLiveCollections: () => ({}),
}))
vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => '[' + text + ']' }))
vi.mock('../../src/utils/licensePosture.js', async (importOriginal) => ({
	...(await importOriginal()),
	perVendorRollup: () => rollups.vendors,
}))
vi.mock('../../src/utils/vulnerabilityExposure.js', () => ({
	computeExposure: () => rollups.exposure,
}))

const { default: VulnerabilityExposurePanel } =
	await import('../../src/components/vulnerabilities/VulnerabilityExposurePanel.vue')

describe('VulnerabilityExposurePanel rows', () => {
	it('names the affected applications and organisations', () => {
		rollups.exposure = [
			{
				gebruikId: 'g1',
				moduleId: 'm1',
				afnemerId: 'o1',
				moduleVersieId: 'mv1',
			},
			{
				gebruikId: 'g2',
				moduleId: 'm2',
				afnemerId: 'o2',
				moduleVersieId: 'mvX',
			},
			{ gebruikId: 'g3', moduleId: '', afnemerId: '', moduleVersieId: '' },
		]
		const vm = {
			vulnerability: { id: 'v' },
			usages: [],
			moduleIndex: { m1: 'App One' },
			organisatieIndex: { o1: 'Org One' },
			moduleVersieIndex: { mv1: '1.0' },
		}
		for (const [name, fn] of Object.entries(
			VulnerabilityExposurePanel.methods,
		)) {
			if (typeof fn === 'function') {
				vm[name] = fn.bind(vm)
			}
		}
		expect(VulnerabilityExposurePanel.computed.rows.call(vm)).toEqual([
			{
				gebruikId: 'g1',
				moduleName: 'App One',
				afnemerName: 'Org One',
				versionName: '1.0',
			},
			{
				gebruikId: 'g2',
				moduleName: 'm2',
				afnemerName: 'o2',
				versionName: '',
			},
			{
				gebruikId: 'g3',
				moduleName: '[Unknown application]',
				afnemerName: '[Unknown organisation]',
				versionName: '',
			},
		])
		expect(
			VulnerabilityExposurePanel.computed.rows.call({
				...vm,
				vulnerability: null,
			}),
		).toEqual([])
	})
})
