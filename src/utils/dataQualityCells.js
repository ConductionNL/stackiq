// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Cell formatters of the Data quality page's table of least complete entries
// (board SkDataQuality). Pure functions: (value, row) => text.

import { translate as t } from '@nextcloud/l10n'

/**
 * A completeness fraction as a whole percentage.
 *
 * @param {number|null|undefined} value A fraction between 0 and 1.
 * @return {string} The percentage, for example `80%`.
 * @spec openspec/changes/declarative-pages-report-data-quality/specs/catalogue-data-quality/spec.md
 */
export function completenessPercent(value) {
	return Math.round((Number(value) || 0) * 100) + '%'
}

/**
 * The missing fields of an entry, joined, or a word for none.
 *
 * @param {Array<string>|null|undefined} value The titles of the missing fields.
 * @return {string} The fields separated by commas, or "Nothing".
 * @spec openspec/changes/declarative-pages-report-data-quality/specs/catalogue-data-quality/spec.md
 */
export function missingFieldList(value) {
	return Array.isArray(value) && value.length > 0
		? value.join(', ')
		: t('stackiq', 'Nothing')
}

/**
 * The date an entry was last confirmed, in the reader's locale.
 *
 * @param {string|null|undefined} value An ISO date.
 * @return {string} The date, "Never" when there is none, the value as given when it is no date.
 * @spec openspec/changes/declarative-pages-report-data-quality/specs/catalogue-data-quality/spec.md
 */
export function confirmedDate(value) {
	if (!value) {
		return t('stackiq', 'Never')
	}
	const date = new Date(value)
	return Number.isNaN(date.getTime()) ? String(value) : date.toLocaleDateString()
}
