// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The Exchange tab's Integrations card (board SkSettingsExchange):
 * stackiq's outside connections as integriq last worked them out, each with
 * the line under its name and a three-tone status chip.
 *
 * The rows are integriq's `app_connection` objects for app `stackiq`, read
 * through OpenRegister's generic objects API, the same rows the Integrations
 * page lists (REQ-STACKIQ-CONN-003).
 *
 * Pure: the translator is passed in, so the module runs under vitest's node
 * environment with nothing mocked.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */

/** OpenRegister's objects path for integriq's connection rows. */
export const APP_CONNECTIONS_PATH =
	'/apps/openregister/api/objects/integriq/app_connection'

/**
 * Integriq's Check all route: probes one app's linked connections now.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-check-all-probes-stackiqs-connections-now-req-fe-313
 */
export const CHECK_ALL_PATH = '/apps/integriq/api/connections/probe'

/** The Integrations page of this app, preset to stackiq's own rows. */
export const INTEGRATIONS_PAGE_PATH =
	'/apps/stackiq/settings/integrations?app=stackiq'

/**
 * The board's three chip tones over integriq's seven statuses: works
 * (configured, simulated), needs attention (limited, unconfigured), and does
 * not work (error, unavailable). A switched-off connection reads off.
 */
const TONES = {
	configured: 'ok',
	simulated: 'ok',
	limited: 'warning',
	unconfigured: 'warning',
	error: 'error',
	unavailable: 'error',
	disabled: 'off',
}

/**
 * The chip tone of a status.
 *
 * @param {string|null|undefined} status An app_connection status.
 * @return {'ok'|'warning'|'error'|'off'} The tone; an unknown status reads as needing attention.
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */
export function statusTone(status) {
	return Object.hasOwn(TONES, status) ? TONES[status] : 'warning'
}

/**
 * The chip's words for a tone.
 *
 * @param {string} tone A tone from statusTone.
 * @param {function(string): string} t Translates a stackiq string.
 * @return {string} The label.
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */
export function toneLabel(tone, t) {
	const labels = {
		ok: t('Works'),
		warning: t('Needs attention'),
		error: t('Does not work'),
		off: t('Off'),
	}
	return labels[tone] || labels.warning
}

/**
 * The rows of an objects API answer, in their declared order.
 *
 * @param {object|Array|null} data The answer body.
 * @return {object[]} The app_connection rows for stackiq.
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */
export function connectionRows(data) {
	const rows = Array.isArray(data)
		? data
		: Array.isArray(data?.results)
			? data.results
			: []
	return rows
		.filter((row) => row && row.app === 'stackiq')
		.slice()
		.sort((a, b) => (Number(a.order) || 0) - (Number(b.order) || 0))
}

/**
 * The line under a connection's name: why it has its status (or what it is
 * for when integriq gave no reason), and when that was last checked.
 *
 * @param {object} row An app_connection row.
 * @param {function(string, object=): string} t Translates a stackiq string with placeholders.
 * @param {function(string): string} [formatDate] Formats an ISO moment.
 * @return {string} The line.
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */
export function connectionLine(
	row,
	t,
	formatDate = (iso) => new Date(iso).toLocaleString(),
) {
	const what = row.statusMessage || row.description || ''
	const checked = row.checkedAt
		? t('last checked {date}', { date: formatDate(row.checkedAt) })
		: t('not checked yet')
	return what ? what + ' · ' + checked : checked
}
