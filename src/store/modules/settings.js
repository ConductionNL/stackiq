/*!
 * SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { showError, showSuccess } from '@nextcloud/dialogs'
import { defineStore } from 'pinia'

/**
 * How long a read started for the settings page stays shared once its answer
 * is in, in ms: long enough for the sections the page mounts at once to take
 * it, short enough that a reload after anything a person does asks the
 * server again. While the read is on its way it is always shared.
 */
const SHARE_MS = 1000

/**
 * GET answers started for the settings page, by URL and options, with the
 * time the answer came in (null while on its way). Every `fetchJson` with the
 * same URL and options while it is shared gets its own copy of the answer
 * instead of a new request.
 *
 * @type {Map<string, {answer: Promise<object>, settledAt: (number|null)}>}
 */
const shared = new Map()

/**
 * Whether a kept read is still shared: on its way, or in for less than SHARE_MS.
 *
 * @param {{settledAt: (number|null)}|undefined} kept The kept read.
 * @return {boolean}
 * @spec openspec/specs/fe-stores/spec.md
 */
function stillShared(kept) {
	return (
		kept !== undefined
		&& (kept.settledAt === null || Date.now() - kept.settledAt < SHARE_MS)
	)
}

/**
 * Send a write, and forget every shared read first, so what is read after it
 * comes from the server.
 *
 * @param {string} url The URL.
 * @param {object} options The fetch options.
 * @return {Promise<Response>} The fetch answer.
 * @spec openspec/specs/fe-stores/spec.md
 */
function sendWrite(url, options) {
	shared.clear()
	return fetch(url, options)
}

/**
 * The key a read is shared under: its URL and its options.
 *
 * @param {string} url The URL.
 * @param {object} [options] The fetch options.
 * @return {string} The key.
 * @spec openspec/specs/fe-stores/spec.md
 */
function shareKey(url, options) {
	return url + ' ' + JSON.stringify(options ?? null)
}

/**
 * Forget every shared read, so the next read asks the server.
 *
 * @return {void}
 * @spec openspec/specs/fe-stores/spec.md
 */
export function forgetSharedReads() {
	shared.clear()
}

/** The header the general and sync config reads send. */
const AJAX = Object.freeze({
	headers: Object.freeze({ 'X-Requested-With': 'XMLHttpRequest' }),
})

/**
 * Ask the server and parse the JSON answer.
 *
 * @param {string} url The URL.
 * @param {object} [options] The fetch options.
 * @return {Promise<object>} The parsed answer.
 * @throws {Error} `HTTP <status>: <statusText>` when the answer is not ok.
 * @spec openspec/specs/fe-stores/spec.md
 */
async function readJson(url, options) {
	const response = await fetch(url, options)
	if (!response.ok) {
		throw new Error(`HTTP ${response.status}: ${response.statusText}`)
	}
	return response.json()
}

/**
 * Fetch a URL and parse the JSON answer. A read the settings page started
 * moments ago (shareJson) is handed out as a copy instead of asked again; a
 * write (here or through sendWrite) forgets every shared read.
 *
 * @param {string} url The URL.
 * @param {object} [options] The fetch options.
 * @return {Promise<object>} The parsed answer.
 * @throws {Error} `HTTP <status>: <statusText>` when the answer is not ok.
 * @spec openspec/specs/fe-stores/spec.md
 */
async function fetchJson(url, options) {
	if (options?.method && options.method.toUpperCase() !== 'GET') {
		shared.clear()
		return readJson(url, options)
	}
	const kept = shared.get(shareKey(url, options))
	if (stillShared(kept)) {
		return structuredClone(await kept.answer)
	}
	return readJson(url, options)
}

/**
 * The reads the settings page makes once the basic settings are in.
 */
const SETTINGS_URL = '/index.php/apps/stackiq/api/settings'

const FOCUSED_SETTINGS_READS = Object.freeze([
	['/index.php/apps/stackiq/api/settings/version'],
	['/index.php/apps/stackiq/api/archimate/status'],
	['/index.php/apps/stackiq/api/objects/counts'],
	['/index.php/apps/stackiq/api/email/config'],
	['/index.php/apps/stackiq/api/user-groups/config'],
	['/index.php/apps/stackiq/api/amef/config'],
	['/index.php/apps/stackiq/api/voorzieningen/config'],
	['/index.php/apps/stackiq/api/settings/general/config', AJAX],
	['/index.php/apps/stackiq/api/settings/sync/config', AJAX],
])

/**
 * Start GETs now and share them (stillShared), so every section of the
 * settings page that reads them finds the answer on its way instead of
 * waiting a full round trip after an earlier read, and a read two sections
 * make goes out once. A failed answer is shared as the rejection it is.
 *
 * @param {Array<[string, object]>} reads The reads to start: URL and, optionally, fetch options.
 * @return {void}
 * @spec openspec/specs/fe-stores/spec.md
 */
function shareJson(reads) {
	for (const [url, options] of reads) {
		const key = shareKey(url, options)
		if (stillShared(shared.get(key))) {
			continue
		}
		const kept = { answer: readJson(url, options), settledAt: null }
		// Shared with its readers; a rejection is handled there, not here.
		kept.answer
			.catch(() => {})
			.finally(() => {
				kept.settledAt = Date.now()
			})
		shared.set(key, kept)
	}
}

/**
 * What an email test says: on success, on a refusal (before the reason), in
 * the console and on a failed request (before the error).
 */
const EMAIL_TEST_TEXTS = Object.freeze({
	connection: Object.freeze({
		ok: 'Email connection test successful',
		refused: 'Email connection test failed: ',
		logged: 'Connection test failed:',
		failed: 'Connection test failed: ',
	}),
	send: Object.freeze({
		ok: 'Test email sent successfully',
		refused: 'Failed to send test email: ',
		logged: 'Failed to send test email:',
		failed: 'Failed to send test email: ',
	}),
})

/**
 * Ask the email endpoint for a test and show its outcome.
 *
 * @param {object} body The test request: its type, settings and, to send, the address.
 * @param {object} texts What the test says (EMAIL_TEST_TEXTS).
 * @return {Promise<object>} The result, or `{success: false, message}` when the request failed.
 */
async function runEmailTest(body, texts) {
	try {
		const result = await fetchJson('/index.php/apps/stackiq/api/email/test', {
			method: 'POST',
			headers: {
				requesttoken: OC.requestToken,
				'Content-Type': 'application/json',
				'X-Requested-With': 'XMLHttpRequest',
			},
			body: JSON.stringify(body),
		})

		if (result.success) {
			showSuccess(texts.ok)
		} else {
			showError(texts.refused + (result.message || 'Unknown error'))
		}

		return result
	} catch (error) {
		console.error(texts.logged, error)
		const errorResult = {
			success: false,
			message: texts.failed + error.message,
		}
		showError(errorResult.message)
		return errorResult
	}
}

/**
 * The schema choices a configuration holds, AMEF first, then voorzieningen.
 *
 * @type {Array<string>}
 */
const CONFIGURATION_KEYS = [
	'amef_element_schema',
	'amef_organization_schema',
	'amef_relation_schema',
	'amef_view_schema',
	'amef_model_schema',
	'amef_property_definition_schema',
	'voorzieningen_sector_schema',
	'voorzieningen_suite_schema',
	'voorzieningen_dienst_schema',
	'voorzieningen_kwetsbaarheid_schema',
	'voorzieningen_contactpersoon_schema',
	'voorzieningen_organisatie_schema',
	'voorzieningen_gebruik_schema',
	'voorzieningen_contract_schema',
	'voorzieningen_koppeling_schema',
	'voorzieningen_beoordeeling_schema',
	'voorzieningen_module_schema',
	'voorzieningen_compliancy_schema',
	'voorzieningen_moduleVersie_schema',
]

