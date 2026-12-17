/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec coverage: openspec/specs/catalog-ratings/spec.md (module and dienst
 * detail pages show an aggregate rating computed only from approved reviews).
 *
 * The admin context creates two throwaway modules and the reviews, moderates
 * them, and removes everything again. The aggregate itself is read anonymously,
 * as a public catalogue page reads it.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import {
	BASE_URL,
	createObject,
	deleteObject,
	newApiContext,
	resolveConfig,
	RUN_ID,
} from './_fixtures.ts'

const REVIEW = 'software-review'
const MODULE = 'module'

/**
 * The aggregate for one module, read without credentials.
 *
 * @param moduleId The module uuid.
 * @return The answered average and count.
 */
async function aggregateOf(
	moduleId: string,
): Promise<{ average: number | null; count: number }> {
	const anon = await playwrightRequest.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
	})
	const res = await anon.get(
		`/index.php/apps/stackiq/api/reviews/aggregate?subjectType=module&subjectId=${moduleId}`,
	)
	expect(res.status(), await res.text()).toBe(200)
	const body = await res.json()
	await anon.dispose()

	return { average: body.average, count: body.count }
}

test.describe('review aggregate', () => {
	let admin: APIRequestContext
	let register = ''
	let rated = ''
	let unrated = ''
	const reviews: string[] = []

	/**
	 * Create one review of a module in a moderation status.
	 *
	 * @param moduleId The module uuid.
	 * @param rating   The rating.
	 * @param status   The moderation status to leave it in.
	 */
	async function review(
		moduleId: string,
		rating: number,
		status: 'pending' | 'approved' | 'rejected',
	): Promise<void> {
		const id = await createObject(admin, register, REVIEW, {
			name: `Review ${RUN_ID} ${rating}`,
			rating,
			modules: [moduleId],
		})
		reviews.push(id)
		if (status !== 'pending') {
			const moderated = await admin.patch(
				`/index.php/apps/openregister/api/objects/${register}/${REVIEW}/${id}`,
				{ data: { status } },
			)
			expect(moderated.ok(), await moderated.text()).toBe(true)
			expect((await moderated.json()).status).toBe(status)
		}
	}

	test.beforeAll(async () => {
		admin = await newApiContext()
		register = (await resolveConfig(admin)).register
		rated = await createObject(admin, register, MODULE, {
			name: `Rated module ${RUN_ID}`,
		})
		unrated = await createObject(admin, register, MODULE, {
			name: `Unrated module ${RUN_ID}`,
		})
		await review(rated, 8, 'approved')
		await review(rated, 2, 'pending')
		await review(unrated, 3, 'pending')
		await review(unrated, 9, 'rejected')
	})

	test.afterAll(async () => {
		for (const id of reviews) {
			await deleteObject(admin, register, REVIEW, id)
		}
		for (const id of [rated, unrated]) {
			if (id !== '') {
				await deleteObject(admin, register, MODULE, id)
			}
		}
		await admin.dispose()
	})

	// @e2e openspec/specs/catalog-ratings/spec.md#scenario-aggregate-reflects-only-approved-reviews
	test('the aggregate counts only the approved review', async () => {
		expect(await aggregateOf(rated)).toEqual({ average: 8, count: 1 })
	})

	// @e2e openspec/specs/catalog-ratings/spec.md#scenario-aggregate-with-no-approved-reviews
	test('a module without approved reviews answers a null average and a count of 0', async () => {
		expect(await aggregateOf(unrated)).toEqual({ average: null, count: 0 })
	})
})
