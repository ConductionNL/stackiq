// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * A section's header actions carry nextcloud-vue's action-row class, so under
 * the board look they sit in the card's title row and wrap there. They used to
 * be placed absolutely at the card's top right, which in a half-width card of
 * the admin tabs ran them over the title and into the neighbouring card.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import AlwaysVisibleSection from '../../src/components/AlwaysVisibleSection.vue'

describe('AlwaysVisibleSection header actions', () => {
	it("render as the section's action row, a direct child of the section", () => {
		const wrapper = mount(AlwaysVisibleSection, {
			props: {
				name: 'End-of-life feed',
				showSaveButton: true,
				showRefreshButton: true,
			},
			slots: {
				'header-actions': '<button class="probe-action">Sync now</button>',
			},
		})
		const actions = wrapper.find('.cn-settings-section__actions')
		expect(actions.exists()).toBe(true)
		expect(
			actions.element.parentElement.classList.contains('settings-section'),
		).toBe(true)
		expect(actions.find('.probe-action').exists()).toBe(true)
		expect(actions.findAll('button').length).toBeGreaterThanOrEqual(3)
	})

	it('pass a wide class through to the section, so the board spans the card', () => {
		const wrapper = mount(AlwaysVisibleSection, {
			props: { name: 'CMDB import' },
			attrs: { class: 'cn-settings-section--wide' },
		})
		expect(wrapper.classes()).toContain('cn-settings-section--wide')
		expect(wrapper.classes()).toContain('settings-section')
	})

	it('render body actions under the content and Save in a footer, not in the title row, when saveInFooter is set', async () => {
		const wrapper = mount(AlwaysVisibleSection, {
			props: {
				name: 'Organisation sync',
				showSaveButton: true,
				saveInFooter: true,
				canSave: true,
				saveButtonText: 'Save',
			},
			slots: {
				default: '<p class="probe-content">Status</p>',
				bodyActions: '<button class="probe-sync">Sync now</button>',
			},
		})
		const content = wrapper.find('.section-content')
		const body = content.find('.section-body-actions')
		const footer = content.find('.section-footer')
		expect(body.find('.probe-sync').exists()).toBe(true)
		expect(footer.find('.footer-save-button').exists()).toBe(true)
		expect(
			wrapper
				.find('.cn-settings-section__actions .title-save-button')
				.exists(),
		).toBe(false)
		const order = [
			...content.element.querySelectorAll(
				'.probe-content, .section-body-actions, .section-footer',
			),
		].map((el) => el.className)
		expect(order).toEqual([
			'probe-content',
			'section-body-actions',
			'section-footer',
		])

		await footer.find('button').trigger('click')
		expect(wrapper.emitted('save')).toHaveLength(1)
	})

	it('keep Save in the title row and draw no body row by default', () => {
		const wrapper = mount(AlwaysVisibleSection, {
			props: { name: 'Mail', showSaveButton: true },
		})
		expect(
			wrapper
				.find('.cn-settings-section__actions .title-save-button')
				.exists(),
		).toBe(true)
		expect(wrapper.find('.section-footer').exists()).toBe(false)
		expect(wrapper.find('.section-body-actions').exists()).toBe(false)
	})
})
