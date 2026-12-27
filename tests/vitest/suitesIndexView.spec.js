// @vitest-environment jsdom
/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The suites index page: the self-fetching index over the suite schema with
 * the "New suite" action opening the wizard, a clicked row opening that
 * suite's page, and a created suite opening its page and closing the wizard.
 *
 * @spec openspec/specs/suite-wizard/spec.md#requirement-the-suite-index-page-shall-list-existing-suites
 */

import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

globalThis.t = (app, text) => text

vi.mock('vue-material-design-icons/Plus.vue', () => ({
	default: { name: 'Plus', render: () => h('i', { class: 'plus' }) },
}))
vi.mock('@nextcloud/vue', () => ({
	NcButton: {
		name: 'NcButton',
		props: ['variant'],
		emits: ['click'],
		render() {
			return h(
				'button',
				{ class: this.variant, onClick: () => this.$emit('click') },
				[this.$slots.icon?.(), this.$slots.default?.()],
			)
		},
	},
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnIndexPage: {
		name: 'CnIndexPage',
		props: ['title', 'register', 'schema', 'columns', 'showAdd', 'showTitle'],
		emits: ['rowClick'],
		render() {
			return h('div', { class: 'index-page' }, this.$slots.actions?.())
		},
	},
}))
vi.mock('../../src/dialogs/SuiteWizardDialog.vue', () => ({
	default: {
		name: 'SuiteWizardDialog',
		props: ['show'],
		emits: ['update:show', 'created'],
		render: () => h('div', { class: 'wizard' }),
	},
}))

const { default: SuitesIndexView } =
	await import('../../src/views/suites/SuitesIndexView.vue')

describe('SuitesIndexView', () => {
	let push
	let pushed

	beforeEach(() => {
		pushed = Promise.resolve()
		push = vi.fn(() => pushed)
	})

	const open = () =>
		mount(SuitesIndexView, { global: { mocks: { $router: { push } } } })

	it('lists the suite schema of the stackiq register with its own Add button', () => {
		const page = open().findComponent({ name: 'CnIndexPage' })

		expect(page.props('register')).toBe('stackiq')
		expect(page.props('schema')).toBe('suite')
		expect(page.props('columns')).toEqual([
			'name',
			'shortDescription',
			'website',
		])
		expect(page.props('showAdd')).toBe(false)
		expect(page.props('title')).toBe('Suites')
	})

	it('opens the wizard from New suite', async () => {
		const wrapper = open()
		expect(
			wrapper.findComponent({ name: 'SuiteWizardDialog' }).props('show'),
		).toBe(false)

		await wrapper.find('button.primary').trigger('click')

		expect(wrapper.find('button.primary').text()).toBe('New suite')
		expect(
			wrapper.findComponent({ name: 'SuiteWizardDialog' }).props('show'),
		).toBe(true)
	})

	it("opens a clicked suite's page by its id, uuid or metadata id", async () => {
		const wrapper = open()
		const page = wrapper.findComponent({ name: 'CnIndexPage' })

		await page.vm.$emit('rowClick', { id: 'a', uuid: 'b' })
		await page.vm.$emit('rowClick', { uuid: 'b' })
		await page.vm.$emit('rowClick', { '@self': { id: 'c' } })

		expect(push.mock.calls.map(([to]) => to)).toEqual([
			{ name: 'SuiteDetail', params: { id: 'a' } },
			{ name: 'SuiteDetail', params: { id: 'b' } },
			{ name: 'SuiteDetail', params: { id: 'c' } },
		])
	})

	it('goes nowhere for a row without an id', async () => {
		const wrapper = open()
		const page = wrapper.findComponent({ name: 'CnIndexPage' })

		await page.vm.$emit('rowClick', {})
		await page.vm.$emit('rowClick', null)

		expect(push).not.toHaveBeenCalled()
	})

	it('closes the wizard and opens the new suite when one is created', async () => {
		const wrapper = open()
		await wrapper.find('button.primary').trigger('click')
		const wizard = wrapper.findComponent({ name: 'SuiteWizardDialog' })

		await wizard.vm.$emit('created', 'suite-9')

		expect(wizard.props('show')).toBe(false)
		expect(push).toHaveBeenCalledWith({
			name: 'SuiteDetail',
			params: { id: 'suite-9' },
		})
	})

	it('only closes the wizard when no suite id comes back, and ignores a refused navigation', async () => {
		pushed = Promise.reject(new Error('duplicate'))
		const wrapper = open()
		await wrapper.find('button.primary').trigger('click')
		const wizard = wrapper.findComponent({ name: 'SuiteWizardDialog' })

		await wizard.vm.$emit('created', '')
		expect(wizard.props('show')).toBe(false)
		expect(push).not.toHaveBeenCalled()

		await wizard.vm.$emit('created', 'suite-9')
		expect(push).toHaveBeenCalledTimes(1)
	})
})
