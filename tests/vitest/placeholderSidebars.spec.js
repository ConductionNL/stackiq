// @vitest-environment jsdom
/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The two placeholder sidebars: the shell's SideBars renders an empty
 * element, and the dashboard sidebar shows one Information tab with a note
 * pointing at the main navigation.
 *
 * @spec openspec/specs/fe-settings-ui/spec.md
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('vue-material-design-icons/InformationOutline.vue', () => ({
	default: {
		name: 'InformationOutline',
		render: () => h('i', { class: 'info-icon' }),
	},
}))
vi.mock('@nextcloud/vue', () => ({
	NcAppSidebar: {
		name: 'NcAppSidebar',
		props: ['name', 'subname'],
		render() {
			return h(
				'aside',
				{ 'data-name': this.name, 'data-subname': this.subname },
				this.$slots.default?.(),
			)
		},
	},
	NcAppSidebarTab: {
		name: 'NcAppSidebarTab',
		props: ['id', 'name', 'order'],
		render() {
			return h('div', { class: 'tab', 'data-id': this.id }, [
				this.$slots.icon?.(),
				this.$slots.default?.(),
			])
		},
	},
	NcNoteCard: {
		name: 'NcNoteCard',
		props: ['type'],
		render() {
			return h('div', { class: 'note ' + this.type }, this.$slots.default?.())
		},
	},
}))

const { default: SideBars } = await import('../../src/sidebars/SideBars.vue')
const { default: DashboardSideBar } =
	await import('../../src/sidebars/dashboard/DashboardSideBar.vue')

describe('SideBars', () => {
	it('renders an empty element', () => {
		const wrapper = mount(SideBars)

		expect(wrapper.element.tagName).toBe('DIV')
		expect(wrapper.element.children).toHaveLength(0)
		expect(wrapper.text()).toBe('')
	})
})

describe('DashboardSideBar', () => {
	it('is the Stackiq sidebar with its quick navigation line', () => {
		const wrapper = mount(DashboardSideBar)

		expect(wrapper.find('aside').attributes('data-name')).toBe('Stackiq')
		expect(wrapper.find('aside').attributes('data-subname')).toBe(
			'Quick navigation',
		)
	})

	it('has one Information tab with an icon and a note about the main navigation', () => {
		const wrapper = mount(DashboardSideBar)
		const tabs = wrapper.findAll('.tab')

		expect(tabs).toHaveLength(1)
		expect(tabs[0].attributes('data-id')).toBe('info-tab')
		expect(tabs[0].find('.info-icon').exists()).toBe(true)
		expect(tabs[0].find('.note.info').text()).toContain(
			'Use the main navigation',
		)
	})
})