/**
 * Start the focused settings reads in parallel and, once they are all in, map
 * the register and schema selections from their configs. Not awaited by the
 * caller; a failed read is logged.
 *
 * @param {object} store The settings store.
 * @return {Promise<void>}
 */
function loadFocusedSettings(store) {
	return Promise.all([
		store.loadVersionInfo(),
		store.loadArchiMateStatus(),
		store.loadObjectCounts(),
		store.loadEmailConfig(),
		store.loadUserGroupsConfig(),
		store.loadAmefConfig(),
		store.loadVoorzieningenConfig(),
		store.loadGeneralConfig(),
		store.loadSyncConfig(),
	])
		.then(() => {
			store.populateRegisterSelectionsFromFocused()
			store.populateSchemaSelectionsFromFocused()
		})
		.catch((error) => {
			console.error('Some focused endpoints failed to load:', error)
		})
}

/**
 * A fresh configuration with no schema chosen for any object type.
 *
 * @return {object} Schema selection per configuration key.
 * @spec openspec/specs/fe-stores/spec.md
 */
function emptyConfiguration() {
	return Object.fromEntries(
		CONFIGURATION_KEYS.map((key) => [key, { schema: null }]),
	)
}

/**
 * The configuration entries for the voorzieningen schemas, each with the raw
 * config key that holds its schema id.
 *
 * @type {Array<[string, Array<string>]>}
 */
const VOORZIENINGEN_SCHEMA_KEYS = [
	['voorzieningen_sector_schema', ['sector_schema']],
	['voorzieningen_suite_schema', ['suite_schema']],
	['voorzieningen_dienst_schema', ['dienst_schema']],
	['voorzieningen_kwetsbaarheid_schema', ['kwetsbaarheid_schema']],
	['voorzieningen_contactpersoon_schema', ['contactpersoon_schema']],
	['voorzieningen_organisatie_schema', ['organisatie_schema']],
	['voorzieningen_gebruik_schema', ['gebruik_schema']],
	['voorzieningen_contract_schema', ['contract_schema']],
	['voorzieningen_koppeling_schema', ['koppeling_schema']],
	['voorzieningen_beoordeeling_schema', ['beoordeeling_schema']],
	['voorzieningen_module_schema', ['module_schema']],
	['voorzieningen_compliancy_schema', ['compliancy_schema']],
	['voorzieningen_moduleVersie_schema', ['moduleVersie_schema']],
]

/**
 * The configuration entries for the AMEF schemas, each with the raw config
 * keys that can hold its schema id, the first set one winning.
 *
 * @type {Array<[string, Array<string>]>}
 */
const AMEF_SCHEMA_KEYS = [
	['amef_organization_schema', ['organization_schema', 'organizations_schema']],
	['amef_element_schema', ['element_schema', 'elements_schema']],
	['amef_relation_schema', ['relation_schema', 'relationships_schema']],
	['amef_view_schema', ['view_schema', 'views_schema']],
	['amef_model_schema', ['model_schema', 'models_schema']],
	[
		'amef_property_definition_schema',
		[
			'property_definition_schema',
			'property-definition_schema',
			'property_definitions_schema',
		],
	],
]

/**
 * The option for a schema id, or null when there is none.
 *
 * @param {string|number} schemaId The schema id
 * @param {Array|null} options The schema options
 * @return {object|null} The option
 */
function findSchemaOption(schemaId, options) {
	if (!schemaId || !options || !Array.isArray(options)) return null
	const id = schemaId.toString()
	return options.find((o) => o && o.value && o.value.toString() === id) || null
}

/**
 * The first set value among the given keys of a raw config.
 *
 * @param {object} config The raw config
 * @param {Array<string>} keys The keys, in order of preference
 * @return {string|number|undefined} The value, or undefined when none is set
 */
function firstSetValue(config, keys) {
	const key = keys.find((candidate) => config[candidate])
	return key === undefined ? undefined : config[key]
}

/**
 * Select the configured schema of each configuration entry, where the raw
 * config names one the options offer.
 *
 * @param {object} store The settings store
 * @param {{config: object, optionsGetter: string, keys: Array}} selection The raw config, the store getter with the schema options and the entries
 */
function applySchemaSelections(store, selection) {
	for (const [uiKey, configKeys] of selection.keys) {
		const schemaId = firstSetValue(selection.config, configKeys)
		if (!schemaId) continue
		const option = findSchemaOption(schemaId, store[selection.optionsGetter])
		if (option) store.configuration[uiKey].schema = option
	}
}

/**
 * The store's loading and busy flags, all false in a fresh state.
 *
 * @type {Array<string>}
 */
const IDLE_FLAGS = [
	'loading',
	'saving',
	'importing',
	'exporting',
	'loadingVersionInfo',
	'loadingGeneralSettings',
	'loadingSyncSettings',
	'loadingStatistics',
	'loadingOpenRegisterConfig',
	'loadingRegisters',
	'loadingVoorzieningenSchemas',
	'loadingAmefSchemas',
	'loadingUserGroups',
	'loadingEmailConfig',
	'loadingArchiMateStatus',
	'loadingObjectCounts',
	'loadingMainSettings',
]

/**
 * Every loading and busy flag, set to false.
 *
 * @return {object} The flags by name.
 */
function idleFlags() {
	return Object.fromEntries(IDLE_FLAGS.map((flag) => [flag, false]))
}

/**
 * The email settings of a fresh state, before the email config is loaded.
 *
 * @type {object}
 */
const DEFAULT_EMAIL_SETTINGS = Object.freeze({
	enabled: false,
	senderEmail: '',
	senderName: '',
	testReceiverOverride: '',
	portalSignInPortal: '',
	organizationRegistrationEnabled: true,
	organizationActivationEnabled: true,
	userCreationEnabled: true,
	userPasswordEnabled: true,
	transportType: 'smtp',
	smtpHost: 'localhost',
	smtpPort: 587,
	smtpEncryption: 'tls',
	smtpUsername: '',
	smtpPassword: '',
	sendgridApiKey: '',
	mailgunApiKey: '',
	mailgunDomain: '',
	postmarkApiKey: '',
	sesAccessKey: '',
	sesSecretKey: '',
	sesRegion: 'us-east-1',
	mailjetApiKey: '',
	mailjetSecretKey: '',
})

/**
 * A fresh state's settings answer, version and register and schema choices.
 *
 * @return {object} The state fields.
 */
function registerSelectionState() {
	return {
		settings: { availableRegisters: [] },
		versionInfo: {},
		voorzieningenRegister: null,
		amefRegister: null,
		voorzieningenSchemas: [],
		amefSchemas: [],
		configuration: emptyConfiguration(),
	}
}

/**
 * A fresh state's ArchiMate import and export status and polling.
 *
 * @return {object} The state fields.
 */
function archiMateRunState() {
	return {
		archimateStatus: { import: {}, export: {} },
		isImportRunning: false,
		isExportRunning: false,
		statusPollingInterval: null,
		// Prevents concurrent status polls
		isStatusPolling: false,
	}
}

/**
 * A fresh state's ArchiMate import and export options and chosen file.
 *
 * @return {object} The state fields.
 */
function archiMateOptions() {
	return {
		importOptions: { updateExisting: true, deleteOrphaned: false },
		exportOptions: { includeViews: true, includeRelationships: true },
		selectedFile: null,
	}
}

/**
 * A fresh state's user group lists and email settings.
 *
 * @return {object} The state fields.
 */
