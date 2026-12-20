/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec coverage: openspec/specs/module-compliance-assessment/spec.md
 * (a buyer browses the standards and opens a standard to see the claims on it).
 *
 * The admin context seeds one standard in the GEMMA register, two applications
 * with a claim on it and one application with a claim on another standard,
 * and removes them afterwards.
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

const GEMMA_REGISTER = 'vng-gemma'

test.describe('standards pages', () => {
	let admin: APIRequestContext
	let register = ''
	let standardId = ''
	let otherStandardId = ''
	const modules: string[] = []
	const claims: string[] = []
	const standardName = `StUF-ZKN ${RUN_ID}`
	const otherName = `Other standard ${RUN_ID}`
	const thema = `Zaken ${RUN_ID}`

	/**
	 * Seed one standard element in the GEMMA register.
	 *
	 * @param name      The standard name.
	 * @param gemmaThema The theme.
	 * @return The element uuid.
	 */
	async function standard(name: string, gemmaThema: string): Promise<string> {
		return await createObject(admin, GEMMA_REGISTER, 'element', {
			identifier: `std-${name}`.replace(/\s+/g, '-'),
			type: 'Standard',
			properties: [],
			name,
			gemmaType: 'standaard',
			gemmaThema,
			gemmaStatus: 'Verplicht',
		})
	}

	/**
	 * Seed an application with a claim on a standard, named by the standard's name.
	 *
	 * @param name         The application name.
	 * @param standardName The claimed standard's name.
	 */
	async function claimed(name: string, claimedStandard: string): Promise<void> {
		const moduleId = await createObject(admin, register, 'module', { name })
		modules.push(moduleId)
		claims.push(
			await createObject(admin, register, 'compliancy', {
				module: moduleId,
				standardGemma: claimedStandard,
				url: 'https://example.org/report.pdf',
			}),
		)
	}

	test.beforeAll(async () => {
		admin = await newApiContext()
		register = (await resolveConfig(admin)).register
		standardId = await standard(standardName, thema)
		otherStandardId = await standard(otherName, thema)
		await claimed(`Zaaksysteem ${RUN_ID}`, standardName)
		await claimed(`Archief ${RUN_ID}`, standardName)
		await claimed(`Elders ${RUN_ID}`, otherName)
	})

	test.afterAll(async () => {
		for (const id of claims) {
			await deleteObject(admin, register, 'compliancy', id)
		}
		for (const id of modules) {
			await deleteObject(admin, register, 'module', id)
		}
		for (const id of [standardId, otherStandardId]) {
			if (id !== '') {
				await deleteObject(admin, GEMMA_REGISTER, 'element', id)
			}
		}
		await admin.dispose()
	})

	// @e2e module-compliance-assessment::a-buyer-browses-the-standards
	test('the standards list shows a standard with its theme and status', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/standaarden')
		const row = page
			.locator(APP_MAIN)
			.first()
			.locator('tr', { hasText: standardName })

		await expect(row).toBeVisible({ timeout: 30000 })
		await expect(row.getByText(thema)).toBeVisible()
		await expect(row.getByText('Verplicht')).toBeVisible()
	})

	// @e2e module-compliance-assessment::a-standard-lists-its-claims
	test('a standard page lists the claims on it with their application', async ({
		page,
	}) => {
		await gotoAppRoute(page, `/standaarden/${standardId}`)
		const main = page.locator(APP_MAIN).first()

		await expect(main.getByText(`Zaaksysteem ${RUN_ID}`)).toBeVisible({
			timeout: 30000,
		})
		await expect(main.getByText(`Archief ${RUN_ID}`)).toBeVisible()
		// A claim on another standard stays out.
		await expect(main.getByText(`Elders ${RUN_ID}`)).toHaveCount(0)
	})
})
