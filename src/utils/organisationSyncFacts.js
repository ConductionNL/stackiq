/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The facts of the organisation sync card on the Data tab (board
 * SkSettingsData): the schedule, the last run, the next run and the last
 * run's result, from what `GET /api/sync/status` answers.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-organisation-sync-card-shows-its-schedule-and-last-run-req-fe-312
 */

import axios from '@nextcloud/axios'
import { getLanguage, translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'

/**
 * Read the organisation sync's schedule and last run.
 *
 * @return {Promise<{interval: number, enabled: boolean, lastRun: object|null}>}
 * @throws {Error} With the server's message when the request fails.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-organisation-sync-card-shows-its-schedule-and-last-run-req-fe-312
 */
export async function fetchSyncFacts() {
	try {
		const response = await axios.get(
			generateUrl('/apps/stackiq/api/sync/status'),
		)
		return response.data
	} catch (error) {
		throw new Error(
			error?.response?.data?.message
				|| t('stackiq', 'The synchronisation status could not be read'),
			{ cause: error },
		)
	}
}

/**
 * A server time (`Y-m-d H:i:s`, the server's clock) as a Date.
 *
 * @param {string} value The time.
 * @return {Date|null}
 */
function parseServerTime(value) {
	if (typeof value !== 'string' || value === '') {
		return null
	}
	const date = new Date(value.includes('T') ? value : value.replace(' ', 'T'))
	return Number.isNaN(date.getTime()) ? null : date
}

/**
 * The interval as words: "Every hour", "Every 6 hours".
 *
 * @param {number} seconds The interval.
 * @return {string}
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-organisation-sync-card-shows-its-schedule-and-last-run-req-fe-312
 */
export function scheduleLabel(seconds) {
	const value = Number(seconds) || 0
	if (value <= 0) {
		return t('stackiq', 'Not scheduled')
	}
	if (value === 3600) {
		return t('stackiq', 'Every hour')
	}
	if (value % 3600 === 0) {
		return t('stackiq', 'Every {hours} hours', { hours: value / 3600 })
	}
	return t('stackiq', 'Every {minutes} minutes', {
		minutes: Math.round(value / 60),
	})
}

/**
 * The last run as the board writes it: "30 Nov 2026, 10:00 · 2 minutes · 412 organisations, 1,034 contact persons".
 *
 * @param {object|null} lastRun The last run record.
 * @param {string} [locale] The locale for the time and the numbers.
 * @return {string}
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-organisation-sync-card-shows-its-schedule-and-last-run-req-fe-312
 */
export function lastRunLine(lastRun, locale = getLanguage()) {
	const finished = parseServerTime(lastRun?.finishedAt)
	if (finished === null) {
		return t('stackiq', 'The sync has not run yet.')
	}
	const parts = [
		finished.toLocaleString(locale, { dateStyle: 'medium', timeStyle: 'short' }),
	]
	const started = parseServerTime(lastRun.startedAt)
	if (started !== null && finished >= started) {
		const seconds = Math.round((finished - started) / 1000)
		parts.push(
			seconds < 60
				? t('stackiq', '{seconds} s', { seconds })
				: t('stackiq', '{minutes} min', {
						minutes: Math.round(seconds / 60),
					}),
		)
	}
	if (lastRun.organizationsProcessed !== undefined) {
		parts.push(
			t(
				'stackiq',
				'{organisations} organisations, {contacts} contact persons',
				{
					organisations: Number(
						lastRun.organizationsProcessed || 0,
					).toLocaleString(locale),
					contacts: Number(
						lastRun.contactPersonsProcessed || 0,
					).toLocaleString(locale),
				},
			),
		)
	}
	return parts.join(' · ')
}

/**
 * When the next scheduled run is due: the last run's end plus the interval, or null when it is off or never ran.
 *
 * @param {object} facts What the status answered.
 * @param {string} [locale] The locale for the time.
 * @return {string}
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-organisation-sync-card-shows-its-schedule-and-last-run-req-fe-312
 */
export function nextRunLine(facts, locale = getLanguage()) {
	if (!facts?.enabled) {
		return t('stackiq', 'Off')
	}
	const finished = parseServerTime(facts.lastRun?.finishedAt)
	const interval = Number(facts.interval) || 0
	if (finished === null || interval <= 0) {
		return t('stackiq', 'At the next cron run')
	}
	return new Date(finished.getTime() + interval * 1000).toLocaleString(locale, {
		dateStyle: 'medium',
		timeStyle: 'short',
	})
}

/**
 * The last run's result: "Last run completed: 3 new, 11 updated, 0 errors", or an empty string without a counted run.
 *
 * @param {object|null} lastRun The last run record.
 * @return {string}
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-organisation-sync-card-shows-its-schedule-and-last-run-req-fe-312
 */
export function resultLine(lastRun) {
	if (!lastRun || lastRun.entitiesCreated === undefined) {
		return ''
	}
	return t(
		'stackiq',
		'Last run completed: {created} new, {updated} updated, {errors} errors',
		{
			created: Number(lastRun.entitiesCreated || 0),
			updated: Number(lastRun.entitiesUpdated || 0),
			errors: Number(lastRun.errorCount || 0),
		},
	)
}
