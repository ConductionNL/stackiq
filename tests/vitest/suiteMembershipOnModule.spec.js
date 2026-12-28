/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A module's detail page shows the suites that include it without a bespoke
 * lookup: the suite's `applications` are related-object references to
 * modules, which OpenRegister's relation index records, and the module page
 * carries the generic Related widget that lists the objects using it
 * (suite-wizard, "The module detail page SHALL surface suite membership").
 *
 * @spec openspec/specs/suite-wizard/spec.md#requirement-the-module-detail-page-shall-surface-suite-membership
 */

import { describe, expect, it } from 'vitest'
import register from '../../lib/Settings/softwarecatalogus_register.json'
import manifest from '../../src/manifest.json'

const schemas = register.components.schemas

describe('suite membership on the module page', () => {
	it('stores a suite\'s applications as related-object references to modules', () => {
		const applications = schemas.suite.properties.applications

		expect(applications.type).toBe('array')
		expect(applications.items.$ref).toBe('#/components/schemas/module')
		expect(applications.items.objectConfiguration).toEqual({
			handling: 'related-object',
		})
	})

	it('shows the generic Related widget on the module detail page', () => {
		const page = manifest.pages.find((p) => p.id === 'ModuleDetail')
		const related = page.config.widgets.filter((w) => w.type === 'related')

		expect(related).toHaveLength(1)
		expect(page.config.layout.some((cell) => cell.widgetId === related[0].id)).toBe(
			true,
		)
	})

	it('needs no module-specific suite lookup', () => {
		const page = manifest.pages.find((p) => p.id === 'ModuleDetail')
		const suiteLists = page.config.widgets.filter(
			(w) => w.content?.schema === 'suite',
		)

		expect(suiteLists).toEqual([])
	})
})
