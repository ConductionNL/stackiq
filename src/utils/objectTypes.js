/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Registering an object type with the object store before a widget fetches
 * objects of it. A widget opened straight from a link can mount before the
 * app has registered the types it needs.
 *
 * @spec openspec/specs/application-value-assessment/spec.md#requirement-req-ava-002-the-usage-page-shows-the-risk-signals-next-to-the-risk-score
 */

import { loadState } from '@nextcloud/initial-state'
import { objectStore } from '../store/store.js'

/**
 * Whether a type still has to be registered with the store.
 *
 * @param {string} type The schema slug.
 * @return {boolean} True when the store can register types and does not know this one.
 */
function needsObjectType(type) {
	return (
		typeof objectStore.registerObjectType === 'function'
		&& !objectStore.objectTypeRegistry?.[type]
	)
}

/**
 * Register a type from its schema configuration when that names both ids.
 *
 * @param {string} type The schema slug.
 * @param {object|null|undefined} config The type's schema configuration.
 * @return {boolean} True when the type was registered.
 */
function registerFromSchemaConfig(type, config) {
	if (config?.register && config?.schema) {
		objectStore.registerObjectType(type, config.schema, config.register)
		return true
	}
	return false
}

/**
 * The schema configuration of a type, or null when reading it fails.
 *
 * @param {string} type The schema slug.
 * @return {object|null|undefined} The configuration.
 */
function schemaConfigOrNull(type) {
	try {
		return objectStore.getSchemaConfig?.(type)
	} catch {
		return null
	}
}

/**
 * Register a type by its slug in the voorzieningen register.
 *
 * OpenRegister accepts the schema slug where it takes an id, so a type the
 * settings do not map still resolves in the voorzieningen register.
 *
 * @param {string} type The schema slug.
 * @return {void}
 */
function registerInVoorzieningen(type) {
	const voorzieningen =
		objectStore.settings?.voorzieningen
		|| objectStore.settings?.voorzieningenConfig
		|| {}
	if (voorzieningen.register) {
		objectStore.registerObjectType(type, type, voorzieningen.register)
	}
}

/**
 * Register a type from the catalogue register the page provides (the
 * `catalogue` initial state: the stackiq register and its schemas), by its
 * slug. That is the registration the settings load makes for every schema of
 * the register (initializeVoorzieningenObjectTypes), without the read.
 *
 * @param {string} type The schema slug.
 * @return {boolean} True when the type was registered.
 * @spec openspec/specs/fe-shell-navigation/spec.md
 */
function registerFromCatalogue(type) {
	const catalogue = loadState('stackiq', 'catalogue', null)
	const schema = Array.isArray(catalogue?.schemas)
		? catalogue.schemas.find((candidate) => candidate?.slug === type)
		: null
	if (catalogue?.id && schema?.id) {
		objectStore.registerObjectType(type, schema.id, catalogue.id)
		return true
	}
	return false
}

/**
 * Load the app settings once when the store has none yet. A page opened
 * straight from a link has not loaded them, and registering a type by slug
 * reads the register from them.
 *
 * @return {Promise<void>} Resolves once the settings are there.
 * @spec openspec/specs/business-process-mapping/spec.md#requirement-req-bpm-004-the-process-page-shall-show-the-steps-as-a-read-only-flow
 */
export async function ensureSettingsLoaded() {
	if (!objectStore.settings && typeof objectStore.fetchSettings === 'function') {
		await objectStore.fetchSettings()
	}
}

/**
 * Register a type from the settings when the store does not know it yet,
 * loading the settings first when no page has loaded them.
 *
 * A detail page opened straight from a link has no settings yet, and the
 * store's getSchemaConfig() throws "Settings not loaded" then: the panels that
 * called this put up "could not be loaded" instead of their rows. A lookup that
 * still fails counts as no configuration, as in ensureObjectTypeOrSlug().
 *
 * @param {string} type The schema slug.
 * @return {Promise<void>} Resolves once the type is registered, or known not to be.
 * @spec openspec/specs/application-page/spec.md#requirement-req-apg-003-the-application-page-lists-the-contracts-behind-the-application
 */
export async function ensureObjectType(type) {
	if (!needsObjectType(type)) {
		return
	}
	// Before any settings read, the page's catalogue registers the type the
	// way that read would.
	if (!objectStore.settings && registerFromCatalogue(type)) {
		return
	}
	if (!objectStore.settings && typeof objectStore.fetchSettings === 'function') {
		await objectStore.fetchSettings()
	}
	registerFromSchemaConfig(type, schemaConfigOrNull(type))
}

/**
 * Register a type from the settings, or else by its slug in the
 * voorzieningen register, when the store does not know it yet. A failing
 * settings lookup counts as no configuration.
 *
 * @param {string} type The schema slug.
 * @return {void}
 */
export function ensureObjectTypeOrSlug(type) {
	if (
		!needsObjectType(type)
		|| registerFromSchemaConfig(type, schemaConfigOrNull(type))
	) {
		return
	}
	registerInVoorzieningen(type)
}

/**
 * Register a type for a single read, loading what that needs first: the
 * page's catalogue or the settings (ensureObjectType), then the slug in the
 * voorzieningen register (ensureObjectTypeOrSlug) when neither names it.
 *
 * A cell or card on a page that loaded no settings (a participant's
 * Applications in use) registered nothing with ensureObjectTypeOrSlug alone,
 * so its fetchObject sent no request and the uuid stayed on screen.
 *
 * @param {string} type The schema slug.
 * @return {Promise<void>} Resolves once the type is registered, or known not to be.
 * @spec openspec/specs/deelnames-gebruik/spec.md#requirement-a-participant-reads-the-usages-shared-with-it-and-their-connections-req-dlg-010
 */
export async function ensureObjectTypeForRead(type) {
	try {
		await ensureObjectType(type)
	} catch {
		// A settings read that fails leaves the slug fallback below.
	}
	ensureObjectTypeOrSlug(type)
}

/**
 * Register a type (by settings or by slug) and fetch its collection, at most
 * 1000 objects. A page opened straight from a link has no collection loaded.
 *
 * @param {string} type The schema slug.
 * @return {Promise<void>} Resolves once fetched.
 * @spec openspec/changes/archive/2026-11-25-landscape-completeness-score/specs/catalogue-data-quality/spec.md#requirement-req-cdq-003-a-data-quality-page-shows-how-complete-and-current-an-organisation-s-register-is
 */
export async function loadObjectTypeCollection(type) {
	if (!objectStore.settings && typeof objectStore.fetchSettings === 'function') {
		await objectStore.fetchSettings()
	}
	ensureObjectTypeOrSlug(type)
	if (typeof objectStore.fetchCollection === 'function') {
		await objectStore.fetchCollection(type, { _limit: 1000 })
	}
}
