/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An information manager records the connections an organisation runs within
 * an application in use: the usage schema takes a list of connections, and the
 * usage page lists them under Connections and services, each one opening the
 * connection page through the related-objects widget (REQ-UAP-006).
 *
 * @spec openspec/specs/application-usage-pages/spec.md#requirement-req-uap-006-a-usage-records-the-connections-the-organisation-runs-within-it
 */

import { describe, expect, it } from 'vitest'
import register from '../../lib/Settings/softwarecatalogus_register.json'
import connections from '../../src/manifest.d/connections.json'
import usages from '../../src/manifest.d/usages.json'

const page = usages.pages.find((p) => p.id === 'GebruikDetail')
const widgets = page.config.widgets
const usageConnections = register.components.schemas.usage.properties.connections

describe('the connections a usage runs', () => {
	it('are picked from the connection schema on the usage form', () => {
		expect(usageConnections.type).toBe('array')
		expect(usageConnections.items.$ref).toBe('#/components/schemas/connection')
		expect(usageConnections.items.objectConfiguration.handling).toBe('related-object')
		expect(usageConnections.visible).toBe(true)
	})

	it('are listed on the usage page under Connections and services', () => {
		const related = widgets.find((w) => w.title === 'Connections and services')
		expect(related.type).toBe('related')
		expect(page.config.layout.some((cell) => cell.widgetId === related.id)).toBe(
			true,
		)
	})

	it('open the connection page when clicked', () => {
		const detail = connections.pages.find((p) => p.id === 'KoppelingDetail')
		expect(detail.type).toBe('detail')
		expect(detail.route).toMatch(/:id$/)
		expect(detail.config.schema).toBe('connection')
	})
})
