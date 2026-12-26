/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A connection names the API it calls, and the API's detail page lists the
 * connections that name it: the connection's `interface` is a relation to an
 * applicationInterface of application B, and the API page carries the related
 * panel that lists the objects pointing at it.
 *
 * @spec openspec/specs/application-interfaces/spec.md#requirement-req-aif-003-a-connection-can-name-the-api-it-calls
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const root = resolve(__dirname, '../..')
const read = (path) => JSON.parse(readFileSync(resolve(root, path), 'utf8'))

describe('a connection links to an API of application B', () => {
	const fragment = read('lib/Settings/register.d/application-interfaces.json')
	const connection = fragment.components.schemas.connection
	const field = connection.properties.interface

	it('the connection carries an optional interface relation to an applicationInterface', () => {
		expect(field.$ref).toBe('#/components/schemas/applicationInterface')
		expect(field.objectConfiguration).toEqual({ handling: 'related-object' })
		expect(connection.required ?? []).not.toContain('interface')
	})

	it("only the APIs of the connection's application B are offered", () => {
		expect(field['x-relation-filter']).toEqual({ module: '@object.moduleB' })
	})
})

describe('the API detail page lists the connections that name it', () => {
	const manifest = read('src/manifest.d/application-interfaces.json')
	const page = manifest.pages.find((p) => p.id === 'ApiDetail')

	it('the API page is a detail page over applicationInterface', () => {
		expect(page.type).toBe('detail')
		expect(page.config.schema).toBe('applicationInterface')
	})

	it('it places the related panel, which lists the objects that point at the API', () => {
		const related = page.config.widgets.find((w) => w.type === 'related')
		expect(related).toBeDefined()
		expect(related.title).toMatch(/connections/i)
		expect(page.config.layout.map((cell) => cell.widgetId)).toContain(related.id)
	})
})
