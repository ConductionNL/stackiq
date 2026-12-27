/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The organisation schema requires a type from four values, the form offers
 * the same four, and the Organisations page shows the type and offers it as a
 * facet, so a buyer can narrow the list to suppliers and a cooperation shows
 * as Collaboration.
 *
 * @spec openspec/specs/fe-organizations/spec.md
 */

import { describe, expect, it } from 'vitest'
import register from '../../lib/Settings/softwarecatalogus_register.json'
import manifest from '../../src/manifest.json'
import { organisationTypeOptions } from '../../src/modals/organisationForm.js'

const schema = register.components.schemas.organization
const page = manifest.pages.find((one) => one.id === 'Organisaties')

describe('organisation type registration', () => {
	it('requires a type of one of four values', () => {
		expect(schema.required).toContain('type')
		expect(schema.properties.type.enum).toEqual([
			'Municipality',
			'Supplier',
			'Collaboration',
			'Community',
		])
	})

	it('offers the same four values in the form', () => {
		expect(organisationTypeOptions().map((option) => option.value)).toEqual(
			schema.properties.type.enum,
		)
	})

	it('shows the type on the Organisations page and offers it as a facet', () => {
		expect(page.config.schema).toBe('organization')
		expect(page.config.columns).toContain('type')
		expect(schema.properties.type.facetable).toBeTruthy()
		expect(page.config.sidebar.enabled).toBe(true)
	})
})
