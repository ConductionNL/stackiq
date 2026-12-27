// @vitest-environment jsdom
/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The decline-claim dialog (who claims which product, Cancel and Decline, both
 * held while the decline is sent) and the start-confirmation-round dialog
 * (the form, Start round only when the form is complete, the request it sends,
 * the refusal it shows, and the entries left without an owner).
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-001-an-information-manager-starts-a-confirmation-round-for-a-scope
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

const axios = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }))
const bus = vi.hoisted(() => ({ emit: vi.fn() }))
const store = vi.hoisted(() => ({ navigationStore: { setDialog: vi.fn() } }))

vi.mock('@nextcloud/axios', () => ({ default: axios }))
vi.mock('@nextcloud/event-bus', () => bus)
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => '/index.php' + path }))
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars) =>
		vars ? text.replace(/\{(\w+)\}/g, (_, key) => String(vars[key])) : text,
}))
vi.mock('../../src/store/store.js', () => store)
vi.mock('../../src/composables/orClient.js', () => ({
	getActiveOrganisationUuid: () => 'org-1',
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnDialog: {
		name: 'CnDialog',
		props: ['name', 'size'],
		emits: ['closing'],
		render() {
			return h('section', { 'data-name': this.name }, [
				h('button', { class: 'x', onClick: () => this.$emit('closing') }),
				this.$slots.default?.(),
				this.$slots.actions?.(),
			])
		},
	},
}))
vi.mock('@nextcloud/vue', () => ({
	NcButton: {
		name: 'NcButton',
		props: ['variant', 'disabled'],
		emits: ['click'],
		render() {
			return h(
				'button',
				{
					class: this.variant,
					disabled: this.disabled,
					onClick: () => this.$emit('click'),
				},
				[this.$slots.icon?.(), this.$slots.default?.()],
			)
		},
	},
	NcLoadingIcon: {
		name: 'NcLoadingIcon',
		render: () => h('i', { class: 'spinner' }),
	},
	NcNoteCard: {
		name: 'NcNoteCard',
		props: ['type'],
		render() {
			return h('div', { class: 'note ' + this.type }, this.$slots.default?.())
		},
	},
	NcSelect: {
		name: 'NcSelect',
		props: ['modelValue', 'options', 'inputLabel'],
		emits: ['update:modelValue'],
		render: () => h('div', { class: 'select' }),
	},
	NcTextField: {
		name: 'NcTextField',
		props: ['modelValue', 'label'],
		emits: ['update:modelValue'],
		render() {
			return h('input', { 'aria-label': this.label, value: this.modelValue })
		},
	},
}))

const { default: DeclineClaimDialog } =
	await import('../../src/dialogs/DeclineClaimDialog.vue')
const { default: StartAttestationRoundDialog } =
	await import('../../src/dialogs/StartAttestationRoundDialog.vue')

describe('DeclineClaimDialog', () => {
	const claim = { organisation: 'Gemeente Zuid', module: 'Zaaksysteem' }

	it('says who claims which product', () => {
		const wrapper = mount(DeclineClaimDialog, { props: { claim } })

		expect(wrapper.find('section').attributes('data-name')).toBe(
			'Decline claimed usage',
		)
		expect(wrapper.find('p').text()).toBe(
			'Gemeente Zuid says it uses Zaaksysteem. Decline this claim? The usage stays theirs, and they see that you do not recognise it.',
		)
	})

	it('emits confirm from Decline and close from Cancel and from the dialog', async () => {
		const wrapper = mount(DeclineClaimDialog, { props: { claim } })
		const buttons = wrapper.findAll('button:not(.x)')

		await buttons.find((b) => b.text() === 'Decline').trigger('click')
		expect(wrapper.emitted('confirm')).toHaveLength(1)

		await buttons.find((b) => b.text() === 'Cancel').trigger('click')
		await wrapper.find('button.x').trigger('click')
		expect(wrapper.emitted('close')).toHaveLength(2)
	})

	it('disables both buttons while the decline is being sent', () => {
		const wrapper = mount(DeclineClaimDialog, { props: { claim, busy: true } })

		for (const button of wrapper.findAll('button:not(.x)')) {
			expect(button.attributes('disabled')).toBeDefined()
		}
	})
})

