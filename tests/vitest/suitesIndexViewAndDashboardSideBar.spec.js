// @vitest-environment jsdom
/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The Suites index page (a row opens the suite, New suite opens the wizard and
 * a created suite is opened at once) and the dashboard's quick-navigation
 * sidebar.
 *
 * @spec openspec/specs/guided-entry-wizard/spec.md#requirement-req-gew-001-applications-services-and-connections-are-added-through-a-step-by-step-wizard
 */

import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

globalThis.t = (app, text) => text

vi.mock('vue-material-design-icons/Plus.vue', () => ({
	default: { name: 'Plus', render: () => h('i', { class: 'plus' }) },
}))
vi.mock('vue-material-design-icons/InformationOutline.vue', () => ({
	default: { name: 'Info', render: () => h('i', { class: 'info-icon' }) },
}))
vi.mock('../../src/dialogs/SuiteWizardDialog.vue', () => ({
	default: {
		name: 'SuiteWizardDialog',
		props: ['show'],
		emits: ['update:show', 'created'],
		render() {
			return h('div', {
				class: 'wizard',
				'data-show': String(this.show),
				onClick: () => this.$emit('created', 'suite-9'),
			})
		},
	},
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnIndexPage: {
		name: 'CnIndexPage',
		props: ['title', 'schema', 'register', 'columns', 'showAdd'],
		emits: ['rowClick'],
		render() {
			return h(
				'section',
				{
					class: 'index',
					'data-schema': this.schema,
					'data-add': String(this.showAdd),
					'data-columns': this.columns.join(','),
					onClick: () => this.$emit('rowClick', this.$attrs.row),
				},
				this.$slots.actions?.(),
			)
		},
	},
}))
vi.mock('@nextcloud/vue', () => ({
	NcButton: {
		name: 'NcButton',
		emits: ['click'],
		render() {
			return h(
				'button',
				{ onClick: () => this.$emit('click') },
				this.$slots.default?.(),
			)
		},
	},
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
		props: ['id', 'name'],
		render() {
			return h('div', { class: 'tab', 'data-id': this.id }, [
				this.$slots.icon?.(),
				this.$slots.default?.(),
			])
		},
	},
	NcNoteCard: {
		name: 'NcNoteCard',
		render() {
			return h('div', { class: 'note' }, this.$slots.default?.())
		},
	},
}))

const { default: SuitesIndexView } =
	await import('../../src/views/suites/SuitesIndexView.vue')
const { default: DashboardSideBar } =
	await import('../../src/sidebars/dashboard/DashboardSideBar.vue')

describe('SuitesIndexView', () => {
	const push = vi.fn()
	const mountView = () =>
		mount(SuitesIndexView, {
			global: { mocks: { $router: { push } } },
		})

	beforeEach(() => {
		push.mockReset()
		push.mockResolvedValue(undefined)
	})

	it('lists the suite schema with its three columns and its own New suite button', () => {
		const wrapper = mountView()
		const index = wrapper.find('.index')

		expect(index.attributes('data-schema')).toBe('suite')
		expect(index.attributes('data-columns')).toBe(
			'name,shortDescription,website',
		)
		expect(index.attributes('data-add')).toBe('false')
		expect(wrapper.find('button').text()).toBe('New suite')
	})

	it('opens the suite wizard from New suite', async () => {
		const wrapper = mountView()
		expect(wrapper.find('.wizard').attributes('data-show')).toBe('false')

		await wrapper.find('button').trigger('click')

		expect(wrapper.find('.wizard').attributes('data-show')).toBe('true')
	})

	it('opens the suite of a clicked row by its id, uuid or @self id, and ignores a row without one', () => {
		const wrapper = mountView()

		wrapper.vm.onRowOpen({ id: 'a' })
		wrapper.vm.onRowOpen({ uuid: 'b' })
		wrapper.vm.onRowOpen({ '@self': { id: 'c' } })
		wrapper.vm.onRowOpen({})
		wrapper.vm.onRowOpen(null)

		expect(push.mock.calls.map(([to]) => to)).toEqual([
			{ name: 'SuiteDetail', params: { id: 'a' } },
			{ name: 'SuiteDetail', params: { id: 'b' } },
			{ name: 'SuiteDetail', params: { id: 'c' } },
		])
	})

	it('closes the wizard and opens a created suite, and only closes it when no id came back', async () => {
		const wrapper = mountView()
		await wrapper.find('button').trigger('click')

		await wrapper.find('.wizard').trigger('click')
		expect(push).toHaveBeenCalledWith({
			name: 'SuiteDetail',
			params: { id: 'suite-9' },
		})
		expect(wrapper.find('.wizard').attributes('data-show')).toBe('false')

		push.mockClear()
		wrapper.vm.showWizard = true
		wrapper.vm.onSuiteCreated(undefined)
		expect(wrapper.vm.showWizard).toBe(false)
		expect(push).not.toHaveBeenCalled()
	})

	it('survives a refused navigation', () => {
		push.mockRejectedValue(new Error('duplicated'))
		const wrapper = mountView()

		expect(() => wrapper.vm.onRowOpen({ id: 'a' })).not.toThrow()
	})
})

describe('DashboardSideBar', () => {
	it('names the app and offers one information tab with the welcome note', () => {
		const wrapper = mount(DashboardSideBar)

		expect(wrapper.find('aside').attributes('data-name')).toBe('Stackiq')
		expect(wrapper.find('aside').attributes('data-subname')).toBe(
			'Quick navigation',
		)
		expect(wrapper.findAll('.tab')).toHaveLength(1)
		expect(wrapper.find('.tab').attributes('data-id')).toBe('info-tab')
		expect(wrapper.find('.info-icon').exists()).toBe(true)
		expect(wrapper.find('.note').text()).toContain(
			'Welcome to the Stackiq dashboard',
		)
	})
})
