/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec coverage: openspec/specs/module-compliance-assessment/spec.md
 * (a supplier's own evidence reads claimed in the matrix until a reviewer of
 * another organisation marks it verified).
 *
 * The admin context seeds a supplier organisation, its application, a
 * standard version and an evidenced claim, and removes them afterwards. The
 * matrix is opened through its shareable URL and the verification is done
 * with the Mark as verified button, as a reviewer would.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { APP_MAIN, gotoAppRoute } from '../spec-coverage/_helpers.ts'
import { createObject, deleteObject, newApiContext, resolveConfig, RUN_ID } from './_fixtures.ts'

const GEMMA_REGISTER = 'vng-gemma'

test.describe('compliance matrix verification', () => {
	let admin: APIRequestContext
	let register = ''
	let supplier = ''
	let moduleId = ''
	let standardId = ''
	let claimId = ''
	const moduleName = `Application ${RUN_ID}`

	test.beforeAll(async () => {
		admin = await newApiContext()
		register = (await resolveConfig(admin)).register
		supplier = await createObject(admin, register, 'organization', { name: `Supplier ${RUN_ID}`, type: 'Supplier' })
		moduleId = await createObject(admin, register, 'module', { name: moduleName, provider: supplier })
		standardId = await createObject(admin, GEMMA_REGISTER, 'element', {
			identifier: `std-${RUN_ID}`,
			type: 'Standard',
			properties: [],
			name: `Standard ${RUN_ID}`,
			gemmaType: 'standard_version',
		})
		claimId = await createObject(admin, register, 'compliancy', {
			module: moduleId,
			standardVersion: standardId,
			url: 'https://example.org/test-report.pdf',
		})
	})

	test.afterAll(async () => {
		for (const [reg, schema, id] of [[register, 'compliancy', claimId], [GEMMA_REGISTER, 'element', standardId], [register, 'module', moduleId], [register, 'organization', supplier]]) {
			if (id !== '') {
				await deleteObject(admin, reg, schema, id)
			}
		}
		await admin.dispose()
	})

	// @e2e module-compliance-assessment::a-suppliers-own-evidence-stays-claimed-until-a-reviewer-verifies-it
	test('a claim with evidence reads claimed until a reviewer marks it verified', async ({ page }) => {
		await gotoAppRoute(page, `/compliance-matrix?columnSource=standardVersion&standards=${standardId}`)
		const main = page.locator(APP_MAIN).first()
		const row = main.locator('tr', { hasText: moduleName })

		// The supplier's evidence alone leaves the cell claimed, not verified.
		await expect(row.getByText('Claimed', { exact: true })).toBeVisible({ timeout: 30000 })
		await expect(row.getByText('Verified', { exact: true })).toHaveCount(0)
		await expect(row.getByText(/Verified by/)).toHaveCount(0)

		// The reviewer (admin, outside the supplier organisation) chooses Mark as verified.
		await row.getByRole('button', { name: 'Mark as verified' }).click()

		// The cell now reads verified, with the reviewer's name and the date.
		await expect(row.getByText('Verified', { exact: true })).toBeVisible({ timeout: 30000 })
		const today = new Date().toLocaleDateString()
		await expect(row.getByText(`Verified by admin on ${today}`)).toBeVisible()
		await expect(row.getByText('Claimed', { exact: true })).toHaveCount(0)
	})
})