function userSettingsState() {
	return {
		genericUserGroups: [],
		organizationAdminGroups: [],
		superUserGroups: [],
		roleMapping: {},
		organisationTypeRoles: {},
		accessReviewIntervalDays: null,
		emailSettings: { ...DEFAULT_EMAIL_SETTINGS },
	}
}

/**
 * The object counts the settings page lists for the voorzieningen register,
 * with the type name each row shows.
 *
 * @type {{register: string, labels: object}}
 */
const VOORZIENINGEN_STATISTICS = {
	register: 'Voorzieningen',
	labels: {
		totalOrganisatieObjects: 'Organisatie',
		totalContactpersoonObjects: 'Contactpersoon',
		totalVoorzieningObjects: 'Voorziening',
		totalVoorzieningAanbodObjects: 'Voorziening Aanbod',
		totalVoorzieningVersieObjects: 'Voorziening Versie',
		totalKwetsbaarheidObjects: 'Kwetsbaarheid',
		totalContractObjects: 'Contract',
		totalStandaardObjects: 'Standaard',
		totalReviewObjects: 'Review',
		totalKoppelingObjects: 'Koppeling',
		totalBeoordeelingObjects: 'Beoordeeling',
		totalVoorzieningModuleObjects: 'Voorziening Module',
		totalVerklaringObjects: 'Verklaring',
		totalKoppelingGebruikObjects: 'Koppeling Gebruik',
		totalCompliancyObjects: 'Compliancy',
		totalModuleGebruikObjects: 'Module Gebruik',
		totalModuleVersieObjects: 'Module Versie',
		totalSectorObjects: 'Sector',
	},
}

/**
 * The object counts the settings page lists for the AMEF register, with the
 * type name each row shows.
 *
 * @type {{register: string, labels: object}}
 */
const AMEF_STATISTICS = {
	register: 'AMEF',
	labels: {
		totalElementObjects: 'Elements',
		totalOrganizationObjects: 'Organizations',
		totalRelationshipsObjects: 'Relationships',
		totalViewObjects: 'Views',
		totalModelObjects: 'Models',
		totalPropertyObjects: 'Properties',
	},
}

/**
 * The statistics rows of one register: none when it is not configured, else
 * one row per listed count, zero when the count is missing.
 *
 * @param {{configured: boolean, object_counts: object}} statistics The register's statistics.
 * @param {{register: string, labels: object}} listing The register name and the listed counts.
 * @return {Array<object>} The rows.
 */
function statisticsRows(statistics, listing) {
	if (!statistics.configured) return []
	return Object.entries(listing.labels).map(([countKey, label]) => ({
		register: listing.register,
		type: label,
		count: statistics.object_counts[countKey] || 0,
		configured: true,
	}))
}

/**
 * Fresh, unconfigured object statistics for both registers.
 *
 * @return {object} The statistics.
 * @spec openspec/specs/fe-stores/spec.md
 */
function emptyStatistics() {
	const empty = () => ({ config: {}, object_counts: {}, configured: false })
	return { voorzieningen: empty(), amef: empty(), timestamp: null }
}

/**
 * Write the user group configuration into the store: the three role lists,
 * every group, and the top-level copies the components read.
 *
 * @param {object} store The settings store.
 * @param {object} config The user group configuration from the API.
 * @return {void}
 * @spec openspec/specs/fe-stores/spec.md
 */
function applyUserGroups(store, config) {
	store.userGroups = {
		generic: config.generic || [],
		organizationAdmin: config.organizationAdmin || [],
		superUser: config.superUser || [],
	}
	store.allGroups = config.allGroups || []
	store.genericUserGroups = [...(config.generic || [])]
	store.organizationAdminGroups = [...(config.organizationAdmin || [])]
	store.superUserGroups = [...(config.superUser || [])]
	applyRoleMapping(store, config)
}

/**
 * Write the catalogue role mapping into the store: per role its role group
 * and the groups that grant it, the default role per organisation type, and
 * the review interval. An answer without the mapping leaves it unloaded, so
 * a save does not post it.
 *
 * @param {object} store The settings store.
 * @param {object} config The user group configuration from the API.
 * @return {void}
 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-001-a-nextcloud-admin-shall-map-each-catalogue-role-onto-groups-of-their-choice
 */
export function applyRoleMapping(store, config) {
	if (!config.roleMapping) {
		return
	}
	store.roleMapping = Object.fromEntries(
		Object.entries(config.roleMapping).map(([role, entry]) => [
			role,
			{
				group: entry.group,
				sourceGroups: [...(entry.sourceGroups || [])],
			},
		]),
	)
	store.organisationTypeRoles = { ...(config.organisationTypeRoles || {}) }
	store.accessReviewIntervalDays = config.accessReviewIntervalDays ?? null
}

/**
 * The role mapping as the endpoint takes it, or null when it was never loaded.
 *
 * @param {object} store The settings store.
 * @return {object|null} `roleMapping` (source groups per role), `organisationTypeRoles` and `accessReviewIntervalDays`.
 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-001-a-nextcloud-admin-shall-map-each-catalogue-role-onto-groups-of-their-choice
 */
export function roleMappingSavePayload(store) {
	const mapping = store.roleMapping || {}
	if (Object.keys(mapping).length === 0) {
		return null
	}
	return {
		roleMapping: Object.fromEntries(
			Object.entries(mapping).map(([role, entry]) => [
				role,
				(entry.sourceGroups || []).filter((group) => group && group.trim()),
			]),
		),
		organisationTypeRoles: { ...(store.organisationTypeRoles || {}) },
		accessReviewIntervalDays: Number(store.accessReviewIntervalDays),
	}
}

/**
 * Write the object counts of each register that has them into the
 * statistics, marking that register configured, and stamp the time.
 *
 * @param {object} statistics The store's statistics.
 * @param {object} counts The counts answer.
 * @return {void}
 */
function applyObjectCounts(statistics, counts) {
	for (const register of ['voorzieningen', 'amef']) {
		if (counts[register]) {
			statistics[register].object_counts = counts[register]
			statistics[register].configured = true
		}
	}
	statistics.timestamp = counts.timestamp
}

/**
 * Write the ArchiMate import/export status into the store, and stop polling
 * once neither is running.
 *
 * @param {object} store The settings store.
 * @param {object} status The status from the API.
 * @return {void}
 * @spec openspec/specs/fe-stores/spec.md
 */
function applyArchiMateStatus(store, status) {
	store.archimateStatus = status
	store.isImportRunning = status.import?.status === 'running'
	store.isExportRunning = status.export?.status === 'running'
	if (!store.isImportRunning && !store.isExportRunning) {
		store.stopStatusPolling()
	}
}

/**
 * The store fields that track a running ArchiMate import or export: the
 * running flag and the last error.
 *
 * @type {{import: Array<string>, export: Array<string>}}
 */
const ARCHIMATE_RUN_FIELDS = {
	import: ['isImportRunning', 'importError'],
	export: ['isExportRunning', 'exportError'],
}

/**
 * Clear the server-side status of an ArchiMate import or export, reset it in
 * the store and refresh the status.
 *
 * @param {object} store The settings store.
 * @param {string} kind The run: import or export.
 * @return {Promise<void>}
 */
async function clearArchiMateStatus(store, kind) {
	try {
		const response = await sendWrite(
			`/index.php/apps/stackiq/api/archimate/status/${kind}/clear`,
			{
				method: 'POST',
				headers: {
					requesttoken: OC.requestToken,
					'Content-Type': 'application/json',
				},
			},
		)
		if (!response.ok) {
			throw new Error(`HTTP ${response.status}: ${response.statusText}`)
		}
		store.stopStatusPolling()
		store.archimateStatus[kind] = {
			status: null,
			current_step: null,
			progress: null,
			statistics: null,
		}
		const [runningFlag, errorField] = ARCHIMATE_RUN_FIELDS[kind]
		store[runningFlag] = false
		store[errorField] = null
		await store.refreshArchiMateStatus()
		showSuccess(`ArchiMate ${kind} status cleared successfully`)
	} catch (error) {
		console.error(`Failed to clear ${kind} status:`, error)
		showError(`Failed to clear ArchiMate ${kind} status: ` + error.message)
	}
}

