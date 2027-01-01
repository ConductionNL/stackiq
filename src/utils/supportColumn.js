/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * supportColumn.js: the Support column a module catalogue gains while it is
 * filtered on a standard, so each module says verified or claimed.
 *
 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-catalog-can-be-filtered-by-supported-standard
 */

/** The key of the Support column; no module field carries it. */
export const SUPPORT_COLUMN_KEY = '_supportState'

/**
 * The columns with a Support column after them while support states are
 * known, else the columns unchanged.
 *
 * @param {Array<object>} columns The page's own column definitions.
 * @param {object} support The Support column's inputs.
 * @param {Map<string, string>|null} support.states Support state per module uuid.
 * @param {string} support.label The column label, already translated.
 * @return {Array<object>} The columns to draw.
 *
 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-catalog-can-be-filtered-by-supported-standard
 */
export function withSupportColumn(columns, { states, label }) {
	const own = Array.isArray(columns) ? columns : []
	if (!(states instanceof Map)) {
		return own
	}
	return [
		...own.filter((column) => column?.key !== SUPPORT_COLUMN_KEY),
		{
			key: SUPPORT_COLUMN_KEY,
			label,
			widget: 'supportState',
			widgetProps: { states: Object.fromEntries(states) },
		},
	]
}
