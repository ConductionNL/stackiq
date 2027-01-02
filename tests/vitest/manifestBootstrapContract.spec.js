/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The build-time half of the manifest contract: the validator script passes,
 * the bootstrap hands CnAppRoot clones of the frozen registries, and webpack
 * resolves `@nextcloud/axios` to its CJS entry.
 *
 * @spec openspec/specs/softwarecatalog-manifest-v1/spec.md
 */

import { spawnSync } from 'node:child_process'
import fs from 'node:fs'
import { createRequire } from 'node:module'
import os from 'node:os'
import path from 'node:path'
import { describe, expect, it } from 'vitest'

const root = path.resolve(__dirname, '../..')
const mainJs = fs.readFileSync(path.join(root, 'src/main.js'), 'utf8')

/**
 * The name a spread clone of `source` is assigned to in main.js.
 *
 * @param {string} source - the registry that is cloned.
 * @return {string|null}
 */
function cloneOf(source) {
	const match = mainJs.match(
		new RegExp(`const (\\w+) = \\{ \\.\\.\\.${source} \\}`),
	)
	return match ? match[1] : null
}

describe('manifest bootstrap contract', () => {
	// @spec openspec/specs/softwarecatalog-manifest-v1/spec.md#scenario-validator-script-exits-0
	it('the validator script exits 0 and reports zero errors', () => {
		const run = spawnSync(
			process.execPath,
			[path.join(root, 'tests/validate-manifest.js')],
			{
				cwd: root,
				encoding: 'utf8',
			},
		)
		expect(run.status, run.stderr).toBe(0)
		expect(run.stdout).toContain('Ajv validation: PASS (0 errors)')
	})

	// @spec openspec/specs/softwarecatalog-adopt-or-abstractions/spec.md#scenario-manifest-validation-fails-build
	it('the validator script exits non-zero for a manifest with a page that has no type', () => {
		const manifest = JSON.parse(
			fs.readFileSync(path.join(root, 'src/manifest.json'), 'utf8'),
		)
		delete manifest.pages[0].type
		const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'stackiq-manifest-'))
		const file = path.join(dir, 'manifest.json')
		fs.writeFileSync(file, JSON.stringify(manifest))
		try {
			const run = spawnSync(
				process.execPath,
				[path.join(root, 'tests/validate-manifest.js')],
				{
					cwd: root,
					encoding: 'utf8',
					env: { ...process.env, APP_MANIFEST_PATH: file },
				},
			)
			expect(run.status).not.toBe(0)
			expect(run.stdout + run.stderr).not.toContain('PASS (0 errors)')
		} finally {
			fs.rmSync(dir, { recursive: true, force: true })
		}
	})

	// @spec openspec/specs/softwarecatalog-manifest-v1/spec.md#scenario-defaultpagetypes-is-shallow-cloned-at-bootstrap
	it('passes a shallow clone of defaultPageTypes as pageTypes', () => {
		const clone = cloneOf('defaultPageTypes')
		expect(clone).not.toBeNull()
		expect(mainJs).toMatch(new RegExp(`pageTypes: ${clone}\\b`))
	})

	// @spec openspec/specs/softwarecatalog-manifest-v1/spec.md#scenario-customcomponents-is-shallow-cloned-at-bootstrap
	it('passes a shallow clone of customComponents as customComponents', () => {
		const clone = cloneOf('customComponents')
		expect(clone).not.toBeNull()
		expect(mainJs).toMatch(new RegExp(`customComponents: ${clone}\\b`))
	})

	// @spec openspec/specs/softwarecatalog-manifest-v1/spec.md#scenario-webpack-alias-exists
	it('aliases @nextcloud/axios$ to the CJS entry', () => {
		const webpackConfig = createRequire(import.meta.url)(
			path.join(root, 'webpack.config.js'),
		)
		expect(webpackConfig.resolve.alias['@nextcloud/axios$']).toBe(
			path.resolve(root, 'node_modules/@nextcloud/axios/dist/index.js'),
		)
	})

	// @spec openspec/specs/softwarecatalog-adopt-or-abstractions/spec.md#scenario-manifest-declares-or-dependency
	it('declares openregister as a manifest dependency', () => {
		const manifest = JSON.parse(
			fs.readFileSync(path.join(root, 'src/manifest.json'), 'utf8'),
		)
		expect(manifest.dependencies).toContain('openregister')
	})
})
