/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Client side of the ArchiMate round-trip check: the request to
 * `POST /api/archimate/round-trip-check` and the rows and summary the admin
 * settings page shows from its report.
 *
 * @spec openspec/changes/archive/2026-11-25-architecture-round-trip-check/specs/archimate-round-trip-check/spec.md#requirement-req-art-004-the-admin-settings-page-shall-show-the-round-trip-report
 */

import axios from '@nextcloud/axios'
import { getLanguage, translatePlural as n, translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'

/** Convert the file and generate it back; nothing is written. */
export const MODE_BEFORE_IMPORT = 'before-import'

/** Generate the file back from the stored objects of its model. */
export const MODE_AGAINST_IMPORTED = 'against-imported'

/**
 * The categories of the report, in the order the server reports them.
 *
 * @type {string[]}
 */
export const CATEGORIES = [
	'elements',
	'relationships',
	'views',
	'viewNodes',
	'propertyDefinitions',
	'organizations',
]

/**
 * The translated name of a report category.
 *
 * @param {string} category The category key.
 * @return {string}
 *
 * @spec openspec/changes/archive/2026-11-25-architecture-round-trip-check/specs/archimate-round-trip-check/spec.md#requirement-req-art-004-the-admin-settings-page-shall-show-the-round-trip-report
 */
export function categoryLabel(category) {
	const labels = {
		elements: t('stackiq', 'Elements'),
		relationships: t('stackiq', 'Relationships'),
		views: t('stackiq', 'Views'),
		viewNodes: t('stackiq', 'View nodes'),
		propertyDefinitions: t('stackiq', 'Property definitions'),
		organizations: t('stackiq', 'Organization folders'),
	}
	return labels[category] ?? category
}

/**
 * One row per category: the counts and the examples.
 *
 * @param {object} report The report the server answered.
 * @return {Array<{key: string, label: string, source: number, result: number, missing: number, extra: number, changed: number, examples: Array<object>, lossy: boolean}>}
 *
 * @spec openspec/changes/archive/2026-11-25-architecture-round-trip-check/specs/archimate-round-trip-check/spec.md#requirement-req-art-004-the-admin-settings-page-shall-show-the-round-trip-report
 */
export function roundTripRows(report) {
	const categories = report?.categories ?? {}
	return CATEGORIES.filter((key) => categories[key] !== undefined).map((key) => {
		const category = categories[key]
		const missing = Number(category.missing ?? 0)
		const extra = Number(category.extra ?? 0)
		const changed = Number(category.changed ?? 0)
		return {
			key,
			label: categoryLabel(key),
			source: Number(category.source ?? 0),
			result: Number(category.result ?? 0),
			missing,
			extra,
			changed,
			examples: Array.isArray(category.examples) ? category.examples : [],
			lossy: missing + extra + changed > 0,
		}
	})
}

/**
 * The summary line: "No losses found", the categories with losses, or that the model is not imported.
 *
 * @param {object} report The report the server answered.
 * @return {string}
 *
 * @spec openspec/changes/archive/2026-11-25-architecture-round-trip-check/specs/archimate-round-trip-check/spec.md#requirement-req-art-004-the-admin-settings-page-shall-show-the-round-trip-report
 */
export function roundTripSummary(report) {
	if (report?.imported === false) {
		return t('stackiq', 'This model is not imported.')
	}
	const lossy = roundTripRows(report)
		.filter((row) => row.lossy)
		.map((row) => row.label)
	if (lossy.length === 0) {
		return t('stackiq', 'No losses found')
	}
	return t('stackiq', 'Losses in: {categories}', { categories: lossy.join(', ') })
}

/**
 * Upload a file to the round-trip check and answer its report.
 *
 * @param {File} file The exchange file.
 * @param {string} mode MODE_BEFORE_IMPORT or MODE_AGAINST_IMPORTED.
 * @return {Promise<object>} The report.
 * @throws {Error} With the server's message when the check fails.
 *
 * @spec openspec/changes/archive/2026-11-25-architecture-round-trip-check/specs/archimate-round-trip-check/spec.md#requirement-req-art-004-the-admin-settings-page-shall-show-the-round-trip-report
 */
export async function checkRoundTrip(file, mode) {
	const formData = new FormData()
	formData.append('archiMateFile', file)
	formData.append('mode', mode)
	try {
		const response = await axios.post(
			generateUrl('/apps/stackiq/api/archimate/round-trip-check'),
			formData,
		)
		return response.data
	} catch (error) {
		throw new Error(
			error?.response?.data?.message || t('stackiq', 'The check failed'),
			{ cause: error },
		)
	}
}

/**
 * The report of the last round-trip check, or null when none has run.
 *
 * @return {Promise<object|null>}
 * @throws {Error} With the server's message when the request fails.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/archimate-round-trip-check/spec.md#requirement-req-art-005-the-data-tab-shall-show-the-last-round-trip-check
 */
export async function fetchLastRoundTrip() {
	try {
		const response = await axios.get(
			generateUrl('/apps/stackiq/api/archimate/round-trip-check/last'),
		)
		return response.data?.last ?? null
	} catch (error) {
		throw new Error(
			error?.response?.data?.message
				|| t('stackiq', 'The last check could not be read'),
			{ cause: error },
		)
	}
}

/**
 * The source, missing and unchanged counts of one round-trip category.
 *
 * @param {object|undefined} category The category's `source`, `missing` and `changed` counts.
 * @return {{source: number, missing: number, unchanged: number}}
 */
function roundTripCounts(category) {
	const source = Number(category?.source ?? 0)
	const missing = Number(category?.missing ?? 0)
	const changed = Number(category?.changed ?? 0)
	return {
		source,
		missing,
		unchanged: Math.max(0, source - missing - changed),
	}
}

/**
 * The relationships part of the round-trip line: "all N relationships" when
 * every one came back unchanged, "U of N relationships" otherwise.
 *
 * @param {{source: number, unchanged: number}} relationships The relationship counts.
 * @param {function(number): string} number Formats a count for the locale.
 * @return {string}
 */
function relationshipsPhrase(relationships, number) {
	if (relationships.unchanged === relationships.source) {
		return n(
			'stackiq',
			'the {total} relationship',
			'all {total} relationships',
			relationships.source,
			{ total: number(relationships.source) },
		)
	}
	return n(
		'stackiq',
		'{unchanged} of {total} relationship',
		'{unchanged} of {total} relationships',
		relationships.source,
		{
			unchanged: number(relationships.unchanged),
			total: number(relationships.source),
		},
	)
}

/**
 * The board's round-trip line (SkSettingsData) for the last check:
 * when it ran, how many elements and relationships came back unchanged, and
 * how many elements were lost.
 *
 * @param {object|null} report The last check's report, with `checkedAt`.
 * @param {string} [locale] The locale for the date and the numbers; the user's language by default.
 * @return {string}
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/archimate-round-trip-check/spec.md#requirement-req-art-005-the-data-tab-shall-show-the-last-round-trip-check
 */
export function roundTripLine(report, locale = getLanguage()) {
	if (!report?.checkedAt) {
		return t('stackiq', 'No round-trip check has run yet.')
	}
	const date = new Date(report.checkedAt).toLocaleDateString(locale, {
		day: 'numeric',
		month: 'short',
		year: 'numeric',
	})
	if (report.imported === false) {
		return t(
			'stackiq',
			'Round-trip check of {date}: the model was not imported.',
			{ date },
		)
	}
	const number = (value) => Number(value).toLocaleString(locale)
	const elements = roundTripCounts(report.categories?.elements)
	const relationshipPart = relationshipsPhrase(
		roundTripCounts(report.categories?.relationships),
		number,
	)
	let line = n(
		'stackiq',
		'Round-trip check of {date}: {unchanged} of {total} element and {relationships} came back unchanged.',
		'Round-trip check of {date}: {unchanged} of {total} elements and {relationships} came back unchanged.',
		elements.source,
		{
			date,
			unchanged: number(elements.unchanged),
			total: number(elements.source),
			relationships: relationshipPart,
		},
	)
	if (elements.missing > 0) {
		line +=
			' '
			+ n(
				'stackiq',
				'%n element was lost.',
				'%n elements were lost.',
				elements.missing,
			)
	}
	return line
}
