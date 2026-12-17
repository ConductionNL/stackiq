/*!
 * Thin fetch helpers for the admin-gated Stackiq REST endpoints
 * (federation settings + moderation queue).
 *
 * Extracted from the settings section components so the request/response
 * contract — URL shape, JSON body/headers, ok/!ok branching, error-message
 * extraction — is unit-testable offline (vitest) without a Vue/DOM runtime.
 * The admin authorization itself is enforced server-side by
 * `#[AuthorizedAdminSetting(StackiqAdmin::class)]`; these helpers add
 * no client-side gate (a client gate would be security theatre).
 *
 * @spec openspec/specs/federated-catalog-sync/spec.md
 * @spec openspec/specs/open-data-publishing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { getRequestToken } from '@nextcloud/auth'

const API_BASE = '/index.php/apps/stackiq/api'

/**
 * Build the absolute API URL for a relative path.
 *
 * @param {string} path - Path under the app API root (leading slash optional).
 * @return {string} The absolute API URL.
 * @spec openspec/specs/federated-catalog-sync/spec.md
 */
export function apiUrl(path) {
	const clean = String(path || '').replace(/^\/+/, '')
	return `${API_BASE}/${clean}`
}

/**
 * The fetch options of an API request: the method, the JSON and CSRF
 * headers, and the JSON body when there is one.
 *
 * @param {{method?: string, body?: object}} options The request options.
 * @return {object} The fetch options.
 */
function requestInit(options) {
	// ⚠️ `requesttoken` is NOT optional on a state-changing request.
	//
	// Nextcloud's CSRF middleware rejects any cookie-authenticated request
	// whose method is not GET/HEAD unless the controller declares
	// `#[NoCSRFRequired]` OR the request carries the session's request token.
	// `X-Requested-With: XMLHttpRequest` does NOT satisfy it — that header was
	// dropped as a CSRF signal long ago.
	//
	// Without this header EVERY write that goes through this helper failed
	// with a rendered "CSRF check failed" alert and no server-side effect:
	//   SubmitReviewModal      POST reviews
	//   ModerationQueue        POST moderation/{uuid}/approve|reject
	//   FederationSettings     POST/DELETE federation/peers, POST federation/pull
	//   EolSyncSettings        POST eol-sync/config, POST eol-sync/trigger
	// None of those controllers is `#[NoCSRFRequired]`, so none of them was
	// reachable from the UI. Measured, not inferred: a Playwright run driving
	// the real "Write a review" modal captured the alert text `CSRF check
	// failed` in the dialog, and the same flow passes once this header is sent.
	//
	// Reads are unaffected (GET is exempt), which is why the settings sections
	// rendered correctly and only their WRITE actions were dead — a failure
	// mode that looks like "the button does nothing".
	//
	// `getRequestToken()` reads the token @nextcloud/auth keeps in sync with
	// the `data-requesttoken` head meta, so it stays correct across NC's
	// token rotation. This is the same source `@nextcloud/axios` uses; the
	// sibling store `src/store/modules/facets.js` already goes through axios
	// and was never affected.
	const init = {
		method: options.method || 'GET',
		headers: {
			'Content-Type': 'application/json',
			'X-Requested-With': 'XMLHttpRequest',
			requesttoken: getRequestToken() ?? '',
		},
	}
	if (options.body !== undefined && options.body !== null) {
		init.body = JSON.stringify(options.body)
	}
	return init
}

/**
 * The JSON body of an answer, or an empty object when it has none.
 *
 * @param {Response} response The answer.
 * @return {Promise<object>} The body.
 */
async function jsonOrEmpty(response) {
	try {
		return await response.json()
	} catch (e) {
		return {}
	}
}

/**
 * The fetch to use: the one given, else the global one.
 *
 * @param {Function|undefined} fetchImpl The fetch given by the caller.
 * @return {Function} The fetch.
 * @throws {Error} When there is no fetch at all.
 */
function fetchFunction(fetchImpl) {
	const doFetch = fetchImpl || (typeof fetch !== 'undefined' ? fetch : null)
	if (doFetch === null) {
		throw new Error('No fetch implementation available')
	}
	return doFetch
}

/**
 * Throw when the answer failed, with the server message or the status.
 *
 * @param {Response} response The answer.
 * @param {object} data Its JSON body.
 * @return {void}
 * @throws {Error} When the answer is not ok.
 */
function assertAnswerOk(response, data) {
	if (!response.ok) {
		throw new Error(
			data && data.message ? data.message : `HTTP ${response.status}`,
		)
	}
}

/**
 * Perform a JSON request against an app API endpoint and return the parsed
 * body. Throws an Error carrying the server's `message` (when present) on a
 * non-2xx response, so callers can surface a meaningful toast.
 *
 * @param {string} path             - Path under the app API root.
 * @param {object} [options]        - Options.
 * @param {string} [options.method] - HTTP method (default GET).
 * @param {object} [options.body]   - JSON body (serialised when present).
 * @param {Function} [fetchImpl]    - Injected fetch (defaults to global fetch; for tests).
 * @return {Promise<object>} The parsed JSON response body.
 * @spec openspec/specs/federated-catalog-sync/spec.md
 * @spec openspec/specs/open-data-publishing/spec.md
 */
