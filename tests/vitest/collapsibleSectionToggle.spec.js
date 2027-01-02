// @vitest-environment jsdom

/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The collapse toggle of CollapsibleSection shows and hides its slot.
 *
 * @spec openspec/specs/fe-shell-navigation/spec.md#scenario-toggle-a-collapsible-section
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import CollapsibleSection from '../../src/components/CollapsibleSection.vue'

const SLOT = '<p class="probe-body">Section body</p>'

/**
 * Mount a section with a probe in its default slot.
 *
 * @param {object} props - extra props.
 * @return {object} The wrapper.
 */
function mountSection(props = {}) {
	return mount(CollapsibleSection, {
		props: { name: 'User groups', ...props },
		slots: { default: SLOT },
	})
}

/**
 * The collapse toggle button.
 *
 * @param {object} wrapper - the mounted section.
 * @return {object} The button wrapper.
 */
function toggleOf(wrapper) {
	const button = wrapper
		.findAll('button')
		.find((candidate) =>
			/^(Collapse|Expand) section$/.test(candidate.attributes('aria-label')),
		)
	expect(button, 'the section has a collapse toggle').toBeTruthy()
	return button
}

describe('CollapsibleSection toggle', () => {
	it('starts collapsed and shows its content after the toggle', async () => {
		const wrapper = mountSection()
		expect(wrapper.find('.probe-body').exists()).toBe(false)
		expect(toggleOf(wrapper).attributes('aria-label')).toBe('Expand section')

		await toggleOf(wrapper).trigger('click')

		expect(wrapper.find('.probe-body').exists()).toBe(true)
		expect(toggleOf(wrapper).attributes('aria-label')).toBe('Collapse section')
	})

	it('hides its content again on the second toggle', async () => {
		const wrapper = mountSection({ defaultExpanded: true })
		expect(wrapper.find('.probe-body').exists()).toBe(true)

		await toggleOf(wrapper).trigger('click')

		expect(wrapper.find('.probe-body').exists()).toBe(false)
	})
})
