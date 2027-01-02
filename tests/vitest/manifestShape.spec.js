/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The shape half of the manifest contract: what src/manifest.json declares
 * about its schema, version, page types, sentinel registers, custom pages and
 * where settings live.
 *
 * @spec openspec/specs/softwarecatalog-manifest-v1/spec.md
 */

import { spawnSync } from 'node:child_process'
import fs from 'node:fs'
import os from 'node:os'
import path from 'node:path'
import { describe, expect, it } from 'vitest'

const root = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(root, 'src/manifest.json'), 'utf8'),
)
const page = (id) => manifest.pages.find((p) => p.id === id)
const customSource = fs.readFileSync(
	path.join(root, 'src/customComponents.js'),
	'utf8',
)

/**
 * The names the default export of src/customComponents.js registers: the
 * shorthand entries of its exported object literal.
 *
 * @return {Set<string>}
 */
function registeredComponents() {
	const body = customSource.slice(customSource.indexOf('export default {'))
	const names = new Set()
	for (const match of body.matchAll(/^\t(\w+),?$/gm)) {
		names.add(match[1])
	}
	for (const match of body.matchAll(/^\t(\w+):/gm)) {
		names.add(match[1])
	}
	return names
}

/**
 * Run tests/validate-manifest.js on a copy of the shipped manifest in which
 * `mutate` changed one page, so a failure names that page.
 *
 * @param {(copy: object) => void} mutate - changes the copy in place.
 * @return {import('node:child_process').SpawnSyncReturns<string>}
 */
function validateCopy(mutate = () => {}) {
	const copy = JSON.parse(JSON.stringify(manifest))
	mutate(copy)
	const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'stackiq-manifest-'))
	const file = path.join(dir, 'manifest.json')
	fs.writeFileSync(file, JSON.stringify(copy))
	try {
		return spawnSync(
			process.execPath,
			[path.join(root, 'tests/validate-manifest.js')],
			{
				cwd: root,
				encoding: 'utf8',
				env: { ...process.env, APP_MANIFEST_PATH: file },
			},
		)
	} finally {
		fs.rmSync(dir, { recursive: true, force: true })
	}
}

describe('manifest shape', () => {
	// @spec openspec/specs/softwarecatalog-manifest-v1/spec.md#scenario-manifest-exists-at-the-canonical-path
	it('ships src/manifest.json on the v2 schema with openregister as its dependency', () => {
		expect(manifest.$schema).toMatch(
			/nextcloud-vue\/.*app-manifest-v2\.schema\.json$/,
		)
		expect(manifest.version).toMatch(/^\d+\.\d+\.\d+$/)
		expect(manifest.dependencies).toEqual(['openregister'])
	})

	// @spec openspec/specs/softwarecatalog-manifest-v1/spec.md#scenario-version-is-100
	it('the manifest version is a semantic version of at least 1.0.0', () => {
		const [major] = manifest.version.split('.').map(Number)
		expect(major).toBeGreaterThanOrEqual(1)
	})

	// @spec openspec/specs/softwarecatalog-manifest-v1/spec.md#scenario-contactpersonen-index-validates-with-sentinel-register
	it('the Contactpersonen index uses the sentinel register and validates on its own', () => {
		const contacts = page('Contactpersonen')
		expect(contacts.type).toBe('index')
		expect(contacts.config.register).toBe('@resolve:voorzieningen_register')
		expect(contacts.config.schema).toBe('contactPerson')
		expect(Array.isArray(contacts.config.columns)).toBe(true)
		const run = validateCopy()
		expect(run.status, run.stdout + run.stderr).toBe(0)
		expect(run.stdout).toContain('PASS (0 errors)')
	})

	// @spec openspec/specs/softwarecatalog-manifest-v1/spec.md#scenario-all-six-index-pages-use-the-sentinel
	it('every schema-backed index page declares a sentinel register, a schema and columns', () => {
		const indexes = manifest.pages.filter(
			(p) => p.type === 'index' && p.config?.schema,
		)
		expect(indexes.map((p) => p.id)).toEqual(
			expect.arrayContaining([
				'Contactpersonen',
				'Contracten',
				'Standaarden',
				'Reviews',
				'Komplianties',
				'Moduleversies',
			]),
		)
		for (const index of indexes) {
			const expected =
				index.id === 'Standaarden'
					? '@resolve:amef_register'
					: '@resolve:voorzieningen_register'
			expect(index.config.register, index.id).toBe(expected)
			expect(Array.isArray(index.config.columns), index.id).toBe(true)
		}
	})

	// @spec openspec/specs/softwarecatalog-manifest-v1/spec.md#scenario-contractdetail-dispatches-via-detail-with-sidebartabs
	it('ContractDetail is a detail page on the catalogContract schema and validates', () => {
		const detail = page('ContractDetail')
		expect(detail.type).toBe('detail')
		expect(detail.route).toBe('/contracten/:id')
		expect(detail.config.register).toBe('@resolve:voorzieningen_register')
		expect(detail.config.schema).toBe('catalogContract')
		const run = validateCopy()
		expect(run.status, run.stdout + run.stderr).toBe(0)
		expect(run.stdout).toContain('PASS (0 errors)')
	})

	// @spec openspec/specs/softwarecatalog-manifest-v1/spec.md#scenario-exactly-two-custom-pages
	it('Organisaties and Dashboard are no longer custom pages', () => {
		expect(page('Organisaties').type).toBe('index')
		expect(page('Dashboard').type).toBe('dashboard')
	})

	// @spec openspec/specs/softwarecatalog-manifest-v1/spec.md#scenario-custom-pages-reference-customcomponents-entries
	it('every custom page names a component registered in customComponents.js', () => {
		const registry = registeredComponents()
		const customs = manifest.pages.filter((p) => p.type === 'custom')
		expect(customs.length).toBeGreaterThan(0)
		for (const custom of customs) {
			expect(registry.has(custom.component), custom.id).toBe(true)
		}
	})

	// @spec openspec/specs/softwarecatalog-manifest-v1/spec.md#scenario-settings-declares-typesettings-and-delegates-to-custom-registry
	it('settings live in the Nextcloud admin section, not in a manifest page', () => {
		expect(manifest.pages.some((p) => p.type === 'settings')).toBe(false)
		const info = fs.readFileSync(path.join(root, 'appinfo/info.xml'), 'utf8')
		expect(info).toContain('<admin>OCA\\Stackiq\\Settings\\StackiqAdmin</admin>')
		expect(info).toContain(
			'<admin-section>OCA\\Stackiq\\Sections\\StackiqAdmin</admin-section>',
		)
		expect(registeredComponents().has('StackiqSettingsPage')).toBe(true)
	})

	// @spec openspec/specs/softwarecatalog-manifest-v1/spec.md#scenario-no-literal-voorzieningen-register-slug
	it('no index or detail page names a literal register slug', () => {
		const withRegister = manifest.pages.filter(
			(p) =>
				['index', 'detail'].includes(p.type)
				&& p.config?.register !== undefined,
		)
		expect(withRegister.length).toBeGreaterThan(10)
		for (const entry of withRegister) {
			expect(entry.config.register, entry.id).toMatch(/^@resolve:/)
		}
	})
})
