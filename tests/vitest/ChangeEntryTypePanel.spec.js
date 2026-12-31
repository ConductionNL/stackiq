// @vitest-environment jsdom
/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The change-type panel: it reads the module to learn the entry's type
 * (falling back to application when the read fails), says what the entry is,
 * and after a change follows the entry to where it lives now. The component's
 * own methods run with its collaborators stood in for.
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-change-entry-type/specs/entry-type-change/spec.md#requirement-req-etc-002-the-user-sees-what-carries-over-before-confirming
 * @spec openspec/changes/archive/2026-11-25-landscape-change-entry-type/specs/entry-type-change/spec.md#requirement-req-etc-001-an-entry-changes-type-and-keeps-its-identity
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const mocks = vi.hoisted(() => ({
	ensureObjectType: vi.fn(),
	fetchObject: vi.fn(),
	showSuccess: vi.fn(),
}))

vi.mock('@conduction/nextcloud-vue', () => ({ CnIcon: {}, CnWidgetWrapper: {} }))
vi.mock('@nextcloud/dialogs', () => ({ showSuccess: mocks.showSuccess }))
vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
vi.mock('@nextcloud/vue', () => ({ NcButton: {} }))
vi.mock('../../src/dialogs/ChangeEntryTypeDialog.vue', () => ({ default: {} }))
vi.mock('../../src/store/store.js', () => ({ objectStore: { fetchObject: mocks.fetchObject } }))
vi.mock('../../src/utils/objectTypes.js', () => ({ ensureObjectType: mocks.ensureObjectType }))

const { default: panel } = await import('../../src/components/entries/ChangeEntryTypePanel.vue')

/**
 * A stand-in instance holding the panel's state.
 *
 * @param {object} state Fields laid over the defaults.
 * @return {object} The instance.
 */
function instance(state = {}) {
	return { objectId: 'm1', currentType: 'application', loaded: false, open: true, $router: { push: vi.fn() }, ...state }
}

beforeEach(() => {
	vi.clearAllMocks()
})

describe('ChangeEntryTypePanel', () => {
	it('names the current type in a sentence', () => {
		expect(panel.computed.currentLabel.call({ currentType: 'application' })).toBe('This entry is an application.')
		expect(panel.computed.currentLabel.call({ currentType: 'systemSoftware' })).toBe('This entry is system software.')
	})

	it('reads the module and takes system software from its type', async () => {
		mocks.fetchObject.mockResolvedValue({ type: 'System software' })
		const vm = instance()

		await panel.methods.load.call(vm)

		expect(mocks.ensureObjectType).toHaveBeenCalledWith('module')
		expect(mocks.fetchObject).toHaveBeenCalledWith('module', 'm1')
		expect(vm.currentType).toBe('systemSoftware')
		expect(vm.loaded).toBe(true)
	})

	it('treats any other module type as an application', async () => {
		mocks.fetchObject.mockResolvedValue({ type: 'Application' })
		const vm = instance({ currentType: 'systemSoftware' })

		await panel.methods.load.call(vm)

		expect(vm.currentType).toBe('application')
	})

	it('falls back to application, and is loaded, when the read fails', async () => {
		mocks.fetchObject.mockRejectedValue(new Error('offline'))
		const vm = instance({ currentType: 'systemSoftware' })

		await panel.methods.load.call(vm)

		expect(vm.currentType).toBe('application')
		expect(vm.loaded).toBe(true)
	})

	it('goes to the services list when the entry became a service', () => {
		const vm = instance()

		panel.methods.onChanged.call(vm, { uuid: 'u1', targetType: 'service', moved: true })

		expect(vm.open).toBe(false)
		expect(mocks.showSuccess).toHaveBeenCalledWith('The type was changed.')
		expect(vm.$router.push).toHaveBeenCalledWith({ name: 'Diensten' })
	})

	it('reloads the page when the entry stays a module', () => {
		const reload = vi.fn()
		vi.stubGlobal('location', { ...window.location, reload })
		const vm = instance()

		panel.methods.onChanged.call(vm, { uuid: 'u1', targetType: 'systemSoftware', moved: false })

		expect(vm.open).toBe(false)
		expect(vm.$router.push).not.toHaveBeenCalled()
		expect(reload).toHaveBeenCalledOnce()
		vi.unstubAllGlobals()
	})
})
