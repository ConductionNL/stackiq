// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The value-against-fit widget of the Portfolio rationalization page reads the
 * report for the organisation chosen in the header, draws its rows and says
 * when the answer was cut short.
 *
 * @spec openspec/changes/declarative-pages-g3-1-portfolio-report/specs/portfolio-rationalization-time/spec.md
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

const state = vi.hoisted(() => ({ calls: [], body: null, loading: false, error: '' }))

vi.mock('@conduction/nextcloud-vue', async () => {
	const { ref: vueRef } = await import('vue')
	return {
		useEndpointSource: (source, options) => {
			state.calls.push({ source, options })
			return { body: vueRef(state.body), loading: vueRef(state.loading), error: vueRef(state.error) }
		},
	}
})
vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal()),
	translate: (app, text, vars) => text.replace(/\{(\w+)\}/g, (match, key) => (vars && key in vars ? String(vars[key]) : match)),
}))

const { default: PortfolioValueFitWidget } = await import('../../src/components/portfolio/PortfolioValueFitWidget.vue')

const CONTENT = { endpointSource: { url: '/apps/stackiq/api/portfolio-report', params: { organisation: '@workspace.organisation' } } }

function mountWith(body, workspace = { organisation: 'org-1' }) {
	state.calls = []
	state.body = body
	return mount(PortfolioValueFitWidget, {
		props: { content: CONTENT, widgetId: 'portfolio-value-fit' },
		global: {
			provide: { cnWorkspaceContext: workspace },
			stubs: { ValueFitPlot: { name: 'ValueFitPlot', props: ['rows'], template: '<div class="plot" />' }, NcNoteCard: { template: '<div class="note"><slot /></div>' }, NcLoadingIcon: true },
		},
	})
}

describe('Portfolio value-against-fit widget', () => {
	it('reads the report named in its content, with the page workspace as token context', () => {
		mountWith(null)
		const [call] = state.calls
		expect(call.source.value).toEqual(CONTENT.endpointSource)
		expect(call.options.ctx()).toEqual({ workspace: { organisation: 'org-1' } })
		expect(call.options.widgetId()).toBe('portfolio-value-fit')
	})

	it('draws the answer rows', () => {
		const rows = [{ uuid: 'g-1', moduleName: 'Zaken' }]
		const wrapper = mountWith({ rows, truncated: false })
		expect(wrapper.findComponent({ name: 'ValueFitPlot' }).props('rows')).toEqual(rows)
		expect(wrapper.find('[data-testid="pr-truncated"]').exists()).toBe(false)
	})

	it('says when the report was cut short', () => {
		const wrapper = mountWith({ rows: [], truncated: true, includedGebruiken: 500, totalGebruiken: 812 })
		expect(wrapper.find('[data-testid="pr-truncated"]').text()).toContain('Showing the first 500 of 812 applications')
	})

	it('asks for an organisation before one is chosen', () => {
		const wrapper = mountWith(null, {})
		expect(wrapper.text()).toContain('Pick an organisation above')
		expect(wrapper.findComponent({ name: 'ValueFitPlot' }).exists()).toBe(false)
	})
})
