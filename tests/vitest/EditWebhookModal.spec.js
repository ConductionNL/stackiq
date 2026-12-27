// @vitest-environment jsdom
/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The webhook dialog's rules: it starts from the webhook being edited (or
 * empty), counts as valid only with an http(s) address and at least one chosen
 * event, toggles events without duplicates, and emits the trimmed address and a
 * copy of the chosen events only when valid.
 *
 * @spec openspec/specs/platform-properties/spec.md#requirement-another-system-is-notified-when-a-catalogue-entry-changes-req-plat-005
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@conduction/nextcloud-vue', () => ({ CnDialog: {} }))
vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
vi.mock('@nextcloud/vue', () => ({ NcButton: {}, NcCheckboxRadioSwitch: {}, NcTextField: {} }))

const { default: modal } = await import('../../src/modals/webhook/EditWebhookModal.vue')

/**
 * A stand-in instance holding the dialog's state and recording its emits.
 *
 * @param {object} state Fields laid over the empty state.
 * @return {object} The instance.
 */
function instance(state = {}) {
	const vm = { url: '', name: '', chosen: [], $emit: vi.fn(), ...state }
	Object.defineProperty(vm, 'valid', { get: () => modal.computed.valid.call(vm) })
	return vm
}

describe('EditWebhookModal', () => {
	it('starts empty when adding a webhook', () => {
		expect(modal.data.call({ webhook: null })).toEqual({ url: '', name: '', chosen: [] })
	})

	it('starts from the webhook being edited, with its own copy of the events', () => {
		const webhook = { url: 'https://hook.example/in', name: 'Wiki', eventIds: ['created', 'deleted'] }

		const state = modal.data.call({ webhook })

		expect(state).toEqual({ url: 'https://hook.example/in', name: 'Wiki', chosen: ['created', 'deleted'] })
		state.chosen.push('updated')
		expect(webhook.eventIds).toEqual(['created', 'deleted'])
	})

	it('is valid with an http or https address and at least one event', () => {
		expect(instance({ url: 'https://hook.example/in', chosen: ['created'] }).valid).toBe(true)
		expect(instance({ url: ' HTTP://hook.example ', chosen: ['created'] }).valid).toBe(true)
	})

	it('is not valid without an event, without an address, or with another scheme', () => {
		expect(instance({ url: 'https://hook.example', chosen: [] }).valid).toBe(false)
		expect(instance({ url: '', chosen: ['created'] }).valid).toBe(false)
		expect(instance({ url: 'ftp://hook.example', chosen: ['created'] }).valid).toBe(false)
		expect(instance({ url: 'https://hook example', chosen: ['created'] }).valid).toBe(false)
	})

	it('chooses an event once and drops it again', () => {
		const vm = instance({ chosen: ['created'] })

		modal.methods.toggle.call(vm, 'deleted', true)
		modal.methods.toggle.call(vm, 'deleted', true)
		expect(vm.chosen).toEqual(['created', 'deleted'])

		modal.methods.toggle.call(vm, 'created', false)
		expect(vm.chosen).toEqual(['deleted'])
	})

	it('emits the trimmed address, the name and a copy of the events when valid', () => {
		const vm = instance({ url: '  https://hook.example/in  ', name: 'Wiki', chosen: ['created'] })

		modal.methods.save.call(vm)

		expect(vm.$emit).toHaveBeenCalledOnce()
		const [event, payload] = vm.$emit.mock.calls[0]
		expect(event).toBe('save')
		expect(payload).toEqual({ name: 'Wiki', url: 'https://hook.example/in', events: ['created'] })
		expect(payload.events).not.toBe(vm.chosen)
	})

	it('emits nothing while incomplete', () => {
		const vm = instance({ url: 'https://hook.example/in', chosen: [] })

		modal.methods.save.call(vm)

		expect(vm.$emit).not.toHaveBeenCalled()
	})
})
