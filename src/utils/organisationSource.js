/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Pointing the organisation pages at OpenRegister's shared organisation.
 *
 * The manifest names this app's register and its `organization` schema on the
 * Organisations index, the organisation page, the Dashboard's organisation
 * count and every organisation lookup in a column. Once organisations are
 * OpenRegister's shared organisation (a fresh install, or a migrated one after
 * `prune-retired`), that pair finds nothing: they are served by the
 * `directory` register under `nc-organisation`. The page then hands the two
 * ids as the `organisation_source` initial state, and this points the pages
 * at them. While organisations are local the state is absent and the manifest
 * is left exactly as it is.
 *
 * The shared organisation carries the identity facet only (name, OIN, KvK,
 * type, registration status and the rest of OpenRegister's projection); the
 * catalogue facts (status, publication dates, registeredBy) live on the
 * organisation's `catalogOrganization` profile in this app's register. So on
 * the shared organisation the index drops its filter on `status` (a filter
 * on a field the projection does not carry matches nothing, and the
 * projection already leaves merged-away organisations out), and the
 * organisation page shows the identity facet with the profile beside it.
 *
 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
 */

import { loadState } from '@nextcloud/initial-state'

/** The schema slug the manifest names organisations by. */
export const ORGANISATION_SCHEMA = 'organization'

/** The profile schema carrying an organisation's catalogue facts (register.d/stackiq-uses-the-shared-organisation.json). */
export const PROFILE_SCHEMA = 'catalogOrganization'

/** What the shared organisation carries that the index shows. */
export const SHARED_INDEX_COLUMNS = ['name', 'type', 'registrationStatus', 'kvk']

/** What the shared organisation carries that the organisation page shows. */
export const SHARED_DETAIL_FIELDS = [
	'name',
	'description',
	'type',
	'registrationStatus',
	'oin',
	'kvk',
]

/** The profile's catalogue facts the organisation page shows beside the identity. */
export const PROFILE_COLUMNS = [
	{ key: 'status', label: 'Status' },
	{ key: 'registeredBy', label: 'Registered by' },
	{ key: 'publicationDate', label: 'Publication date' },
	{ key: 'depublicationDate', label: 'Depublication date' },
]

/**
 * The shared organisation's register and schema ids from the page, or null.
 *
 * @return {{register: number, schema: number}|null} The ids, or null while organisations are local.
 */
export function readOrganisationSource() {
	try {
		return normaliseSource(loadState('stackiq', 'organisation_source', null))
	} catch {
		return null
	}
}

/**
 * The source when it names both ids, else null.
 *
 * @param {object|null|undefined} source The candidate.
 * @return {{register: number, schema: number}|null} The source, or null.
 */
function normaliseSource(source) {
	if (source && source.register && source.schema) {
		return { register: source.register, schema: source.schema }
	}
	return null
}

/**
 * Whether a value is a plain object.
 *
 * @param {unknown} value The value.
 * @return {boolean} True for a plain object.
 */
function isPlainObject(value) {
	return value !== null && typeof value === 'object' && !Array.isArray(value)
}

/**
 * Point every `{register, schema: 'organization'}` pair at the shared organisation, in place.
 *
 * That covers a page's config, a stat widget's source and an organisation
 * lookup's widget props alike: each names the pair the same way.
 *
 * @param {unknown} node A part of the manifest.
 * @param {{register: number, schema: number}} source The shared organisation.
 * @return {void}
 */
function pointPairs(node, source) {
	if (Array.isArray(node)) {
		node.forEach((child) => pointPairs(child, source))
		return
	}
	if (!isPlainObject(node)) {
		return
	}
	if (node.schema === ORGANISATION_SCHEMA && 'register' in node) {
		node.register = source.register
		node.schema = source.schema
	}
	Object.values(node).forEach((child) => pointPairs(child, source))
}

/**
 * The index on the shared organisation: no filter on `status`, and the columns the projection carries.
 *
 * @param {object} config The Organisations page config.
 * @return {void}
 */
function pointIndex(config) {
	if (isPlainObject(config.filter)) {
		delete config.filter.status
		if (Object.keys(config.filter).length === 0) {
			delete config.filter
		}
	}
	config.columns = [...SHARED_INDEX_COLUMNS]
}

/**
 * The organisation page on the shared organisation: the identity facet, with the profile beside it.
 *
 * @param {object} config The organisation page config.
 * @param {string|number} catalogueRegister The register the profile lives in.
 * @return {void}
 */
function pointDetail(config, catalogueRegister) {
	const widgets = Array.isArray(config.widgets) ? config.widgets : []
	const data = widgets.find((widget) => widget?.id === 'org-data')
	if (data && isPlainObject(data.content)) {
		data.content.include = [...SHARED_DETAIL_FIELDS]
		delete data.content.overrides
	}
	if (
		!catalogueRegister
		|| widgets.some((widget) => widget?.id === 'org-profile')
	) {
		return
	}
	widgets.push({
		id: 'org-profile',
		type: 'object-list',
		title: 'Organisation profile',
		icon: 'OfficeBuildingOutline',
		content: {
			register: catalogueRegister,
			schema: PROFILE_SCHEMA,
			filter: { organization: '@objectId' },
			columns: PROFILE_COLUMNS.map((column) => ({ ...column })),
			limit: 1,
			allowCreate: false,
			emptyText: 'No organisation profile yet',
		},
	})
	config.widgets = widgets
	if (Array.isArray(config.layout)) {
		const bottom = config.layout.reduce(
			(max, item) => Math.max(max, (item.gridY ?? 0) + (item.gridHeight ?? 0)),
			0,
		)
		config.layout.push({
			id: 'org-profile',
			widgetId: 'org-profile',
			gridX: 0,
			gridY: bottom,
			gridWidth: 12,
			gridHeight: 3,
		})
	}
}

/**
 * The manifest with its organisation pages pointed at the shared organisation.
 *
 * Returns the manifest itself, untouched, while organisations are local (no
 * source); otherwise a copy, so the bundled manifest stays as it is.
 *
 * @param {object} manifest The resolved manifest (sentinels already replaced).
 * @param {{register: number, schema: number}|null} source The shared organisation, or null.
 * @return {object} The manifest to mount.
 */
export function pointOrganisationPages(manifest, source) {
	const shared = normaliseSource(source)
	if (!shared || !isPlainObject(manifest) || !Array.isArray(manifest.pages)) {
		return manifest
	}

	const pointed = JSON.parse(JSON.stringify(manifest))
	const pages = pointed.pages
	const index = pages.find(
		(page) =>
			page?.id === 'Organisaties'
			&& page?.config?.schema === ORGANISATION_SCHEMA,
	)
	const detail = pages.find(
		(page) =>
			page?.id === 'OrganisatieDetail'
			&& page?.config?.schema === ORGANISATION_SCHEMA,
	)
	const catalogueRegister = detail?.config?.register

	pointPairs(pointed, shared)
	if (index) {
		pointIndex(index.config)
	}
	if (detail) {
		pointDetail(detail.config, catalogueRegister)
	}

	return pointed
}
