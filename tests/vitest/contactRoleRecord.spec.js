/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A contact person is a role record: it points at its Nextcloud Contact by
 * contactsUid and holds no identity field of its own. The contact person
 * pages stay routable but are not in the primary menu.
 *
 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
 */

import { describe, expect, it } from 'vitest'
import register from '../../lib/Settings/softwarecatalogus_register.json'
import base from '../../src/manifest.json'

const contactPerson = register.components.schemas.contactPerson

describe('the contactPerson schema is a role record', () => {
	it('carries contactsUid and the role fields', () => {
		for (const field of [
			'contactsUid',
			'role',
			'roles',
			'organization',
			'notifications',
		]) {
			expect(Object.keys(contactPerson.properties)).toContain(field)
		}
	})

	it('defines no identity field', () => {
		const identity = [
			'voornaam',
			'tussenvoegsel',
			'achternaam',
			'firstName',
			'lastName',
			'name',
			'e-mailadres',
			'email',
			'telefoonnummer',
			'phone',
			'username',
		]
		const present = identity.filter((field) => field in contactPerson.properties)
		expect(present).toEqual([])
	})
})

describe('the contact person pages', () => {
	const ids = (list) => list.map((entry) => entry.id)

	it('are not in the primary menu', () => {
		expect(ids(base.menu)).not.toContain('Contactpersonen')
		expect(ids(base.menu)).not.toContain('ContactpersoonDetail')
	})

	it('stay routable for deep links', () => {
		const routes = Object.fromEntries(
			base.pages.map((page) => [page.id, page.route]),
		)
		expect(routes.Contactpersonen).toBe('/contactpersonen')
		expect(routes.ContactpersoonDetail).toBe('/contactpersonen/:id')
	})

	it('list relationship columns, not identity columns', () => {
		const index = base.pages.find((page) => page.id === 'Contactpersonen')
		expect(index.config.columns).toEqual([
			'contactsUid',
			'role',
			'roles',
			'organisatie',
		])
	})
})
