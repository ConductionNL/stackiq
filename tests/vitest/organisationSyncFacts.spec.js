// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The organisation sync card's facts (board SkSettingsData): the schedule,
 * the last run, the next run and the result line, as lines and as rendered.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-organisation-sync-card-shows-its-schedule-and-last-run-req-fe-312
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const axios = vi.hoisted(() => ({ get: vi.fn() }))
vi.mock('@nextcloud/axios', () => ({ default: axios }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => '/index.php' + path }))

const { fetchSyncFacts, lastRunLine, nextRunLine, resultLine, scheduleLabel } =
	await import('../../src/utils/organisationSyncFacts.js')
const { default: OrganizationSyncFacts } =
	await import('../../src/views/settings/sections/OrganizationSyncFacts.vue')

const LAST_RUN = {
	startedAt: '2026-11-30 10:00:00',
	finishedAt: '2026-11-30 10:02:00',
	trigger: 'cron',
	organizationsProcessed: 412,
	entitiesCreated: 3,
	entitiesUpdated: 11,
	contactPersonsProcessed: 1034,
	usersCreated: 0,
	errorCount: 0,
}

const stubs = {
	NcNoteCard: {
		props: ['type'],
		template: '<div :data-note="type"><slot /></div>',
	},
}

describe('organisation sync facts', () => {
	it('names the schedule', () => {
		expect(scheduleLabel(3600)).toBe('Every hour')
		expect(scheduleLabel(21600)).toBe('Every 6 hours')
		expect(scheduleLabel(900)).toBe('Every 15 minutes')
		expect(scheduleLabel(0)).toBe('Not scheduled')
	})

	it('writes the last run as the board does: time, duration, organisations and contact persons', () => {
		expect(lastRunLine(LAST_RUN, 'en-GB')).toBe(
			'30 Nov 2026, 10:02 · 2 min · 412 organisations, 1,034 contact persons',
		)
		expect(
			lastRunLine({ ...LAST_RUN, finishedAt: '2026-11-30 10:00:40' }, 'en-GB'),
		).toMatch(/ · 40 s · /)
	})

	it('says the sync has not run yet, and keeps a bare finish time when the record has no counts', () => {
		expect(lastRunLine(null, 'en-GB')).toBe('The sync has not run yet.')
		expect(lastRunLine({ finishedAt: '2026-11-30 10:02:00' }, 'en-GB')).toBe(
			'30 Nov 2026, 10:02',
		)
	})

	it('puts the next run one interval after the last, Off when switched off', () => {
		expect(
			nextRunLine(
				{ enabled: true, interval: 3600, lastRun: LAST_RUN },
				'en-GB',
			),
		).toBe('30 Nov 2026, 11:02')
		expect(
			nextRunLine(
				{ enabled: false, interval: 3600, lastRun: LAST_RUN },
				'en-GB',
			),
		).toBe('Off')
		expect(
			nextRunLine({ enabled: true, interval: 3600, lastRun: null }, 'en-GB'),
		).toBe('At the next cron run')
	})

	it('writes the result line, and nothing without a counted run', () => {
		expect(resultLine(LAST_RUN)).toBe(
			'Last run completed: 3 new, 11 updated, 0 errors',
		)
		expect(resultLine({ finishedAt: '2026-11-30 10:02:00' })).toBe('')
		expect(resultLine(null)).toBe('')
	})
})

describe('fetchSyncFacts', () => {
	beforeEach(() => {
		axios.get.mockReset()
	})

	it('reads the sync status route', async () => {
		axios.get.mockResolvedValue({
			data: { interval: 3600, enabled: true, lastRun: null, current: null },
		})

		await expect(fetchSyncFacts()).resolves.toMatchObject({
			interval: 3600,
			enabled: true,
		})
		expect(axios.get).toHaveBeenCalledWith(
			'/index.php/apps/stackiq/api/sync/status',
		)
	})

	it('throws the server message', async () => {
		axios.get.mockRejectedValue({
			response: {
				data: { message: 'Not allowed to see the synchronisation' },
			},
		})

		await expect(fetchSyncFacts()).rejects.toThrow(
			'Not allowed to see the synchronisation',
		)
	})
})

describe('OrganizationSyncFacts', () => {
	beforeEach(() => {
		axios.get.mockReset()
	})

	it('shows the schedule, the last run, the next run and the result', async () => {
		axios.get.mockResolvedValue({
			data: {
				interval: 3600,
				enabled: true,
				lastRun: LAST_RUN,
				current: null,
			},
		})
		const wrapper = mount(OrganizationSyncFacts, { global: { stubs } })
		await flushPromises()

		expect(wrapper.get('[data-fact="schedule"]').text()).toBe('Every hour')
		expect(wrapper.get('[data-fact="last-run"]').text()).toContain(
			'412 organisations, 1,034 contact persons',
		)
		expect(wrapper.get('[data-fact="next-run"]').text()).not.toBe('…')
		expect(wrapper.get('[data-fact="result"]').text()).toBe(
			'Last run completed: 3 new, 11 updated, 0 errors',
		)
	})

	it('reads again on load(), as a manual sync asks', async () => {
		axios.get.mockResolvedValueOnce({
			data: { interval: 3600, enabled: true, lastRun: null },
		})
		const wrapper = mount(OrganizationSyncFacts, { global: { stubs } })
		await flushPromises()
		expect(wrapper.find('[data-fact="result"]').exists()).toBe(false)

		axios.get.mockResolvedValueOnce({
			data: { interval: 3600, enabled: true, lastRun: LAST_RUN },
		})
		await wrapper.vm.load()
		await flushPromises()

		expect(wrapper.get('[data-fact="result"]').text()).toBe(
			'Last run completed: 3 new, 11 updated, 0 errors',
		)
	})

	it('shows the error when the status cannot be read', async () => {
		axios.get.mockRejectedValue(new Error('boom'))
		const wrapper = mount(OrganizationSyncFacts, { global: { stubs } })
		await flushPromises()

		expect(wrapper.get('[data-note="error"]').text()).toBe(
			'The synchronisation status could not be read',
		)
	})
})
