// @vitest-environment jsdom
/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The admin settings shell's two small parts: the section Save button (label,
 * spinner while saving, disabled, click) and the confirmation before a
 * federation peer is removed (the peer and its consequence, Cancel closes,
 * Remove peer confirms).
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
vi.mock('vue-material-design-icons/ContentSave.vue', () => ({
	default: { name: 'Save', render: () => h('span', { class: 'save-icon' }) },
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
		render: () => h('span', { class: 'spinner' }),
	},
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

const { default: SectionSaveButton } =
	await import('../../src/components/SectionSaveButton.vue')
const { default: RemovePeerDialog } =
	await import('../../src/modals/federation/RemovePeerDialog.vue')

describe('SectionSaveButton', () => {
	it('shows the label and the save icon, and emits click when pressed', async () => {
		const wrapper = mount(SectionSaveButton)

		expect(wrapper.text()).toBe('Save')
		expect(wrapper.find('.save-icon').exists()).toBe(true)
		expect(wrapper.find('.spinner').exists()).toBe(false)

		await wrapper.find('button').trigger('click')
		expect(wrapper.emitted('click')).toHaveLength(1)
	})

	it('swaps the icon for a spinner while saving and takes its own label', () => {
		const wrapper = mount(SectionSaveButton, {
			props: { text: 'Save settings', saving: true },
		})

		expect(wrapper.text()).toBe('Save settings')
		expect(wrapper.find('.spinner').exists()).toBe(true)
		expect(wrapper.find('.save-icon').exists()).toBe(false)
	})

	it('is disabled when asked to be, and then emits nothing', async () => {
		const wrapper = mount(SectionSaveButton, { props: { disabled: true } })

		expect(wrapper.find('button').attributes('disabled')).toBeDefined()
		await wrapper.find('button').trigger('click')
		expect(wrapper.emitted('click')).toBeUndefined()
	})
})

describe('RemovePeerDialog', () => {
	it('names the peer with its url and says what removing it does', () => {
		const wrapper = mount(RemovePeerDialog, {
			props: {
				peer: { name: 'Gemeente Zuid', url: 'https://zuid.example.nl' },
			},
		})

		expect(wrapper.find('section').attributes('data-name')).toBe('Remove peer?')
		expect(wrapper.find('dd').text()).toBe(
			'Gemeente Zuid · https://zuid.example.nl',
		)
		expect(wrapper.text()).toContain('Stackiq stops fetching from this peer')
		expect(wrapper.text()).toContain('your own announcement stays')
	})

	it('shows only the url for a peer without a name', () => {
		const wrapper = mount(RemovePeerDialog, {
			props: { peer: { url: 'https://noord.example.nl' } },
		})

		expect(wrapper.find('dd').text()).toBe('https://noord.example.nl')
	})

	it('emits confirm from Remove peer, and close from Cancel and from the dialog', async () => {
		const wrapper = mount(RemovePeerDialog, {
			props: { peer: { url: 'https://zuid.example.nl' } },
		})
		const buttons = wrapper.findAll('button.secondary, button.error')

		await buttons.find((b) => b.text() === 'Remove peer').trigger('click')
		expect(wrapper.emitted('confirm')).toHaveLength(1)
		expect(wrapper.emitted('close')).toBeUndefined()

		await buttons.find((b) => b.text() === 'Cancel').trigger('click')
		await wrapper.find('button.x').trigger('click')
		expect(wrapper.emitted('close')).toHaveLength(2)
		expect(wrapper.emitted('confirm')).toHaveLength(1)
	})
})