export async function apiRequest(path, options = {}, fetchImpl = undefined) {
	const doFetch = fetchFunction(fetchImpl)
	const response = await doFetch(apiUrl(path), requestInit(options))
	const data = await jsonOrEmpty(response)
	assertAnswerOk(response, data)
	return data
}

/**
 * Normalise a federation status payload to a stable shape the UI renders,
 * tolerating older `peers: string[]` payloads as well as the enriched
 * `peers: {url, name, lastPulledAt, objectCount, lastError, failures, stale, allowed}[]` shape.
 *
 * @param {object} status - The raw `/api/federation/status` response.
 * @return {{available: boolean, enabled: boolean, directoryUrl: string, registration: {state: string, reason: string, at: ?string}, staleAfter: number, peers: Array<{url: string, name: string, lastPulledAt: ?string, objectCount: number, lastError: ?string, failures: number, stale: boolean, allowed: boolean}>, message: string}} Normalised status.
 * @spec openspec/specs/federated-catalog-sync/spec.md
 * @spec openspec/specs/federated-catalog-sync/spec.md#requirement-mirrored-entries-show-where-they-came-from-req-fed-011
 * @spec openspec/specs/federated-catalog-sync/spec.md#requirement-instance-registers-with-an-opencatalogi-directory
 */
export function normaliseFederationStatus(status) {
	const raw = status || {}
	const peers = Array.isArray(raw.peers) ? raw.peers : []
	return {
		available: raw.available === true,
		enabled: raw.enabled === true,
		directoryUrl: raw.directoryUrl || '',
		registration: normaliseFederationRegistration(raw.registration),
		staleAfter: typeof raw.staleAfter === 'number' ? raw.staleAfter : 3,
		message: raw.message || '',
		peers: peers.map((peer) =>
			normaliseFederationPeer(typeof peer === 'string' ? { url: peer } : peer),
		),
	}
}

/** The registration states the server records. */
const REGISTRATION_STATES = ['none', 'off', 'registered', 'unavailable', 'failed']

/**
 * The registration of a federation status: the outcome of the last announce
 * to the directory, `none` when the server sent none.
 *
 * @param {object|undefined} registration - The raw registration.
 * @return {{state: string, reason: string, at: ?string}} The registration.
 * @spec openspec/specs/federated-catalog-sync/spec.md#requirement-instance-registers-with-an-opencatalogi-directory
 */
function normaliseFederationRegistration(registration) {
	const raw = registration || {}
	return {
		state: REGISTRATION_STATES.includes(raw.state) ? raw.state : 'none',
		reason: typeof raw.reason === 'string' ? raw.reason : '',
		at: textOrNull(raw.at),
	}
}

/**
 * The line under the federation switch that says whether this catalog is
 * registered with the directory, and if not why.
 *
 * @param {{state: string, reason: string, at: ?string}} registration - The normalised registration.
 * @param {function(string, object=): string} translate - Translates an English text with placeholders.
 * @return {string} The line.
 * @spec openspec/specs/federated-catalog-sync/spec.md#requirement-instance-registers-with-an-opencatalogi-directory
 */
export function federationRegistrationText(registration, translate) {
	const match = /^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})/.exec(registration.at || '')
	const date = match ? match[1] + ' ' + match[2] + ' UTC' : ''
	switch (registration.state) {
		case 'registered':
			return date === ''
				? translate('Registered with the directory.')
				: translate('Registered with the directory on {date}.', { date })
		case 'failed':
			return translate('Registration with the directory failed: {reason}', {
				reason: registration.reason || translate('unknown reason'),
			})
		case 'unavailable':
			return translate(
				'Not registered: the OpenCatalogi app is not installed.',
			)
		case 'off':
			return translate('Not registered: federation is switched off.')
		default:
			return translate('Not registered with the directory yet.')
	}
}

/**
 * One peer of a federation status in the shape the peers list renders.
 *
 * @param {object} peer - The raw peer.
 * @return {{url: string, name: string, lastPulledAt: ?string, objectCount: number, lastError: ?string, failures: number, stale: boolean, allowed: boolean}} The peer.
 * @spec openspec/specs/federated-catalog-sync/spec.md#requirement-mirrored-entries-show-where-they-came-from-req-fed-011
 */
function normaliseFederationPeer(peer) {
	const url = peer.url || ''
	return {
		url,
		name: peer.name || url,
		lastPulledAt: textOrNull(peer.lastPulledAt),
		objectCount: numberOrZero(peer.objectCount),
		lastError: textOrNull(peer.lastError),
		failures: numberOrZero(peer.failures),
		stale: peer.stale === true,
		allowed: peer.allowed !== false,
	}
}

/**
 * @param {unknown} value - A value.
 * @return {?string} The value when it is a non-empty string, else null.
 */
function textOrNull(value) {
	return typeof value === 'string' && value !== '' ? value : null
}

/**
 * @param {unknown} value - A value.
 * @return {number} The value when it is a number, else 0.
 */
function numberOrZero(value) {
	return typeof value === 'number' ? value : 0
}
