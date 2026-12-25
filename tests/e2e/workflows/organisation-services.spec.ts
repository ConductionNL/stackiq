/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec coverage: openspec/specs/catalogue-services/spec.md
 * (the organisation page lists the services its organisation provides).
 *
 * The admin context seeds a supplier with two services and a second supplier
 * with one, and removes them afterwards.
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

test.describe('organisation services', () => {
	let admin: APIRequestContext
	let register = ''
	let supplier = ''
	let other = ''
	const services: string[] = []

	test.beforeAll(async () => {
		admin = await newApiContext()
		register = (await resolveConfig(admin)).register
		supplier = await createObject(admin, register, 'organization', {
			name: `Supplier ${RUN_ID}`,
			type: 'Supplier',
		})
		other = await createObject(admin, register, 'organization', {
			name: `Other ${RUN_ID}`,
			type: 'Supplier',
		})
		services.push(
			await createObject(admin, register, 'catalogService', {
				name: `Beheer ${RUN_ID}`,
				provider: supplier,
				type: ['Technical management', 'Application management'],
			}),
			await createObject(admin, register, 'catalogService', {
				name: `Training ${RUN_ID}`,
				provider: supplier,
				type: ['Training'],
			}),
			await createObject(admin, register, 'catalogService', {
				name: `Advies ${RUN_ID}`,
				provider: other,
				type: ['Implementation support'],
			}),
		)
	})

	test.afterAll(async () => {
		for (const id of services) {
			await deleteObject(admin, register, 'catalogService', id)
		}
		for (const id of [supplier, other]) {
			await deleteObject(admin, register, 'organization', id)
		}
		await admin.dispose()
	})

	// @e2e catalogue-services::the-organisation-page-lists-its-services
	test("the supplier page lists both of its services and not another supplier's", async ({
		page,
	}) => {
		await gotoAppRoute(page, `/organisaties/${supplier}`)
		const main = page.locator(APP_MAIN).first()

		// The list shows the services by their types; the name is not a column of it.
		await expect(main.getByText('Technical management')).toBeVisible({
			timeout: 30000,
		})
		await expect(main.getByText('Training', { exact: true })).toBeVisible()
		await expect(main.getByText('Implementation support')).toHaveCount(0)
	})
})
