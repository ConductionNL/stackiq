/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The ArchiMate card's round-trip line (board SkSettingsData) and the
 * request for the last check.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/archimate-round-trip-check/spec.md#requirement-req-art-005-the-data-tab-shall-show-the-last-round-trip-check
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const axios = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }))
vi.mock('@nextcloud/axios', () => ({ default: axios }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => '/index.php' + path }))

const { fetchLastRoundTrip, roundTripLine } =
	await import('../../src/utils/archiMateRoundTrip.js')

const CHECKED_AT = '2026-10-02T09:41:00+00:00'

describe('roundTripLine', () => {
	it('says no check has run before the first one', () => {
		expect(roundTripLine(null, 'en-GB')).toBe('No round-trip check has run yet.')
		expect(roundTripLine({ imported: true }, 'en-GB')).toBe(
			'No round-trip check has run yet.',
		)
	})

	it('names the date, the unchanged elements, all relationships and the lost elements, as the board does', () => {
		const report = {
			checkedAt: CHECKED_AT,
			imported: true,
			categories: {
				elements: {
					source: 28500,
					result: 28497,
					missing: 3,
					extra: 0,
					changed: 0,
				},
				relationships: {
					source: 41210,
					result: 41210,
					missing: 0,
					extra: 0,
					changed: 0,
				},
			},
		}

		expect(roundTripLine(report, 'en-GB')).toBe(
			'Round-trip check of 2 Oct 2026: 28,497 of 28,500 elements and all 41,210 relationships came back unchanged. 3 elements were lost.',
		)
	})

	it('counts changed relationships as not unchanged and leaves out the lost sentence when nothing is missing', () => {
		const report = {
			checkedAt: CHECKED_AT,
			imported: true,
			categories: {
				elements: {
					source: 10,
					result: 10,
					missing: 0,
					extra: 0,
					changed: 0,
				},
				relationships: {
					source: 20,
					result: 20,
					missing: 0,
					extra: 0,
					changed: 2,
				},
			},
		}

		expect(roundTripLine(report, 'en-GB')).toBe(
			'Round-trip check of 2 Oct 2026: 10 of 10 elements and 18 of 20 relationships came back unchanged.',
		)
	})

	it('says one element was lost in the singular', () => {
		const report = {
			checkedAt: CHECKED_AT,
			imported: true,
			categories: {
				elements: { source: 2, missing: 1 },
				relationships: { source: 0 },
			},
		}

		expect(roundTripLine(report, 'en-GB')).toMatch(/ 1 element was lost\.$/)
	})

	it('says the model was not imported for such a check', () => {
		expect(
			roundTripLine({ checkedAt: CHECKED_AT, imported: false }, 'en-GB'),
		).toBe('Round-trip check of 2 Oct 2026: the model was not imported.')
	})
})

describe('fetchLastRoundTrip', () => {
	beforeEach(() => {
		axios.get.mockReset()
	})

	it('reads the last check from its route', async () => {
		axios.get.mockResolvedValue({
			data: { success: true, last: { checkedAt: CHECKED_AT } },
		})

		await expect(fetchLastRoundTrip()).resolves.toEqual({
			checkedAt: CHECKED_AT,
		})
		expect(axios.get).toHaveBeenCalledWith(
			'/index.php/apps/stackiq/api/archimate/round-trip-check/last',
		)
	})

	it('answers null when no check has run', async () => {
		axios.get.mockResolvedValue({ data: { success: true, last: null } })

		await expect(fetchLastRoundTrip()).resolves.toBeNull()
	})

	it('throws the server message when the request fails', async () => {
		axios.get.mockRejectedValue({
			response: { data: { message: 'Admin privileges required' } },
		})

		await expect(fetchLastRoundTrip()).rejects.toThrow(
			'Admin privileges required',
		)
	})
})