/**
 * The label of a register option: its title, its name or its id.
 *
 * @param {object} register The register.
 * @return {string} The label.
 */
function registerLabel(register) {
	return register.title || register.name || `Register ${register.id}`
}

/**
 * Select a configured register among the available ones, with its schemas.
 * Leaves the selection as it is when no id is configured or no available
 * register has it.
 *
 * @param {object} store The settings store.
 * @param {{registerId: (string|number|undefined|null), register: string, schemas: string}} selection The configured register id and the store properties for the selection and its schemas.
 * @return {void}
 */
function applyRegisterSelection(store, selection) {
	if (!selection.registerId) return
	const id = selection.registerId.toString()
	const register = store.settings.availableRegisters.find(
		(r) => r.id.toString() === id,
	)
	if (!register) return
	store[selection.register] = {
		label: registerLabel(register),
		value: register.id.toString(),
	}
	store[selection.schemas] = register.schemas || []
}

/**
 * POST a JSON body to one of the app's endpoints.
 *
 * @param {string} url The endpoint.
 * @param {object} body The payload.
 * @return {Promise<Response>} The fetch answer.
 * @spec openspec/specs/fe-stores/spec.md
 */
function postJson(url, body) {
	return sendWrite(url, {
		method: 'POST',
		headers: {
			requesttoken: OC.requestToken,
			'Content-Type': 'application/json',
			'X-Requested-With': 'XMLHttpRequest',
		},
		body: JSON.stringify(body),
	})
}

/**
 * The register-scoped schema configs that saveConfiguration posts: the store
 * property with the register selection, and per configuration entry the key
 * the endpoint expects.
 *
 * @type {Array<{url: string, register: string, entries: Array<[string, string]>}>}
 */
const SCHEMA_SAVE_SECTIONS = [
	{
		url: '/index.php/apps/stackiq/api/amef/config',
		register: 'amefRegister',
		entries: [
			['amef_element_schema', 'element_schema'],
			['amef_organization_schema', 'organization_schema'],
			['amef_relation_schema', 'relation_schema'],
			['amef_view_schema', 'view_schema'],
			['amef_model_schema', 'model_schema'],
			['amef_property_definition_schema', 'property-definition_schema'],
		],
	},
	{
		url: '/index.php/apps/stackiq/api/voorzieningen/config',
		register: 'voorzieningenRegister',
		entries: VOORZIENINGEN_SCHEMA_KEYS.map(([uiKey, keys]) => [uiKey, keys[0]]),
	},
]

/**
 * The schema id chosen for one configuration entry, or null when none is.
 *
 * @param {object|null} config The configuration entry.
 * @return {object|string|number|null} The option value, the raw schema, or null.
 */
function chosenSchema(config) {
	if (!config || !config.schema) return null
	return config.schema.value || config.schema
}

/**
 * The payload for one register-scoped schema config: the register and every
 * chosen schema.
 *
 * @param {object} store The settings store.
 * @param {object} section One entry of SCHEMA_SAVE_SECTIONS.
 * @return {object} The payload, empty when nothing is chosen.
 */
function schemaSavePayload(store, section) {
	const payload = {}
	if (store[section.register]?.value) {
		payload.register = store[section.register].value
	}
	for (const [uiKey, apiKey] of section.entries) {
		const schema = chosenSchema(store.configuration[uiKey])
		if (schema) payload[apiKey] = schema
	}
	return payload
}

/**
 * Post the register-scoped schema configs that have something to save.
 *
 * @param {object} store The settings store.
 * @return {Array<Promise<Response>>} The started requests.
 */
function postSchemaConfigs(store) {
	const requests = []
	for (const section of SCHEMA_SAVE_SECTIONS) {
		const payload = schemaSavePayload(store, section)
		if (Object.keys(payload).length > 0) {
			requests.push(postJson(section.url, payload))
		}
	}
	return requests
}

/**
 * The user group lists the store keeps, by the key the endpoint expects.
 *
 * @type {Array<[string, string]>}
 */
const USER_GROUP_LISTS = [
	['generic', 'genericUserGroups'],
	['organizationAdmin', 'organizationAdminGroups'],
	['superUser', 'superUserGroups'],
]

/**
 * The user group payload without blank groups, or null when every list is
 * empty.
 *
 * @param {object} store The settings store.
 * @return {object|null} The payload.
 */
function userGroupsSavePayload(store) {
	const roleMapping = roleMappingSavePayload(store)
	if (!USER_GROUP_LISTS.some(([, list]) => store[list].length > 0)) {
		return roleMapping
	}
	return {
		...Object.fromEntries(
			USER_GROUP_LISTS.map(([key, list]) => [
				key,
				store[list].filter((group) => group && group.trim()),
			]),
		),
		...(roleMapping || {}),
	}
}

/**
 * The email settings payload, or null when there are none.
 *
 * @param {object} store The settings store.
 * @return {object|null} The payload.
 */
function emailSavePayload(store) {
	const settings = store.emailSettings
	return settings && Object.keys(settings).length > 0 ? settings : null
}

/**
 * The catalog location payload, or null when the location is not loaded.
 *
 * @param {object} store The settings store.
 * @return {object|null} The payload.
 */
function catalogLocationSavePayload(store) {
	const catalogLocation = store.settings.catalogLocation
	return catalogLocation === undefined ? null : { catalogLocation }
}

/**
 * The sync window payload, or null when the window is not loaded.
 *
 * @param {object} store The settings store.
 * @return {object|null} The payload.
 */
function syncWindowSavePayload(store) {
	const syncTimeWindow = store.settings.syncTimeWindow
	return syncTimeWindow === undefined ? null : { syncTimeWindow }
}

/**
 * The settings saveConfiguration posts after the schema configs, in order,
 * each with the function that builds its payload.
 *
 * @type {Array<[string, function(object): (object|null)]>}
 */
const GENERAL_SAVES = [
	['/index.php/apps/stackiq/api/user-groups/config', userGroupsSavePayload],
	['/index.php/apps/stackiq/api/email/config', emailSavePayload],
	[
		'/index.php/apps/stackiq/api/settings/general/config',
		catalogLocationSavePayload,
	],
	['/index.php/apps/stackiq/api/settings/sync/config', syncWindowSavePayload],
]

/**
 * Post the user group, email, general and sync settings that are set.
 *
 * @param {object} store The settings store.
 * @return {Array<Promise<Response>>} The started requests.
 */
function postGeneralConfigs(store) {
	const requests = []
	for (const [url, payloadOf] of GENERAL_SAVES) {
		const payload = payloadOf(store)
		if (payload !== null) requests.push(postJson(url, payload))
	}
	return requests
}

/**
 * Check every save answer in order, throwing on the first that failed.
 *
 * @param {Array<Response>} responses The answers.
 * @return {Promise<void>}
 * @throws {Error} The HTTP status or the answer's message.
 */
async function assertSaved(responses) {
	for (const response of responses) {
		if (!response.ok) {
			throw new Error(`HTTP ${response.status}: ${response.statusText}`)
		}
		const result = await response.json()
		if (!result.success) {
			throw new Error(result.message || 'Unknown error occurred')
		}
	}
}

/**
 * The ArchiMate export request for the chosen format and export options.
 *
 * @param {object} options The store's export options.
 * @param {string} format The export format.
 * @return {object} The request payload.
 */
