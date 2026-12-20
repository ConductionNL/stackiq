// @vitest-environment jsdom

/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Suite wizard: a failed save keeps the wizard open with the error and the
 * entered data, and the applications picker loads modules by registering
 * `module` against the voorzieningen register id, with no `module_schema`
 * config key.
 *
 * @spec openspec/specs/suite-wizard/spec.md#requirement-submitting-the-wizard-shall-create-a-suite-object-with-the-attached-applications
 * @spec openspec/specs/suite-wizard/spec.md#requirement-the-system-shall-register-the-suite-and-module-object-types-by-schema-slug
 */

import { describe, expect, it, vi } from 'vitest'

const store = vi.hoisted(() => {
	globalThis.t = (app, text) => text
	globalThis.n = (app, one, many, count) => (count === 1 ? one : many)
	return { objectStore: {} }
})

vi.mock('../../src/store/store.js', () => store)
vi.mock('@conduction/nextcloud-vue', () => ({ CnWizardDialog: {} }))
vi.mock('@nextcloud/vue', () => ({ NcNoteCard: {}, NcSelect: {} }))
vi.mock('../../src/dialogs/SuiteWizard/Step1Details.vue', () => ({ default: {} }))
vi.mock('../../src/dialogs/SuiteWizard/Step3Confirm.vue', () => ({ default: {} }))

const { default: SuiteWizardDialog } =
	await import('../../src/dialogs/SuiteWizardDialog.vue')
const { default: Step2Applications } =
	await import('../../src/dialogs/SuiteWizard/Step2Applications.vue')

describe('suite wizard: a failed save', () => {
	const stepData = {
		naam: 'Centric Leefomgeving',
		beschrijvingKort: 'Bundled leefomgeving product',
		applications: [{ id: 'm1', name: 'A' }],
	}

	it('shows the error on the wizard, keeps it open and keeps the entered data', async () => {
		const wizard = { setError: vi.fn(), setResult: vi.fn() }
		const emitted = []
		store.objectStore = {
			settings: { voorzieningen: { register: 7 } },
			objectTypeRegistry: { suite: true },
			saveObject: vi.fn().mockRejectedValue(new Error('Save failed (500)')),
		}
		const before = JSON.stringify(stepData)
		const vm = {
			$refs: { wizard },
			$emit: (...args) => emitted.push(args),
			ensureSuiteTypeRegistered:
				SuiteWizardDialog.methods.ensureSuiteTypeRegistered,
		}
		const spy = vi.spyOn(console, 'error').mockImplementation(() => {})

		await SuiteWizardDialog.methods.onSubmit.call(vm, stepData)

		spy.mockRestore()
		expect(wizard.setError).toHaveBeenCalledWith('Save failed (500)')
		expect(wizard.setResult).not.toHaveBeenCalled()
		expect(emitted).toEqual([])
		expect(JSON.stringify(stepData)).toBe(before)
	})

	it('falls back to a generic message when the error carries none', async () => {
		const wizard = { setError: vi.fn(), setResult: vi.fn() }
		store.objectStore = {
			settings: { voorzieningen: { register: 7 } },
			objectTypeRegistry: { suite: true },
			saveObject: vi.fn().mockRejectedValue(undefined),
		}
		const vm = {
			$refs: { wizard },
			$emit: () => {},
			ensureSuiteTypeRegistered:
				SuiteWizardDialog.methods.ensureSuiteTypeRegistered,
		}
		const spy = vi.spyOn(console, 'error').mockImplementation(() => {})

		await SuiteWizardDialog.methods.onSubmit.call(vm, stepData)

		spy.mockRestore()
		expect(wizard.setError).toHaveBeenCalledWith('Failed to create the suite.')
	})
})

describe('suite wizard: the applications picker', () => {
	it('registers module against the voorzieningen register id and fetches it without a module_schema key', async () => {
		const calls = []
		store.objectStore = {
			settings: { voorzieningen: { register: 7 } },
			objectTypeRegistry: {},
			registerObjectType: (...args) => calls.push(['register', ...args]),
			fetchCollection: async (...args) => calls.push(['fetch', ...args]),
		}
		const vm = {
			loading: false,
			loadError: '',
			registerModuleType: Step2Applications.methods.registerModuleType,
			moduleRegisterId: Step2Applications.methods.moduleRegisterId,
		}

		await Step2Applications.methods.loadApplications.call(vm)

		expect(calls[0]).toEqual([
			'register',
			'module',
			'module',
			7,
			{ registerSlug: 'stackiq', schemaSlug: 'module' },
		])
		expect(calls[1][0]).toBe('fetch')
		expect(calls[1][1]).toBe('module')
		expect(vm.loadError).toBe('')
		expect(vm.loading).toBe(false)
	})
})
