/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * Every property that points at a GEMMA `element` names the register that
 * holds elements. A picker without it searches the owning schema's own
 * register, where `element` is unknown, and answers "Schema not found".
 *
 * @spec openspec/specs/catalogue-connection-pages/spec.md
 */

import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'

const SETTINGS = path.resolve(import.meta.dirname, '../../lib/Settings')

/** Merge b into a: objects deeply, anything else replaced. */
function merge(a, b) {
	if (
		a
		&& b
		&& typeof a === 'object'
		&& typeof b === 'object'
		&& !Array.isArray(a)
		&& !Array.isArray(b)
	) {
		for (const key of Object.keys(b)) {
			a[key] = key in a ? merge(a[key], b[key]) : b[key]
		}
		return a
	}
	return b
}

function loadSchemas() {
	const base = JSON.parse(
		fs.readFileSync(
			path.join(SETTINGS, 'softwarecatalogus_register.json'),
			'utf8',
		),
	)
	const schemas = base.components.schemas
	const dir = path.join(SETTINGS, 'register.d')
	for (const file of fs
		.readdirSync(dir)
		.filter((f) => f.endsWith('.json'))
		.sort()) {
		const fragment = JSON.parse(fs.readFileSync(path.join(dir, file), 'utf8'))
		merge(schemas, fragment.components?.schemas ?? {})
	}
	return schemas
}

/** Properties in other schemas whose target is an `element`, with their effective register. */
function elementReferences(schemas) {
	const found = []
	for (const [schemaName, schema] of Object.entries(schemas)) {
		for (const [propName, prop] of Object.entries(schema.properties ?? {})) {
			const target = prop.items ?? prop
			if (String(target.$ref ?? '').endsWith('/element')) {
				found.push({
					schemaName,
					propName,
					register:
						target['x-external-register'] ?? prop['x-external-register'],
				})
			}
		}
	}
	return found
}

describe('element pickers name the register of the elements', () => {
	const schemas = loadSchemas()
	// element and model live in the vng-gemma register themselves, so their own references need nothing.
	const outside = elementReferences(schemas).filter(
		(r) => !['element', 'model'].includes(r.schemaName),
	)

	it('finds the pickers of the connection, usage, module, compliance, scenario and decision forms', () => {
		const names = outside.map((r) => `${r.schemaName}.${r.propName}`)
		expect(names).toEqual(
			expect.arrayContaining([
				'connection.nonMunicipalProvision',
				'connection.standardVersions',
				'usage.usedForReferenceComponents',
				'module.referenceComponents',
				'compliancy.standardVersion',
				'scenarioChange.referenceComponents',
				'architectureDecision.elements',
			]),
		)
	})

	it('every other element reference names the vng-gemma register', () => {
		const without = outside
			.filter((r) => r.register !== 'vng-gemma')
			.map((r) => `${r.schemaName}.${r.propName}`)
		expect(without).toEqual([])
	})
})