function archiMateExportRequest(options, format) {
	return {
		format,
		includeRelationships: options.includeRelationships ?? true,
		includeViews: options.includeViews ?? true,
		organizationSpecific: false,
		selectedSchemas: [],
	}
}

/**
 * Throw when the export answer has an error status.
 *
 * @param {Response} response The export answer.
 * @return {Promise<void>}
 * @throws {Error} The server message or the HTTP status.
 */
async function assertExportStatus(response) {
	if (response.status === 500) {
		const errorData = await response.json()
		throw new Error(errorData.message || 'Server error occurred')
	}
	if (!response.ok) {
		throw new Error(`HTTP ${response.status}: ${response.statusText}`)
	}
}

/**
 * Throw when the export answer is a JSON error instead of a file.
 *
 * @param {Response} response The export answer.
 * @return {Promise<void>}
 * @throws {Error} The message from the JSON answer.
 */
async function assertExportIsFile(response) {
	const contentType = response.headers.get('content-type')
	if (contentType && contentType.includes('application/json')) {
		const errorData = await response.json()
		throw new Error(errorData.message || errorData.error || 'Export failed')
	}
}

/**
 * The download name from a Content-Disposition header, or a timestamped
 * default.
 *
 * @param {string|null} contentDisposition The header value.
 * @return {string} The file name.
 */
