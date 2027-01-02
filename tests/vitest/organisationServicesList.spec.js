/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest: the organisation page lists the services its organisation provides
 * (catalogue-services). The Services list on the detail page is scoped to the
 * organisation as provider and its count card reads the same filter.
 *
 * @spec openspec/specs/catalogue-services/spec.md#scenario-the-organisation-page-lists-its-services
 */

import * as fs from 'fs'
import * as path from 'path'
import { describe, expect, it } from 'vitest'
import register from '../../lib/Settings/softwarecatalogus_register.json'
import { buildManifest } from '../../node_modules/@conduction/nextcloud-vue/src/utils/buildManifest.js'
import base from '../../src/manifest.json'
import menuLayout from '../../src/menu-layout.json'

const dir = path.resolve(__dirname, '../../src/manifest.d')
const fragments = fs
	.readdirSync(dir)
	.filter((f) => f.endsWith('.json'))
	.sort()
	.map((f) => JSON.parse(fs.readFileSync(path.join(dir, f), 'utf8')))
const merged = buildManifest(base, fragments, menuLayout)
const detail = merged.pages.find((p) => p.id === 'OrganisatieDetail')
const widget = (id) => detail.config.widgets.find((w) => w.id === id)
const placed = detail.config.layout.map((l) => l.widgetId)

describe('organisation page lists its services (catalogue-services)', () => {
	it('shows a Services list of the services whose provider is this organisation', () => {
		const list = widget('org-diensten')

		expect(list.type).toBe('object-list')
		expect(list.title).toBe('Services')
		expect(list.content.schema).toBe('catalogService')
		expect(list.content.filter).toEqual({ provider: '@objectId' })
		expect(placed).toContain('org-diensten')
	})

	it('filters on a property the service schema requires, so every service has a provider to list under', () => {
		const service = register.components.schemas.catalogService

		expect(service.properties.provider.$ref).toBe(
			'#/components/schemas/organization',
		)
		expect(service.required).toContain('provider')
	})

	it('counts the same services on the stats card', () => {
		const entry = widget('org-stats-services').content.entries[0]

		expect(entry.schema).toBe('catalogService')
		expect(entry.filter).toEqual({ provider: '@objectId' })
	})
})
