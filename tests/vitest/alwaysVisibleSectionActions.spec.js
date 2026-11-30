// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */
/**
 * A section's header actions carry nextcloud-vue's action-row class, so under
 * the board look they sit in the card's title row and wrap there. They used to
 * be placed absolutely at the card's top right, which in a half-width card of
 * the admin tabs ran them over the title and into the neighbouring card.
 *
 * @spec openspec/changes/admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import AlwaysVisibleSection from '../../src/components/AlwaysVisibleSection.vue'

describe('AlwaysVisibleSection header actions', () => {
	it('render as the section\'s action row, a direct child of the section', () => {
		const wrapper = mount(AlwaysVisibleSection, {
			props: { name: 'End-of-life feed', showSaveButton: true, showRefreshButton: true },
			slots: { 'header-actions': '<button class="probe-action">Sync now</button>' },
		})
		const actions = wrapper.find('.cn-settings-section__actions')
		expect(actions.exists()).toBe(true)
		expect(actions.element.parentElement.classList.contains('settings-section')).toBe(true)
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
})
