// @vitest-environment jsdom
/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Two thin wrappers the manifest names: the Connections page's Add (the entry
 * wizard for a connection) and the sidebar of the flow detail page (the shared
 * flow controls). Each must hand its page the one component it stands for.
 *
 * @spec openspec/specs/guided-entry-wizard/spec.md#requirement-req-gew-001-applications-services-and-connections-are-added-through-a-step-by-step-wizard
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('@conduction/nextcloud-vue', () => ({
	CnFlowSidebar: {
		name: 'CnFlowSidebar',
		render: () => h('aside', { class: 'flow-sidebar' }),
	},
}))
vi.mock('../../src/components/entryWizard/EntryWizardAction.vue', () => ({
	default: {
		name: 'EntryWizardAction',
		props: ['kind'],
		render() {
			return h('div', { class: 'entry-wizard', 'data-kind': this.kind })
		},
	},
}))

const { default: ConnectionWizardAction } =
	await import('../../src/components/entryWizard/ConnectionWizardAction.vue')
const { default: FlowDetailSidebar } =
	await import('../../src/views/flows/FlowDetailSidebar.vue')

describe('ConnectionWizardAction', () => {
	it('opens the entry wizard for a connection and nothing else', () => {
		const wrapper = mount(ConnectionWizardAction)

		expect(wrapper.findAll('.entry-wizard')).toHaveLength(1)
		expect(wrapper.find('.entry-wizard').attributes('data-kind')).toBe(
			'connection',
		)
	})
})

describe('FlowDetailSidebar', () => {
	it('shows the shared flow sidebar, so a flow can be named and edited beside its canvas', () => {
		const wrapper = mount(FlowDetailSidebar)

		expect(wrapper.findAll('.flow-sidebar')).toHaveLength(1)
	})
})