function exportFileName(contentDisposition) {
	const fallback = `archimate_export_${new Date().toISOString().slice(0, 19).replace(/[:-]/g, '')}.xml`
	const match = contentDisposition?.match(/filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/)
	if (!match) return fallback
	return match[1].replace(/['"]/g, '')
}

/**
 * Append a hidden link to the page body, to download a file through.
 *
 * @return {HTMLAnchorElement} The link.
 */
function appendHiddenLink() {
	const link = document.createElement('a')
	link.style.display = 'none'
	document.body.appendChild(link)
	return link
}

/**
 * Download an object URL through a hidden link, then remove the link and
 * release the URL.
 *
 * @param {HTMLAnchorElement} link The hidden link.
 * @param {{url: string, fileName: string}} file The object URL and download name.
 * @return {void}
 */
function downloadThroughLink(link, file) {
	link.href = file.url
	link.download = file.fileName
	link.click()
	document.body.removeChild(link)
	window.URL.revokeObjectURL(file.url)
}

/**
 * Write the access flags and basic app settings of the settings answer into
 * the store.
 *
 * @param {object} store The settings store.
 * @param {object} data The settings answer.
 * @return {void}
 */
function applyBasicSettings(store, data) {
	store.openRegisters = data.openRegisters ?? false
	store.isAdmin = data.isAdmin ?? false
	store.settings.availableRegisters = data.availableRegisters || []
	store.settings.catalogLocation = data.catalogLocation || ''
}

/**
 * Write the sync window, version and configuration status of the settings
 * answer into the store.
 *
 * @param {object} store The settings store.
 * @param {object} data The settings answer.
 * @return {void}
 */
function applyConfigurationState(store, data) {
	store.settings.syncTimeWindow = data.syncTimeWindow || 10
	store.versionInfo = data.versionInfo || {}
	store.isFullyConfigured = data.isFullyConfigured || false
	store.configurationStatus = data.configurationStatus || {}
}

/**
 * Settings store for managing all settings-related state and business logic
 *
 * This store handles:
 * - Settings loading and saving
 * - ArchiMate import/export operations
 * - Status polling
 * - Error handling (500 vs 503 errors)
 * - Register and schema management
 *
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2
 * @version  1.0.0
 */
export const useSettingsStore = defineStore('settings', {
	state: () => ({
		...idleFlags(),

		...registerSelectionState(),
		...archiMateRunState(),
		...archiMateOptions(),
		...userSettingsState(),

		// Statistics
		statistics: emptyStatistics(),
		loadingStats: false,

		// Error handling
		error: null,
		importError: null,
		exportError: null,

		// OpenRegister dependency check
		openRegisters: false,
		isAdmin: false,
	}),

	getters: {
		/**
		 * Whether the OpenRegister app is installed
		 *
		 * @param {object} state - The store state
		 * @return {boolean} True if OpenRegister is installed
		 */
		hasOpenRegisters: (state) => state.openRegisters,

		/**
		 * Whether the current user is an admin
		 *
		 * @param {object} state - The store state
		 * @return {boolean} True if the user is an admin
		 */
		getIsAdmin: (state) => state.isAdmin,

		/**
		 * Get register options for dropdowns
		 *
		 * @param {object} state - The store state
		 * @return {Array} Array of register options
		 */
		registerOptions: (state) => {
			if (!state.settings.availableRegisters) return []
			return state.settings.availableRegisters.map((register) => ({
				label: register.title || register.name || `Register ${register.id}`,
				value: register.id.toString(),
			}))
		},

		/**
		 * Get Voorzieningen schema options
		 *
		 * @param {object} state - The store state
		 * @return {Array} Array of schema options
		 */
		voorzieningenSchemaOptions: (state) => {
			if (
				!state.voorzieningenSchemas
				|| !Array.isArray(state.voorzieningenSchemas)
			)
				return []
			return state.voorzieningenSchemas.map((schema) => ({
				label: schema.title || schema.name || `Schema ${schema.id}`,
				value: schema.id.toString(),
			}))
		},

		/**
		 * Get AMEF schema options
		 *
		 * @param {object} state - The store state
		 * @return {Array} Array of schema options
		 */
		amefSchemaOptions: (state) => {
			if (!state.amefSchemas || !Array.isArray(state.amefSchemas)) return []
			return state.amefSchemas.map((schema) => ({
				label: schema.title || schema.name || `Schema ${schema.id}`,
				value: schema.id.toString(),
			}))
		},

		/**
		 * Check if any operation is running
		 *
		 * @param {object} state - The store state
		 * @return {boolean} True if any operation is running
		 */
		isAnyOperationRunning: (state) => {
			return state.isImportRunning || state.isExportRunning
		},

		/**
		 * Check if register dropdowns should show loading state
		 *
		 * @param {object} state - The store state
		 * @return {boolean} True if registers are loading
		 */
		isLoadingRegisters: (state) => {
			return state.loadingRegisters
		},

		/**
		 * Check if voorzieningen schema dropdowns should show loading state
		 *
		 * @param {object} state - The store state
		 * @return {boolean} True if voorzieningen schemas are loading
		 */
		isLoadingVoorzieningenSchemas: (state) => {
			return state.loadingVoorzieningenSchemas
		},

		/**
		 * Check if AMEF schema dropdowns should show loading state
		 *
		 * @param {object} state - The store state
		 * @return {boolean} True if AMEF schemas are loading
		 */
		isLoadingAmefSchemas: (state) => {
			return state.loadingAmefSchemas
		},

		/**
		 * Get formatted statistics for display
		 *
		 * @param {object} state - The store state
		 * @return {Array} Array of formatted statistics rows
		 */
		formattedStatistics: (state) => [
			...statisticsRows(
				state.statistics.voorzieningen,
				VOORZIENINGEN_STATISTICS,
			),
			...statisticsRows(state.statistics.amef, AMEF_STATISTICS),
		],
	},

	actions: {
		/**
		 * Set loading state
		 *
		 * @param {boolean} loading - Loading state
		 */
		setLoading(loading) {
			this.loading = loading
		},

		/**
		 * Set error message
		 *
		 * @param {string|null} error - Error message
		 */
		setError(error) {
			this.error = error
		},

		/**
		 * Clear error
		 *
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		clearError() {
			this.error = null
		},

		/**
		 * Load statistics from the objects/counts endpoint
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async loadStatistics() {
			this.loadingStatistics = true

			try {
				const data = await fetchJson(
					'/index.php/apps/stackiq/api/objects/counts',
				)

				if (data.success && data.counts) {
					applyObjectCounts(this.statistics, data.counts)
				} else {
					console.error('Statistics API error:', data.error)
					this.setError(data.error || 'Failed to load statistics')
				}
			} catch (error) {
				console.error('Failed to load statistics:', error)
				this.setError('Failed to load statistics: ' + error.message)
			} finally {
				this.loadingStatistics = false
			}
		},

		/**
		 * Load only the basic settings: the admin flag, the registers and the
		 * configuration state.
		 *
		 * This is what the app shell needs on every page. The focused admin
		 * configuration reads that loadSettings() starts (email, user groups,
		 * AMEF, voorzieningen, general, sync, version, ArchiMate, counts) are
		 * used only on the settings page, which loads them itself, so the
		 * shell no longer puts nine requests on every page boot.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async loadBasicSettings() {
			this.loadingMainSettings = true
			try {
				const data = await fetchJson('/index.php/apps/stackiq/api/settings')
				if (data.success !== false) {
					applyBasicSettings(this, data)
					applyConfigurationState(this, data)
				} else {
					this.setError(data.error || 'Failed to load settings')
				}
			} catch (error) {
				this.setError('Failed to load settings: ' + error.message)
			} finally {
				this.loadingMainSettings = false
			}
		},

		/**
		 * Load all settings from the API: the basic settings and, beside
		 * them, the focused reads the settings page fills its sections from.
		 *
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async loadSettings() {
			// Prevent multiple simultaneous calls
			if (this.loading) {
				return
			}
			this.loading = true
			this.loadingMainSettings = true
			this.loadingOpenRegisterConfig = true
			this.clearError()

			try {
				// The focused reads go out beside the basic settings, not a round trip after them.
				shareJson([[SETTINGS_URL], ...FOCUSED_SETTINGS_READS])
				const data = await fetchJson(SETTINGS_URL)
				if (data.success !== false) {
					applyBasicSettings(this, data)
					applyConfigurationState(this, data)
					// Initialize base configuration containers
					this.initializeConfiguration()
					// Load focused data from separate endpoints in parallel (don't wait for them)
					loadFocusedSettings(this)
				} else {
					shared.clear()
					this.setError(data.error || 'Failed to load settings')
				}
			} catch (error) {
				shared.clear()
				this.setError('Failed to load settings: ' + error.message)
			} finally {
				this.loading = false
				this.loadingMainSettings = false
				this.loadingOpenRegisterConfig = false
			}
		},

		/**
		 * Load essential data for OpenRegister configuration dropdowns
		 * Only loads the data needed for register/schema selection; its reads
		 * are shared with the settings page's own load (shareJson)
		 *
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async loadOpenRegisterEssentials() {
			this.clearError()

			try {
				// Load available registers first (needed for register dropdowns)
				this.loadingRegisters = true
				// Its two config reads go out beside the settings read; the
				// settings page's own load may already have them on their way.
				shareJson([
					[SETTINGS_URL],
					['/index.php/apps/stackiq/api/voorzieningen/config'],
					['/index.php/apps/stackiq/api/amef/config'],
				])
				const settingsData = await fetchJson(SETTINGS_URL)
				if (settingsData.success !== false) {
					this.settings.availableRegisters =
						settingsData.availableRegisters || []
					this.versionInfo = settingsData.versionInfo || {}
					this.initializeConfiguration()
				}
				this.loadingRegisters = false

				// Load config data in parallel (don't wait for each other)
				const configPromises = [
					this.loadVoorzieningenConfigFocused(),
					this.loadAmefConfigFocused(),
				]

				await Promise.allSettled(configPromises)

				// After both configs loaded, populate selections
				this.populateRegisterSelectionsFromFocused()
				this.populateSchemaSelectionsFromFocused()
			} catch (error) {
				shared.clear()
				console.error('Failed to load OpenRegister essentials:', error)
				this.setError(
					'Failed to load OpenRegister configuration: ' + error.message,
				)
			} finally {
				this.loadingRegisters = false
			}
		},

		/**
		 * Load Voorzieningen configuration with focused loading state
		 *
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async loadVoorzieningenConfigFocused() {
			this.loadingVoorzieningenSchemas = true
			try {
				const data = await fetchJson(
					'/index.php/apps/stackiq/api/voorzieningen/config',
				)
				if (data.success && data.config) {
					this.voorzieningenRawConfig = data.config
				}
			} catch (error) {
				console.warn('Failed to load voorzieningen config:', error)
			} finally {
				this.loadingVoorzieningenSchemas = false
			}
		},

		/**
		 * Load AMEF configuration with focused loading state
		 *
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async loadAmefConfigFocused() {
			this.loadingAmefSchemas = true
			try {
				const data = await fetchJson(
					'/index.php/apps/stackiq/api/amef/config',
				)
				if (data.success && data.config) {
					this.amefRawConfig = data.config
				}
			} catch (error) {
				console.warn('Failed to load AMEF config:', error)
			} finally {
				this.loadingAmefSchemas = false
			}
		},

		/**
		 * Update catalog location setting
		 *
		 * @param {string} catalogLocation - The new catalog location URL
		 * @return {Promise<void>}
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async updateCatalogLocation(catalogLocation) {
			try {
				this.settings.catalogLocation = catalogLocation
			} catch (error) {
				console.error('Failed to update catalog location in store:', error)
				throw error
			}
		},

		/**
		 * Update sync time window setting
		 *
		 * @param {number} syncTimeWindow - The new sync time window value
		 * @return {Promise<void>}
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async updateSyncTimeWindow(syncTimeWindow) {
			try {
				this.settings.syncTimeWindow = syncTimeWindow
			} catch (error) {
				console.error('Failed to update sync time window in store:', error)
				throw error
			}
		},

		/**
		 * Load general configuration from focused endpoint
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async loadGeneralConfig() {
			this.loadingGeneralSettings = true
			try {
				const data = await fetchJson(
					'/index.php/apps/stackiq/api/settings/general/config',
					{
						headers: {
							'X-Requested-With': 'XMLHttpRequest',
						},
					},
				)
				if (data.success && data.config) {
					this.settings.catalogLocation = data.config.catalogLocation || ''
				}
			} catch (error) {
				console.error('Failed to load general config:', error)
			} finally {
				this.loadingGeneralSettings = false
			}
		},

		/**
		 * Load organization synchronization configuration from focused endpoint
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async loadSyncConfig() {
			this.loadingSyncSettings = true
			try {
				const data = await fetchJson(
					'/index.php/apps/stackiq/api/settings/sync/config',
					{
						headers: {
							'X-Requested-With': 'XMLHttpRequest',
						},
					},
				)
				if (data.success && data.config) {
					this.settings.syncTimeWindow =
						parseInt(data.config.syncTimeWindow) || 10
				}
			} catch (error) {
				console.error('Failed to load sync config:', error)
			} finally {
				this.loadingSyncSettings = false
			}
		},

		/**
		 * Load version information from focused endpoint
		 *
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async loadVersionInfo() {
			this.loadingVersionInfo = true
			try {
				const data = await fetchJson(
					'/index.php/apps/stackiq/api/settings/version',
				)
				if (data.success !== false) {
					this.versionInfo = data
				}
			} catch (error) {
				// ignore
			} finally {
				this.loadingVersionInfo = false
			}
		},

		/**
		 * Load ArchiMate status from focused endpoint
		 *
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async loadArchiMateStatus() {
			this.loadingArchiMateStatus = true
			try {
				const data = await fetchJson(
					'/index.php/apps/stackiq/api/archimate/status',
				)
				if (data.success && data.status) {
					applyArchiMateStatus(this, data.status)
				}
			} catch (error) {
				// ignore
			} finally {
				this.loadingArchiMateStatus = false
			}
		},

		/**
		 * Load object counts from focused endpoint
		 *
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async loadObjectCounts() {
			this.loadingObjectCounts = true
			try {
				const data = await fetchJson(
					'/index.php/apps/stackiq/api/objects/counts',
				)
				if (data.success && data.counts) {
					if (data.counts.voorzieningen) {
						this.statistics.voorzieningen.object_counts =
							data.counts.voorzieningen
					}
					if (data.counts.amef) {
						this.statistics.amef.object_counts = data.counts.amef
					}
					this.statistics.timestamp = data.counts.timestamp
				}
			} catch (error) {
				// ignore
			} finally {
				this.loadingObjectCounts = false
			}
		},

		/**
		 * Load email configuration from focused endpoint
		 *
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async loadEmailConfig() {
			this.loadingEmailConfig = true
			try {
				const data = await fetchJson(
					'/index.php/apps/stackiq/api/email/config',
				)
				if (data.success && data.emailSettings) {
					this.emailSettings = data.emailSettings
					this.emailTemplates = data.emailTemplates || {}
				}
			} catch (error) {
				// ignore
			} finally {
				this.loadingEmailConfig = false
			}
		},

		/**
		 * Load user groups configuration from focused endpoint
		 *
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async loadUserGroupsConfig() {
			this.loadingUserGroups = true
			try {
				const data = await fetchJson(
					'/index.php/apps/stackiq/api/user-groups/config',
				)
				if (data.success && data.config) {
					applyUserGroups(this, data.config)
				}
			} catch (error) {
				// ignore
			} finally {
				this.loadingUserGroups = false
			}
		},

		/**
		 * Load only user groups configuration (for individual component refresh)
		 *
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async loadUserGroupsOnly() {
			const data = await fetchJson(
				'/index.php/apps/stackiq/api/user-groups/config',
			)
			if (data.success && data.config) {
				applyUserGroups(this, data.config)
			}
		},

		/**
		 * Load AMEF configuration from focused endpoint
		 * Used in full settings load - doesn't interfere with focused loading states
		 *
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async loadAmefConfig() {
			try {
				const data = await fetchJson(
					'/index.php/apps/stackiq/api/amef/config',
				)
				if (data.success && data.config) {
					// Store raw AMEF config for mapping
					this.amefRawConfig = data.config
				}
			} catch (error) {
				// ignore
			}
		},

		/**
		 * Load Voorzieningen configuration from focused endpoint
		 * Used in full settings load - doesn't interfere with focused loading states
		 *
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async loadVoorzieningenConfig() {
			try {
				const data = await fetchJson(
					'/index.php/apps/stackiq/api/voorzieningen/config',
				)
				if (data.success && data.config) {
					// Store raw Voorzieningen config for mapping
					this.voorzieningenRawConfig = data.config
				}
			} catch (error) {
				// ignore
			}
		},

		/**
		 * Initialize configuration object
		 *
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		initializeConfiguration() {
			// Initialize register-specific configuration
			this.configuration = emptyConfiguration()
		},

		/**
		 * Populate register selections using the focused endpoint configs
		 *
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		populateRegisterSelectionsFromFocused() {
			const voorzieningen = this.voorzieningenRawConfig
			applyRegisterSelection(this, {
				registerId: voorzieningen && voorzieningen.register,
				register: 'voorzieningenRegister',
				schemas: 'voorzieningenSchemas',
			})
			// AMEF register (singular key only; fallback kept for robustness)
			const amef = this.amefRawConfig
			applyRegisterSelection(this, {
				registerId: amef && (amef.register || amef.register_id),
				register: 'amefRegister',
				schemas: 'amefSchemas',
			})
		},

		/**
		 * Populate schema selections using the focused endpoint configs
		 *
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		populateSchemaSelectionsFromFocused() {
			applySchemaSelections(this, {
				config: this.voorzieningenRawConfig || {},
				optionsGetter: 'voorzieningenSchemaOptions',
				keys: VOORZIENINGEN_SCHEMA_KEYS,
			})
			applySchemaSelections(this, {
				config: this.amefRawConfig || {},
				optionsGetter: 'amefSchemaOptions',
				keys: AMEF_SCHEMA_KEYS,
			})
		},

		/**
		 * Import ArchiMate file with proper error handling (async approach)
		 *
		 * @param {('speed'|'memory')} processingMode Processing strategy
		 * @return {void}
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		importArchiMateFile(processingMode = 'speed') {
			if (!this.selectedFile) {
				showError('No file selected for import')
				return
			}
			this.importing = true
			this.importError = null
			this.isImportRunning = true
			this.archimateStatus.import = {
				status: 'running',
				current_step: 'Starting import...',
				progress: 0,
				statistics: null,
			}
			this.startStatusPolling()
			showSuccess('ArchiMate import started - monitoring progress...')
			try {
				const formData = new FormData()
				formData.append('archiMateFile', this.selectedFile)
				formData.append('updateExisting', this.importOptions.updateExisting)
				formData.append('deleteOrphaned', this.importOptions.deleteOrphaned)
				formData.append('preserveIds', 'true')
				formData.append('processingMode', processingMode)
				sendWrite('/index.php/apps/stackiq/api/archimate/import', {
					method: 'POST',
					headers: {
						requesttoken: OC.requestToken,
						'X-Requested-With': 'XMLHttpRequest',
					},
					body: formData,
				})
					.then((response) => {
						if (response.status === 500) {
							this.stopStatusPolling()
							this.isImportRunning = false
							this.archimateStatus.import = {
								status: 'failed',
								current_step: 'Import failed',
								progress: 0,
								statistics: null,
								error: 'Server error (500)',
							}
							showError(
								'Import failed: Server error. Please try with a smaller file or check server logs.',
							)
						}
					})
					.catch((error) => {
						if (error.name !== 'AbortError') {
							this.stopStatusPolling()
							this.isImportRunning = false
							this.archimateStatus.import = {
								status: 'failed',
								current_step: 'Import failed',
								progress: 0,
								statistics: null,
								error: error.message,
							}
							showError('Import failed: ' + error.message)
						}
					})
			} catch (error) {
				this.stopStatusPolling()
				this.isImportRunning = false
				this.importError = error.message
				showError('Failed to start ArchiMate import: ' + error.message)
			} finally {
				this.importing = false
			}
		},

		/**
		 * Start status polling with more frequent initial polls
		 *
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		startStatusPolling() {
			if (this.statusPollingInterval) {
				clearInterval(this.statusPollingInterval)
			}
			setTimeout(() => {
				this.refreshArchiMateStatus()
			}, 500)
			this.statusPollingInterval = setInterval(() => {
				this.refreshArchiMateStatus()
			}, 5000)
		},

		/**
		 * Stop status polling
		 *
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		stopStatusPolling() {
			if (this.statusPollingInterval) {
				clearInterval(this.statusPollingInterval)
				this.statusPollingInterval = null
			}
			this.isStatusPolling = false
		},

		/**
		 * Refresh ArchiMate status from dedicated ArchiMate endpoint
		 * Used for real-time polling during import/export operations
		 * Prevents concurrent calls to avoid stacking requests
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async refreshArchiMateStatus() {
			if (this.isStatusPolling) {
				return
			}
			this.isStatusPolling = true
			try {
				const data = await fetchJson(
					'/index.php/apps/stackiq/api/archimate/status',
				)
				if (data.success && data.status) {
					applyArchiMateStatus(this, data.status)
				}
			} catch (error) {
				// ignore
			} finally {
				this.isStatusPolling = false
			}
		},

		/**
		 * Clear ArchiMate import status
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async clearImportStatus() {
			await clearArchiMateStatus(this, 'import')
		},

		/**
		 * Clear ArchiMate export status
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async clearExportStatus() {
			await clearArchiMateStatus(this, 'export')
		},

		/**
		 * Handle Voorzieningen register change
		 * Updates schemas when register selection changes
		 *
		 * @param {object} register Selected register object
		 * @return {void}
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		handleVoorzieningenRegisterChange(register) {
			if (register) {
				const selectedRegister = this.settings.availableRegisters.find(
					(r) => r.id.toString() === register.value,
				)
				this.voorzieningenSchemas = selectedRegister?.schemas || []
			} else {
				this.voorzieningenSchemas = []
			}
		},

		/**
		 * Handle AMEF register change
		 * Updates schemas when register selection changes
		 *
		 * @param {object} register Selected register object
		 * @return {void}
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		handleAmefRegisterChange(register) {
			if (register) {
				const selectedRegister = this.settings.availableRegisters.find(
					(r) => r.id.toString() === register.value,
				)
				this.amefSchemas = selectedRegister?.schemas || []
			} else {
				this.amefSchemas = []
			}
		},

		/**
		 * Validate configuration
		 * This method can be expanded to add validation logic
		 *
		 * @return {void}
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		validateConfiguration() {
			// Configuration validation logic can be added here
		},

		/**
		 * Save configuration to backend using focused endpoints
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async saveConfiguration() {
			try {
				const savePromises = [
					...postSchemaConfigs(this),
					...postGeneralConfigs(this),
				]
				if (savePromises.length === 0) {
					showSuccess('No configuration changes to save')
					return
				}
				await assertSaved(await Promise.all(savePromises))
				showSuccess('Configuration saved successfully')
				// Reload settings to get updated configuration
				await this.loadSettings()
			} catch (error) {
				console.error('Failed to save configuration:', error)
				showError('Failed to save configuration: ' + error.message)
			}
		},

		/**
		 * Perform consolidated auto-configuration
		 * Sets up the entire application configuration in one operation
		 *
		 * @return {Promise<object>} Configuration result
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async consolidatedAutoConfigure() {
			try {
				const result = await fetchJson(
					'/index.php/apps/stackiq/api/settings/auto-configure',
					{
						method: 'POST',
						headers: {
							requesttoken: OC.requestToken,
							'Content-Type': 'application/json',
							'X-Requested-With': 'XMLHttpRequest',
						},
						body: JSON.stringify({ force: true }),
					},
				)

				if (result.success) {
					// Reload settings to reflect the new configuration
					await this.loadSettings()
					showSuccess('Auto-configuration completed successfully')
				} else {
					showError(
						'Auto-configuration failed: '
							+ (result.message || 'Unknown error'),
					)
				}

				return result
			} catch (error) {
				console.error('Failed to perform auto-configuration:', error)
				const errorResult = {
					success: false,
					message:
						'Failed to perform auto-configuration: ' + error.message,
				}
				showError(errorResult.message)
				return errorResult
			}
		},

		/**
		 * Reset auto-configuration flag and optionally schema/register keys
		 * Calls POST /api/settings/reset-auto-config
		 *
		 * @return {Promise<object>} Result
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async resetAutoConfig() {
			try {
				const result = await fetchJson(
					'/index.php/apps/stackiq/api/settings/reset-auto-config',
					{
						method: 'POST',
						headers: {
							requesttoken: OC.requestToken,
							'Content-Type': 'application/json',
							'X-Requested-With': 'XMLHttpRequest',
						},
						body: JSON.stringify({ resetConfiguration: false }),
					},
				)
				// Refresh version info after reset
				await this.loadVersionInfo()
				return result
			} catch (error) {
				return { success: false, message: error.message }
			}
		},

		/**
		 * Force update: forced import + version sync
		 * Calls POST /api/settings/force-update
		 *
		 * @return {Promise<object>} Result
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async forceUpdate() {
			try {
				const result = await fetchJson(
					'/index.php/apps/stackiq/api/settings/force-update',
					{
						method: 'POST',
						headers: {
							requesttoken: OC.requestToken,
							'Content-Type': 'application/json',
							'X-Requested-With': 'XMLHttpRequest',
						},
					},
				)
				// Reload all settings so UI reflects the new configuration fully
				await this.loadSettings()
				return result
			} catch (error) {
				return { success: false, message: error.message }
			}
		},

		/**
		 * Save email settings
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async saveEmailSettings() {
			try {
				// Use the centralized saveConfiguration method which includes email settings
				await this.saveConfiguration()
			} catch (error) {
				console.error('Failed to save email settings:', error)
				throw error
			}
		},

		/**
		 * Test email connection
		 *
		 * @return {Promise<object>} Test result
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async testEmailConnection() {
			return await runEmailTest(
				{
					type: 'connection',
					settings: this.emailSettings,
				},
				EMAIL_TEST_TEXTS.connection,
			)
		},

		/**
		 * Send test email
		 *
		 * @param {string} testEmail Test email address
		 * @return {Promise<object>} Test result
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async sendTestEmail(testEmail = '') {
			return await runEmailTest(
				{
					type: 'send',
					testEmail: testEmail || this.emailSettings.testReceiverOverride,
					settings: this.emailSettings,
				},
				EMAIL_TEST_TEXTS.send,
			)
		},

		/**
		 * Export to ArchiMate (direct download approach)
		 *
		 * @param {string} format Export format
		 * @return {void}
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		async exportToArchiMate(format = 'xml') {
			this.exporting = true
			this.exportError = null
			try {
				const requestData = archiMateExportRequest(
					this.exportOptions,
					format,
				)
				const link = appendHiddenLink()
				const response = await postJson(
					'/index.php/apps/stackiq/api/archimate/export',
					requestData,
				)
				await assertExportStatus(response)
				await assertExportIsFile(response)
				const blob = await response.blob()
				const url = window.URL.createObjectURL(blob)
				const fileName = exportFileName(
					response.headers.get('content-disposition'),
				)
				downloadThroughLink(link, { url, fileName })
				showSuccess(`Export completed! Downloaded ${fileName}`)
			} catch (error) {
				this.exportError = error.message
				showError('Failed to export ArchiMate: ' + error.message)
			} finally {
				this.exporting = false
			}
		},

		/**
		 * Cleanup method to stop polling when store is destroyed
		 *
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		cleanup() {
			this.stopStatusPolling()
			this.isStatusPolling = false
		},

		/**
		 * Reset store state
		 *
		 * @spec openspec/specs/fe-stores/spec.md
		 */
		reset() {
			this.stopStatusPolling()
			this.isStatusPolling = false
			this.loading = false
			this.saving = false
			this.importing = false
			this.exporting = false
			this.loadingVersionInfo = false
			this.settings = {
				availableRegisters: [],
			}
			this.versionInfo = {}
			this.voorzieningenRegister = null
			this.amefRegister = null
			this.voorzieningenSchemas = []
			this.amefSchemas = []
			this.configuration = emptyConfiguration()
			this.archimateStatus = {
				import: {},
				export: {},
			}
			this.isImportRunning = false
			this.isExportRunning = false
			this.selectedFile = null
			this.genericUserGroups = []
			this.organizationAdminGroups = []
			this.superUserGroups = []
			this.roleMapping = {}
			this.organisationTypeRoles = {}
			this.accessReviewIntervalDays = null
			this.statistics = emptyStatistics()
			this.loadingStats = false
			this.error = null
			this.importError = null
			this.exportError = null
		},
	},
})
