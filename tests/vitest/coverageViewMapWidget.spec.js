// @vitest-environment jsdom
/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The coverage map widget on the GEMMA plate page: it reads the organisation
 * the page picked and hands that organisation's coverage rows to the map.
 *
 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-003-the-coverage-shall-be-drawn-on-a-gemma-view-as-a-map
 */

import axios from '@nextcloud/axios'
import { flushPromises, shallowMount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import CoverageViewMapWidget from '../../src/views/organisaties/CoverageViewMapWidget.vue'

vi.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: vi.fn() },
}))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (url) => url,
}))
vi.mock('../../src/views/organisaties/CoverageViewMap.vue', () => ({
	default: { name: 'CoverageViewMap', props: ['components'], render: () => null },
}))

/**
 * Mount the widget under a page that picked the given organisation.
 *
 * @param {object|null} workspace The workspace context the page provides.
 * @return {object} The wrapper.
 */
function mountFor(workspace) {
	return shallowMount(CoverageViewMapWidget, {
		global: { provide: { cnWorkspaceContext: workspace } },
	})
}

describe('CoverageViewMapWidget', () => {
	afterEach(() => {
		vi.clearAllMocks()
	})

	it('asks for nothing and draws no map while no organisation is picked', async () => {
		const wrapper = mountFor({ value: { organisation: '' } })
		await flushPromises()

		expect(axios.get).not.toHaveBeenCalled()
		expect(wrapper.findComponent({ name: 'CoverageViewMap' }).exists()).toBe(false)
	})

	it('hands the picked organisation\'s rows to the map', async () => {
		const rows = [{ id: 'c1', state: 'covered' }]
		axios.get.mockResolvedValue({ data: { components: rows } })

		const wrapper = mountFor({ value: { organisation: 'org-1' } })
		await flushPromises()

		expect(axios.get).toHaveBeenCalledWith(
			'/apps/stackiq/api/reference-component-coverage',
			{ params: { organisation: 'org-1' } },
		)
		expect(wrapper.findComponent({ name: 'CoverageViewMap' }).props('components')).toEqual(rows)
	})

	it('draws no map when the request fails or answers without rows', async () => {
		axios.get.mockRejectedValueOnce(new Error('offline'))
		const failed = mountFor({ organisation: 'org-1' })
		await flushPromises()
		expect(axios.get).toHaveBeenCalledTimes(1)
		expect(failed.findComponent({ name: 'CoverageViewMap' }).exists()).toBe(false)

		axios.get.mockResolvedValueOnce({ data: { components: 'nonsense' } })
		const empty = mountFor({ organisation: 'org-2' })
		await flushPromises()
		expect(empty.findComponent({ name: 'CoverageViewMap' }).exists()).toBe(false)
	})
})
