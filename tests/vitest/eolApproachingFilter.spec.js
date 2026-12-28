// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The "EOL approaching" filter of the applications-in-use list: the window
 * from the app setting, the filter and its ordering, and the toggle that shows
 * the filter on the portfolio roadmap.
 *
 * @spec openspec/specs/application-lifecycle-tracking/spec.md#scenario-eol-approaching-filter-respects-the-window
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
	DEFAULT_EOL_WARNING_WINDOW_DAYS,
	eolWarningWindowDays,
} from '../../src/utils/eolWarningWindow.js'
import { eolApproachingUsages } from '../../src/utils/lifecyclePhase.js'

const initialState = vi.hoisted(() => ({ values: {} }))
vi.mock('@nextcloud/initial-state', () => ({
	loadState: (app, key, fallback) =>
		key in initialState.values ? initialState.values[key] : fallback,
}))
vi.mock('../../src/composables/useLiveCollections.js', () => ({
	useLiveCollections: vi.fn(),
}))
vi.mock('../../src/utils/objectTypeCollection.js', () => ({
	fetchObjectTypeCollection: vi.fn(),
}))
const store = vi.hoisted(() => ({
	objectStore: {
		collections: {},
		getCollection(type) {
			return this.collections[type]
		},
	},
}))
vi.mock('../../src/store/store.js', () => store)

const NOW = new Date('2026-06-15T12:00:00Z')

const VERSIONS = {
	'v-soon': { id: 'v-soon', version: '2.1', dateEndSupport: '2026-08-01' },
	'v-sooner': { id: 'v-sooner', version: '1.0', dateEndSupport: '2026-07-01' },
	'v-day-120': { id: 'v-day-120', version: '3.0', dateEndSupport: '2026-10-13' },
	'v-later': { id: 'v-later', version: '4.0', dateEndSupport: '2027-03-01' },
	'v-passed': { id: 'v-passed', version: '0.9', dateEndSupport: '2026-01-01' },
	'v-open': { id: 'v-open', version: '5.0' },
}

const usage = (id, versionId) => ({ id, module: 'm-1', moduleVersion: versionId })

const USAGES = [
	usage('u-soon', 'v-soon'),
	usage('u-later', 'v-later'),
	usage('u-passed', 'v-passed'),
	usage('u-sooner', 'v-sooner'),
	usage('u-day-120', 'v-day-120'),
	usage('u-open', 'v-open'),
	usage('u-unlinked', null),
]

describe('eolWarningWindowDays', () => {
	it('reads the app setting the page carries', () => {
		expect(eolWarningWindowDays(() => 90)).toBe(90)
		expect(eolWarningWindowDays(() => '30')).toBe(30)
	})

	it('is 180 days without the setting or with a value that is not positive', () => {
		expect(DEFAULT_EOL_WARNING_WINDOW_DAYS).toBe(180)
		expect(eolWarningWindowDays(() => null)).toBe(180)
		expect(eolWarningWindowDays(() => 0)).toBe(180)
		expect(eolWarningWindowDays(() => -3)).toBe(180)
		expect(eolWarningWindowDays(() => 'soon')).toBe(180)
		expect(
			eolWarningWindowDays(() => {
				throw new Error('no state')
			}),
		).toBe(180)
	})
})

describe('eolApproachingUsages', () => {
	it('keeps only the usages whose version ends support within the window, earliest first', () => {
		const kept = eolApproachingUsages(USAGES, {
			versions: VERSIONS,
			windowDays: 90,
			now: NOW,
		})

		expect(kept.map((row) => row.usage.id)).toEqual(['u-sooner', 'u-soon'])
		expect(kept.map((row) => row.endDate)).toEqual(['2026-07-01', '2026-08-01'])
	})

	it('widens with the window: 180 days takes in a version ending in 120 days', () => {
		const kept = eolApproachingUsages(USAGES, {
			versions: VERSIONS,
			windowDays: 180,
			now: NOW,
		})

		expect(kept.map((row) => row.usage.id)).toEqual([
			'u-sooner',
			'u-soon',
			'u-day-120',
		])
	})

	it('leaves out a version that already passed end-of-support, one without a date and an unlinked usage', () => {
		const ids = eolApproachingUsages(USAGES, {
			versions: VERSIONS,
			windowDays: 10000,
			now: NOW,
		}).map((row) => row.usage.id)

		expect(ids).not.toContain('u-passed')
		expect(ids).not.toContain('u-open')
		expect(ids).not.toContain('u-unlinked')
		expect(ids).toEqual(['u-sooner', 'u-soon', 'u-day-120', 'u-later'])
	})

	it('copies nothing onto the usage', () => {
		const record = usage('u-x', 'v-soon')
		const before = JSON.stringify(record)
		eolApproachingUsages([record], {
			versions: VERSIONS,
			windowDays: 180,
			now: NOW,
		})

		expect(JSON.stringify(record)).toBe(before)
	})
})

describe('LifecycleRoadmapView EOL approaching filter', () => {
	beforeEach(() => {
		vi.useFakeTimers({ toFake: ['Date'] })
		vi.setSystemTime(NOW)
		store.objectStore.collections = {
			usage: { results: USAGES },
			moduleVersion: { results: Object.values(VERSIONS) },
			module: { results: [{ id: 'm-1', name: 'Zaaksysteem' }] },
			organization: { results: [] },
		}
	})

	/**
	 * Mount the roadmap with the given window in the initial state and switch the filter on.
	 *
	 * @param {number|null} days The carried `eol_warning_window_days`.
	 * @return {Promise<object>} The wrapper.
	 */
	async function filteredWithWindow(days) {
		initialState.values = days === null ? {} : { eol_warning_window_days: days }
		const { default: LifecycleRoadmapView } =
			await import('../../src/views/LifecycleRoadmapView.vue')
		const wrapper = mount(LifecycleRoadmapView, {
			global: {
				stubs: { NcSelect: { template: '<div />' } },
				mocks: { $router: { push: vi.fn() } },
			},
		})
		await flushPromises()
		await wrapper.find('[data-testid="eol-approaching-filter"]').trigger('click')
		return wrapper
	}

	it('lists the usages within the configured 90-day window, earliest end-of-support first', async () => {
		const wrapper = await filteredWithWindow(90)
		const rows = wrapper.findAll('[data-testid="eol-approaching-list"] li')

		expect(rows).toHaveLength(2)
		expect(rows[0].text()).toContain('2026-07-01')
		expect(rows[1].text()).toContain('2026-08-01')
		expect(wrapper.find('[data-testid="eol-window"]').text()).toContain('90')
		vi.useRealTimers()
	})

	it('uses 180 days without the setting', async () => {
		const wrapper = await filteredWithWindow(null)

		expect(
			wrapper.findAll('[data-testid="eol-approaching-list"] li'),
		).toHaveLength(3)
		expect(wrapper.find('[data-testid="eol-window"]').text()).toContain('180')
		vi.useRealTimers()
	})

	it('shows the phase groups again once the filter is switched off', async () => {
		const wrapper = await filteredWithWindow(90)
		await wrapper.find('[data-testid="eol-approaching-filter"]').trigger('click')

		expect(wrapper.find('[data-testid="eol-approaching-list"]').exists()).toBe(
			false,
		)
		vi.useRealTimers()
	})
})
