/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The organisation page lists its contact persons with their function and
 * catalogue roles, and each row opens the contact person's page.
 *
 * @spec openspec/specs/fe-organizations/spec.md
 */

import { describe, expect, it } from 'vitest'
import register from '../../lib/Settings/softwarecatalogus_register.json'
import manifest from '../../src/manifest.json'

const organisationPage = manifest.pages.find(
	(page) => page.id === 'OrganisatieDetail',
)
const list = organisationPage.config.widgets.find(
	(widget) => widget.id === 'org-contactpersonen',
)
const contactProperties = register.components.schemas.contactPerson.properties

describe('the organisation page lists its contact persons', () => {
	it('lists the contact persons that belong to the organisation being shown', () => {
		expect(list.type).toBe('object-list')
		expect(list.content.schema).toBe('contactPerson')
		expect(list.content.filter).toEqual({ organization: '@objectId' })
		expect(contactProperties).toHaveProperty('organization')
	})

	it('shows each contact by name with their function and roles, which the schema holds', () => {
		const columns = Object.fromEntries(
			list.content.columns.map((column) => [column.key, column]),
		)

		expect(columns.id.widget).toBe('contactName')
		expect(columns.role.label).toBe('Function')
		expect(columns.roles.label).toBe('Roles')
		expect(contactProperties).toHaveProperty('role')
		expect(contactProperties).toHaveProperty('roles')
	})

	it('opens the contact person page from a row', () => {
		const target = manifest.pages.find(
			(page) => page.id === list.content.rowRoute,
		)

		expect(target).toBeDefined()
		expect(target.type).toBe('detail')
		expect(target.config.schema).toBe('contactPerson')
		expect(target.route).toMatch(/\/:id$/)
	})

	it('does not hide the list when the organisation has no contact persons', () => {
		expect(list.content.emptyText).toBeTruthy()
	})
})
