/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The organisation and contact person routes still resolve after identity
 * moved to Nextcloud Contacts, and the contact person index shows
 * relationship columns, not identity columns.
 *
 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
 */

import { describe, expect, it } from 'vitest'
import base from '../../src/manifest.json'

const IDENTITY_COLUMNS = [
	'voornaam',
	'tussenvoegsel',
	'achternaam',
	'e-mailadres',
	'telefoonnummer',
	'username',
]

/**
 * @param {string} route Route pattern as written in the manifest.
 * @return {object|undefined} The page declared for it.
 */
function pageAt(route) {
	return base.pages.find((page) => page.route === route)
}

describe('identity pages after the move to Nextcloud Contacts', () => {
	it('keeps the organisation and contact person routes', () => {
		for (const route of [
			'/organisaties',
			'/contactpersonen',
			'/contactpersonen/:id',
		]) {
			expect(pageAt(route), route).toBeDefined()
		}
		expect(pageAt('/contactpersonen').type).toBe('index')
		expect(pageAt('/contactpersonen/:id').type).toBe('detail')
	})

	it('shows relationship fields on the contact person index, not identity ones', () => {
		const columns = pageAt('/contactpersonen').config.columns
		expect(columns).toEqual(
			expect.arrayContaining(['contactsUid', 'role', 'roles', 'organisatie']),
		)
		for (const identity of IDENTITY_COLUMNS) {
			expect(columns).not.toContain(identity)
		}
	})

	it('has no Contactpersonen entry in the primary menu', () => {
		const ids = base.menu.map((entry) => entry.id)
		expect(ids).not.toContain('Contactpersonen')
	})
})
