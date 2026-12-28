/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { loadState } from '@nextcloud/initial-state'

/**
 * The end-of-support warning window when the app setting is not set.
 *
 * @type {number}
 */
export const DEFAULT_EOL_WARNING_WINDOW_DAYS = 180

/**
 * The end-of-support warning window, in days, from the app setting.
 *
 * The page carries `stackiq/eol_warning_window_days` as the initial-state key
 * `eol_warning_window_days` (ShellState). A missing, non-numeric or
 * non-positive value falls back to 180 days, the spec's default.
 *
 * @param {(app: string, key: string, fallback: null) => unknown} [read] Reads an initial-state key; `loadState` by default.
 * @return {number} The window in whole days.
 *
 * @spec openspec/specs/application-lifecycle-tracking/spec.md#requirement-end-of-support-is-surfaced-on-applications-in-use
 */
export function eolWarningWindowDays(read = loadState) {
	let value
	try {
		value = read('stackiq', 'eol_warning_window_days', null)
	} catch {
		value = null
	}
	const days = Number.parseInt(value, 10)
	return Number.isFinite(days) && days > 0 ? days : DEFAULT_EOL_WARNING_WINDOW_DAYS
}