describe('StartAttestationRoundDialog', () => {
	beforeEach(() => {
		axios.get.mockReset()
		axios.post.mockReset()
		bus.emit.mockReset()
		store.navigationStore.setDialog.mockReset()
		axios.get.mockResolvedValue({
			data: {
				results: [
					{ uuid: 'org-2', name: 'Zuid' },
					{ uuid: 'org-1', name: 'Noord' },
					{ name: 'No uuid' },
				],
			},
		})
	})

	const start = (wrapper) =>
		wrapper.findAll('button:not(.x)').find((b) => b.text() === 'Start round')
	const fillDeadline = async (wrapper, value) => {
		wrapper.vm.form.deadline = value
		await wrapper.vm.$nextTick()
	}

	it('loads the organisations sorted by name and defaults the scope to applications in use', async () => {
		const wrapper = mount(StartAttestationRoundDialog)
		await flushPromises()

		expect(axios.get).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/organisations',
		)
		expect(wrapper.vm.organisationChoices).toEqual([
			{ value: 'org-1', label: 'Noord' },
			{ value: 'org-2', label: 'Zuid' },
		])
		expect(wrapper.vm.form.scopeSchema).toBe('usage')
		expect(wrapper.vm.form.organisation).toBe('org-1')
		expect(wrapper.vm.scopeChoices.map((c) => c.value)).toEqual([
			'usage',
			'module',
		])
	})

	it('keeps Start round disabled until the deadline is a date, then sends the round', async () => {
		axios.post.mockResolvedValue({ data: { requestCount: 3, unassigned: [] } })
		const wrapper = mount(StartAttestationRoundDialog)
		await flushPromises()
		expect(start(wrapper).attributes('disabled')).toBeDefined()

		await fillDeadline(wrapper, '2027-03-31')
		wrapper.vm.form.name = '  Q1  '
		await wrapper.vm.$nextTick()
		expect(start(wrapper).attributes('disabled')).toBeUndefined()

		await start(wrapper).trigger('click')
		await flushPromises()

		expect(axios.post).toHaveBeenCalledWith(
			'/index.php/apps/stackiq/api/attestation-rounds',
			{
				organisation: 'org-1',
				scopeSchema: 'usage',
				deadline: '2027-03-31',
				name: 'Q1',
			},
		)
		expect(bus.emit).toHaveBeenCalledWith('cn:page:refresh', {})
		expect(wrapper.find('.note.success').text()).toBe('Requests sent: 3')
		expect(wrapper.text()).toContain('Close')
		expect(start(wrapper)).toBeUndefined()
	})

	it('lists the entries no request could be sent for, by name or else by id', async () => {
		axios.post.mockResolvedValue({
			data: {
				requestCount: 1,
				unassigned: [
					{ entryId: 'e1', entryName: 'Zaaksysteem' },
					{ entryId: 'e2' },
				],
			},
		})
		const wrapper = mount(StartAttestationRoundDialog)
		await flushPromises()
		await fillDeadline(wrapper, '2027-03-31')
		await wrapper.vm.start()
		await flushPromises()

		expect(wrapper.find('h3').text()).toBe('Entries without an owner')
		expect(wrapper.findAll('li').map((li) => li.text())).toEqual([
			'Zaaksysteem',
			'e2',
		])
	})

	it("shows the server's refusal and keeps the form open for another try", async () => {
		axios.post.mockRejectedValue({
			response: { data: { message: 'Not allowed' } },
		})
		const wrapper = mount(StartAttestationRoundDialog)
		await flushPromises()
		await fillDeadline(wrapper, '2027-03-31')
		await wrapper.vm.start()
		await flushPromises()

		expect(wrapper.find('.note.error').text()).toBe('Not allowed')
		expect(wrapper.vm.result).toBeNull()
		expect(wrapper.vm.busy).toBe(false)
		expect(bus.emit).not.toHaveBeenCalled()
		expect(start(wrapper)).toBeDefined()
	})

	it('says so when the organisations cannot be loaded or the refusal has no message', async () => {
		axios.get.mockRejectedValue(new Error('down'))
		axios.post.mockRejectedValue(new Error('down'))
		const wrapper = mount(StartAttestationRoundDialog)
		await flushPromises()
		expect(wrapper.find('.note.error').text()).toBe(
			'The organisations could not be loaded',
		)

		await fillDeadline(wrapper, '2027-03-31')
		await wrapper.vm.start()
		await flushPromises()
		expect(wrapper.find('.note.error').text()).toBe(
			'The round could not be started',
		)
	})

	it('sends nothing while the form is incomplete', async () => {
		const wrapper = mount(StartAttestationRoundDialog)
		await flushPromises()

		await wrapper.vm.start()

		expect(axios.post).not.toHaveBeenCalled()
	})

	it('closes the dialog from Cancel and from the dialog itself', async () => {
		const wrapper = mount(StartAttestationRoundDialog)
		await flushPromises()

		await wrapper
			.findAll('button:not(.x)')
			.find((b) => b.text() === 'Cancel')
			.trigger('click')
		await wrapper.find('button.x').trigger('click')

		expect(store.navigationStore.setDialog).toHaveBeenCalledTimes(2)
		expect(store.navigationStore.setDialog).toHaveBeenCalledWith(null)
		expect(wrapper.emitted('close')).toHaveLength(2)
	})
})
