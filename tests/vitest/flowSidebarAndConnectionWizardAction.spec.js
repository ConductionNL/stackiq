// @vitest-environment jsdom
/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The two thin pages parts the manifest names: the Connections page's Add
 * opens the entry wizard for the kind "connection", and a flow's page shows
 * the library's flow sidebar. Each is registered under the name the manifest
 * uses, so the page finds it.
 *
 * @spec openspec/specs/guided-entry-wizard/spec.md#requirement-req-gew-001-applications-services-and-connections-are-added-through-a-step-by-step-wizard
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'
import connections from '../../src/manifest.d/connections.json'
import manifest from '../../src/manifest.json'

vi.mock('@conduction/nextcloud-vue', () => ({
	CnFlowSidebar: {
		name: 'CnFlowSidebar',
		render: () => h('aside', { class: 'flow-sidebar' }),
	},
}))
vi.mock('../../src/components/entryWizard/EntryWizardAction.vue', () => ({
	default: {
		name: 'EntryWizardAction',
		props: { kind: { type: String, default: '' } },
		render() {
			return h('div', { class: 'wizard-action', 'data-kind': this.kind })
		},
	},
}))

const { default: ConnectionWizardAction } =
	await import('../../src/components/entryWizard/ConnectionWizardAction.vue')
const { default: FlowDetailSidebar } =
	await import('../../src/views/flows/FlowDetailSidebar.vue')

const named = (pages, key, value) => pages.filter((page) => page[key] === value)

describe('ConnectionWizardAction', () => {
	it('opens the entry wizard for a connection', () => {
		const wrapper = mount(ConnectionWizardAction)

		expect(
			wrapper.findComponent({ name: 'EntryWizardAction' }).props('kind'),
		).toBe('connection')
		expect(wrapper.find('.wizard-action').attributes('data-kind')).toBe(
			'connection',
		)
	})

	it('is the actions component of the Connections page the manifest declares', () => {
		const pages = named(
			connections.pages ?? [],
			'actionsComponent',
			'ConnectionWizardAction',
		)

		expect(pages).toHaveLength(1)
	})
})

describe('FlowDetailSidebar', () => {
	it("shows the library's flow sidebar and nothing else", () => {
		const wrapper = mount(FlowDetailSidebar)

		expect(wrapper.findComponent({ name: 'CnFlowSidebar' }).exists()).toBe(true)
		expect(wrapper.element.tagName).toBe('ASIDE')
	})

	it('is the sidebar component of a flow page the manifest declares', () => {
		const pages = named(manifest.pages, 'sidebarComponent', 'FlowDetailSidebar')

		expect(pages).toHaveLength(1)
		expect(pages[0].type).toBe('flow')
	})
})
