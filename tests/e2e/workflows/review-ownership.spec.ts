/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec coverage: openspec/specs/catalog-ratings/spec.md (a catalogue user who
 * is not the author cannot update or delete someone else's review).
 *
 * Two throwaway catalogue users: the author and a colleague. The review is
 * approved first, so the colleague can read it and the refusals below are
 * the update and delete rules, not read visibility.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import {
	BASE_URL,
	deleteObject,
	newApiContext,
	resolveConfig,
	RUN_ID,
} from './_fixtures.ts'

const REVIEW = 'software-review'
const GROUP = 'software-catalog-users'
const PASSWORD = `E2e-${RUN_ID}-Pw!9`
const AUTHOR = `${RUN_ID}-owner`.slice(0, 60)
const COLLEAGUE = `${RUN_ID}-peer`.slice(0, 60)

/**
 * An API context acting as one user only.
 *
 * @param userId The user id.
 * @return The context; the caller disposes it.
 */
async function userApi(userId: string): Promise<APIRequestContext> {
	return await playwrightRequest.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
		httpCredentials: { username: userId, password: PASSWORD, send: 'always' },
		extraHTTPHeaders: { 'OCS-APIREQUEST': 'true' },
	})
}

test.describe('review ownership', () => {
	let admin: APIRequestContext
	let author: APIRequestContext
	let colleague: APIRequestContext
	let register = ''
	let reviewId = ''
	let path = ''

	test.beforeAll(async () => {
		admin = await newApiContext()
		register = (await resolveConfig(admin)).register
		for (const userId of [AUTHOR, COLLEAGUE]) {
			const created = await admin.post('/ocs/v2.php/cloud/users?format=json', {
				form: { userid: userId, password: PASSWORD, 'groups[]': GROUP },
			})
			expect(created.ok(), `creating ${userId}: ${await created.text()}`).toBe(
				true,
			)
		}
		author = await userApi(AUTHOR)
		colleague = await userApi(COLLEAGUE)

		const created = await author.post(
			`/index.php/apps/openregister/api/objects/${register}/${REVIEW}`,
			{
				data: { name: `Owned review ${RUN_ID}`, rating: 5 },
			},
		)
		expect(created.ok(), await created.text()).toBe(true)
		const body = await created.json()
		reviewId = String(body?.id ?? body?.['@self']?.id ?? '')
		path = `/index.php/apps/openregister/api/objects/${register}/${REVIEW}/${reviewId}`

		const approved = await admin.patch(path, { data: { status: 'approved' } })
		expect(approved.ok(), await approved.text()).toBe(true)
		expect((await colleague.get(path)).status()).toBe(200)
	})

	test.afterAll(async () => {
		if (reviewId !== '') {
			await deleteObject(admin, register, REVIEW, reviewId)
		}
		await author.dispose()
		await colleague.dispose()
		for (const userId of [AUTHOR, COLLEAGUE]) {
			await admin.delete(`/ocs/v2.php/cloud/users/${userId}?format=json`)
		}
		await admin.dispose()
	})

	/**
	 * The stored long description, as the admin reads it.
	 *
	 * @return The value.
	 */
	async function longDescription(): Promise<unknown> {
		return (await (await admin.get(path)).json()).longDescription
	}

	// @e2e openspec/specs/catalog-ratings/spec.md#scenario-the-author-edits-their-own-review
	test('the author edits their own review', async () => {
		const text = `Edited by the author ${RUN_ID}`
		const res = await author.patch(path, { data: { longDescription: text } })
		expect(res.status(), await res.text()).toBe(200)
		expect(await longDescription()).toBe(text)
	})

	// @e2e openspec/specs/catalog-ratings/spec.md#scenario-a-non-author-non-admin-user-cannot-edit-another-users-review
	test('a colleague cannot edit the review', async () => {
		const before = await longDescription()
		const res = await colleague.patch(path, {
			data: { longDescription: `Hijacked ${RUN_ID}` },
		})
		expect(res.status()).toBe(403)
		expect(await longDescription()).toEqual(before)
	})

	// @e2e openspec/specs/catalog-ratings/spec.md#scenario-a-regular-catalog-user-cannot-delete-another-users-review
	test('a colleague cannot delete the review', async () => {
		const res = await colleague.delete(path)
		expect(res.status()).toBe(403)
		expect((await admin.get(path)).status()).toBe(200)
	})
})
