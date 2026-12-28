// @vitest-environment jsdom

/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Editing only the TIME fields of a usage keeps every other field: the edit
 * form starts from the whole current object and the PUT sends it back whole,
 * because OpenRegister's save replaces the object (portfolio-rationalization-time,
 * "A TIME-only edit leaves unrelated fields intact").
 *
 * @spec openspec/specs/portfolio-rationalization-time/spec.md
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const stores = vi.hoisted(() => ({
	catalogStore: {},
	navigationStore: {},
	objectStore: {},
}))

vi.mock('../../src/store/store.js', () => stores)

const { default: ObjectModal } =
	await import('../../src/modals/object/ObjectModal.vue')

/**
 * A modal instance: its data, props, bound methods and computed getters.
 *
 * @param {object} [state] Data and props to override.
 * @return {object} The instance.
 */
function modal(state = {}) {
	const vm = { objectTypeKey: 'gebruik', ...ObjectModal.data(), ...state }
	for (const [name, fn] of Object.entries(ObjectModal.methods)) {
		vm[name] = fn.bind(vm)
	}
	for (const [name, getter] of Object.entries(ObjectModal.computed)) {
		Object.defineProperty(vm, name, {
			get: () => getter.call(vm),
			configurable: true,
		})
	}
	return vm
}

const usage = {
	'@self': { id: 'use-1', register: 5, schema: 50 },
	id: 'use-1',
	status: 'In productie',
	startDateInProduction: '2024-03-01',
	cloudDienstverleningsmodel: ['SaaS'],
	module: 'module-1',
	participants: ['org-2'],
	koppelingen: ['conn-1'],
	timeClassification: 'tolerate',
	timeRationale: '',
}

let fetchMock

beforeEach(() => {
	globalThis.OC = { requestToken: 'tok' }
	fetchMock = vi.fn(async () => ({ ok: true, json: async () => ({ id: 'use-1' }) }))
	vi.stubGlobal('fetch', fetchMock)
	Object.assign(stores.objectStore, {
		availableRegisters: [{ id: 5, title: 'Voorzieningen', schemas: [{ id: 50 }] }],
		availableSchemas: [{ id: 50, title: 'Gebruik' }],
		getActiveObject: vi.fn(() => usage),
		activeObjects: {},
		relatedData: {},
		fetchCollection: vi.fn(),
	})
	stores.catalogStore.refreshPublications = vi.fn()
	stores.navigationStore.setModal = vi.fn()
})

afterEach(() => {
	vi.unstubAllGlobals()
	delete globalThis.OC
})

describe('a TIME-only edit of a usage', () => {
	// @spec openspec/specs/portfolio-rationalization-time/spec.md#scenario-a-time-only-edit-leaves-unrelated-fields-intact
	it('saves the TIME fields and sends every other field back unchanged', async () => {
		const vm = modal({ isNewObject: false, activeTab: 'form' })
		vm.loadExistingObject(usage)

		vm.formData.timeClassification = 'migrate'
		vm.formData.timeRationale = 'Vervangen door de regionale zaakvoorziening'
		vm.formData.timeReviewDate = '2027-06-01'
		await vm.saveObject()

		expect(fetchMock.mock.calls[0][0]).toBe(
			'/index.php/apps/openregister/api/objects/5/50/use-1',
		)
		expect(fetchMock.mock.calls[0][1].method).toBe('PUT')
		const sent = JSON.parse(fetchMock.mock.calls[0][1].body)
		expect(sent).toMatchObject({
			status: 'In productie',
			startDateInProduction: '2024-03-01',
			cloudDienstverleningsmodel: ['SaaS'],
			module: 'module-1',
			participants: ['org-2'],
			koppelingen: ['conn-1'],
			timeClassification: 'migrate',
			timeRationale: 'Vervangen door de regionale zaakvoorziening',
			timeReviewDate: '2027-06-01',
		})
		// The edit worked on a copy: the stored object is untouched until the save answers.
		expect(usage.timeClassification).toBe('tolerate')
	})
})
