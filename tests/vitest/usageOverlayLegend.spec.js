// @vitest-environment jsdom

/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The legend under a GEMMA view with applications: an entry for own
 * applications and one for shared applications, the shared one also saying
 * "Shared" in text so the two never differ by colour alone.
 *
 * @spec openspec/changes/archive/2026-11-28-architecture-shared-usage-on-views/specs/shared-usage-on-views/spec.md#requirement-req-suv-001-the-gemma-view-page-must-let-a-user-show-own-and-shared-applications-on-the-view
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

const { default: UsageOverlayLegend } = await import(
	'../../src/components/architecture/UsageOverlayLegend.vue'
)

/**
 * Mount the legend with the given props.
 *
 * @param {object} propsData The own and shared flags.
 * @return {object} The wrapper.
 */
function legend(propsData) {
	return mount(UsageOverlayLegend, { propsData })
}

describe('UsageOverlayLegend', () => {
	it('shows no entry when neither overlay is on', () => {
		const wrapper = legend({})
		expect(wrapper.find('[data-testid="usage-overlay-legend"]').exists()).toBe(true)
		expect(wrapper.findAll('li')).toHaveLength(0)
	})

	it('shows only the own entry, with a solid swatch, when own applications are shown', () => {
		const wrapper = legend({ own: true })
		const items = wrapper.findAll('li')
		expect(items).toHaveLength(1)
		expect(items.at(0).text()).toContain('Our application')
		expect(items.at(0).find('.usage-legend__swatch--own').exists()).toBe(true)
		expect(wrapper.find('.usage-legend__badge').exists()).toBe(false)
	})

	it('names a shared application in text as well as with the dashed swatch', () => {
		const wrapper = legend({ shared: true })
		const items = wrapper.findAll('li')
		expect(items).toHaveLength(1)
		expect(items.at(0).text()).toContain('Shared with a partner')
		expect(items.at(0).find('.usage-legend__swatch--shared').exists()).toBe(true)
		expect(items.at(0).find('.usage-legend__badge').text()).toBe('Shared')
	})

	it('shows both entries, own first, with the swatches hidden from screen readers', () => {
		const wrapper = legend({ own: true, shared: true })
		const items = wrapper.findAll('li')
		expect(items).toHaveLength(2)
		expect(items.at(0).text()).toContain('Our application')
		expect(items.at(1).text()).toContain('Shared with a partner')
		const swatches = wrapper.findAll('.usage-legend__swatch')
		expect(swatches).toHaveLength(2)
		for (let i = 0; i < swatches.length; i++) {
			expect(swatches.at(i).attributes('aria-hidden')).toBe('true')
		}
		expect(wrapper.find('ul').attributes('aria-label')).toBe('Legend')
	})
})
