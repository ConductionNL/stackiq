/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec coverage: openspec/specs/suite-wizard/spec.md
 * (a suite's detail page lists its attached applications, and an application's
 * detail page shows the suite it belongs to).
 *
 * The admin context seeds one suite with two applications and one application
 * outside it, and removes them afterwards.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { APP_MAIN, gotoAppRoute } from '../spec-coverage/_helpers.ts'
import {
	createObject,
	deleteObject,
	newApiContext,
	resolveConfig,
	RUN_ID,
} from './_fixtures.ts'

test.describe('suite pages', () => {
	let admin: APIRequestContext
	let register = ''
	let suiteId = ''
	let firstId = ''
	let secondId = ''
	let outsideId = ''
	const suiteName = `Suite ${RUN_ID}`

	test.beforeAll(async () => {
		admin = await newApiContext()
		register = (await resolveConfig(admin)).register
		firstId = await createObject(admin, register, 'module', {
			name: `Mail ${RUN_ID}`,
		})
		secondId = await createObject(admin, register, 'module', {
			name: `Agenda ${RUN_ID}`,
		})
		outsideId = await createObject(admin, register, 'module', {
			name: `Elsewhere ${RUN_ID}`,
		})
		suiteId = await createObject(admin, register, 'suite', {
			name: suiteName,
			shortDescription: `Office suite ${RUN_ID}`,
			applications: [firstId, secondId],
		})
	})

	test.afterAll(async () => {
		await deleteObject(admin, register, 'suite', suiteId)
		for (const id of [firstId, secondId, outsideId]) {
			await deleteObject(admin, register, 'module', id)
		}
		await admin.dispose()
	})

	// @e2e suite-wizard::opening-a-suite-shows-its-attached-applications
	test('a suite page shows its data and lists both attached applications', async ({
		page,
	}) => {
		await gotoAppRoute(page, `/suites/${suiteId}`)
		const main = page.locator(APP_MAIN).first()

		await expect(main.getByText(`Office suite ${RUN_ID}`)).toBeVisible({
			timeout: 30000,
		})
		await expect(main.getByText(`Mail ${RUN_ID}`)).toBeVisible()
		await expect(main.getByText(`Agenda ${RUN_ID}`)).toBeVisible()
		await expect(main.getByText(`Elsewhere ${RUN_ID}`)).toHaveCount(0)

		await main.getByText(`Mail ${RUN_ID}`).click()
		await expect(page).toHaveURL(new RegExp(`/modules/${firstId}`), {
			timeout: 30000,
		})
	})

	// @e2e suite-wizard::a-modules-detail-page-shows-the-suite-it-belongs-to
	test('an application page shows the suite that includes it', async ({
		page,
	}) => {
		await gotoAppRoute(page, `/modules/${firstId}`)
		await expect(
			page.locator(APP_MAIN).first().getByText(suiteName),
		).toBeVisible({ timeout: 30000 })

		await gotoAppRoute(page, `/modules/${outsideId}`)
		await expect(
			page.locator(APP_MAIN).first().getByText(`Elsewhere ${RUN_ID}`).first(),
		).toBeVisible({ timeout: 30000 })
		await expect(
			page.locator(APP_MAIN).first().getByText(suiteName),
		).toHaveCount(0)
	})
})
