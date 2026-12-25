/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec coverage: openspec/specs/catalog-ratings/spec.md (submission through
 * POST /api/reviews: authentication, server-bound author, pending on arrival;
 * public reads limited to approved reviews).
 *
 * One throwaway catalogue user submits; anonymous contexts read; the admin
 * context only creates and removes the user, the module and the reviews.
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
const GROUP = 'software-catalog-users'
const PASSWORD = `E2e-${RUN_ID}-Pw!9`
const SUBMITTER = `${RUN_ID}-rater`.slice(0, 60)
const DISPLAY_NAME = `Rater ${RUN_ID}`

/**
 * An API context with no credentials at all.
 *
 * @return The context; the caller disposes it.
 */
async function anonymousApi(): Promise<APIRequestContext> {
	return await playwrightRequest.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
	})
}

test.describe('review submission', () => {
	let admin: APIRequestContext
	let submitter: APIRequestContext
	let register = ''
	let moduleId = ''
	const reviews: string[] = []

	/**
	 * Submit one review of the module as the catalogue user.
	 *
	 * @param review The review payload as a client sends it.
	 * @return The stored review's uuid.
	 */
	async function submit(review: Record<string, unknown>): Promise<string> {
		const res = await submitter.post('/index.php/apps/stackiq/api/reviews', {
			data: { subjectType: 'module', subjectId: moduleId, review },
		})
		expect(res.ok(), await res.text()).toBe(true)
		const body = await res.json()
		expect(body.status).toBe('pending')
		reviews.push(String(body.uuid))

		return String(body.uuid)
	}

	/**
	 * The stored review, as the admin reads it.
	 *
	 * @param id The review uuid.
	 * @return The stored object.
	 */
	async function stored(id: string): Promise<Record<string, unknown>> {
		const res = await admin.get(
			`/index.php/apps/openregister/api/objects/${register}/${REVIEW}/${id}`,
		)
		expect(res.status()).toBe(200)

		return await res.json()
	}

	/**
	 * Whether an anonymous reader sees the review, directly and in the list.
	 *
	 * @param id   The review uuid.
	 * @param name The review name.
	 * @return The direct status and whether the list names it.
	 */
	async function publicView(
		id: string,
		name: string,
	): Promise<{ direct: number; listed: boolean }> {
		const anon = await anonymousApi()
		const direct = await anon.get(
			`/index.php/apps/openregister/api/objects/${register}/${REVIEW}/${id}`,
		)
		const list = await anon.get(
			`/index.php/apps/openregister/api/objects/${register}/${REVIEW}?_limit=500`,
		)
		const rows = list.ok()
			? (((await list.json())?.results ?? []) as Array<
					Record<string, unknown>
				>)
			: []
		await anon.dispose()

		return {
			direct: direct.status(),
			listed: rows.some((row) => row.name === name),
		}
	}

	/**
	 * Moderate a review as the admin.
	 *
	 * @param id     The review uuid.
	 * @param status The moderation decision.
	 */
	async function moderate(
		id: string,
		status: 'approved' | 'rejected',
	): Promise<void> {
		const res = await admin.patch(
			`/index.php/apps/openregister/api/objects/${register}/${REVIEW}/${id}`,
			{ data: { status } },
		)
		expect(res.ok(), await res.text()).toBe(true)
	}

	test.beforeAll(async () => {
		admin = await newApiContext()
		register = (await resolveConfig(admin)).register
		const created = await admin.post('/ocs/v2.php/cloud/users?format=json', {
			form: {
				userid: SUBMITTER,
				password: PASSWORD,
				displayName: DISPLAY_NAME,
				'groups[]': GROUP,
			},
		})
		expect(created.ok(), await created.text()).toBe(true)
		submitter = await playwrightRequest.newContext({
			baseURL: BASE_URL,
			storageState: { cookies: [], origins: [] },
			httpCredentials: {
				username: SUBMITTER,
				password: PASSWORD,
				send: 'always',
			},
			extraHTTPHeaders: { 'OCS-APIREQUEST': 'true' },
		})
		moduleId = await createObject(admin, register, 'module', {
			name: `Reviewed module ${RUN_ID}`,
		})
	})

	test.afterAll(async () => {
		for (const id of reviews) {
			await deleteObject(admin, register, REVIEW, id)
		}
		if (moduleId !== '') {
			await deleteObject(admin, register, 'module', moduleId)
		}
		await submitter.dispose()
		await admin.delete(`/ocs/v2.php/cloud/users/${SUBMITTER}?format=json`)
		await admin.dispose()
	})

	// @e2e openspec/specs/catalog-ratings/spec.md#scenario-an-authenticated-catalog-user-can-submit-a-review
	// @e2e openspec/specs/catalog-ratings/spec.md#scenario-a-submission-lands-pending-and-is-not-yet-public
	test('a catalogue user submits a review, it lands pending and stays out of public reads', async () => {
		const name = `Submitted ${RUN_ID}`
		const id = await submit({ name, rating: 7, status: 'approved' })

		expect((await stored(id)).status).toBe('pending')
		const view = await publicView(id, name)
		expect([403, 404]).toContain(view.direct)
		expect(view.listed).toBe(false)
	})

	// @e2e openspec/specs/catalog-ratings/spec.md#scenario-an-unauthenticated-request-cannot-create-a-review
	test('an unauthenticated submission is refused and stores nothing', async () => {
		const name = `Anonymous ${RUN_ID}`
		const anon = await anonymousApi()
		const res = await anon.post('/index.php/apps/stackiq/api/reviews', {
			data: {
				subjectType: 'module',
				subjectId: moduleId,
				review: { name, rating: 5 },
			},
		})
		await anon.dispose()
		expect([401, 403]).toContain(res.status())

		const list = await admin.get(
			`/index.php/apps/openregister/api/objects/${register}/${REVIEW}?_limit=500`,
		)
		const rows = ((await list.json())?.results ?? []) as Array<
			Record<string, unknown>
		>
		expect(rows.some((row) => row.name === name)).toBe(false)
	})

	// @e2e openspec/specs/catalog-ratings/spec.md#scenario-the-stored-review-carries-the-authenticated-users-name
	test("the stored review carries the submitter's display name", async () => {
		const id = await submit({ name: `Named ${RUN_ID}`, rating: 6 })
		expect((await stored(id)).auteur).toBe(DISPLAY_NAME)
	})

	// @e2e openspec/specs/catalog-ratings/spec.md#scenario-a-client-supplied-author-is-ignored
	test('a client-supplied author is replaced by the submitter', async () => {
		const id = await submit({
			name: `Spoofed ${RUN_ID}`,
			rating: 6,
			auteur: 'Someone Else',
		})
		expect((await stored(id)).auteur).toBe(DISPLAY_NAME)
	})

	// @e2e openspec/specs/catalog-ratings/spec.md#scenario-an-approved-review-is-publicly-readable
	// @e2e openspec/specs/catalog-ratings/spec.md#scenario-a-pending-review-is-not-publicly-readable
	// @e2e openspec/specs/catalog-ratings/spec.md#scenario-a-rejected-review-is-not-publicly-readable
	test('anonymous readers see an approved review, not a pending or rejected one', async () => {
		const approved = `Approved ${RUN_ID}`
		const pending = `Pending ${RUN_ID}`
		const rejected = `Rejected ${RUN_ID}`
		const approvedId = await submit({ name: approved, rating: 9 })
		const pendingId = await submit({ name: pending, rating: 4 })
		const rejectedId = await submit({ name: rejected, rating: 3 })
		await moderate(approvedId, 'approved')
		await moderate(rejectedId, 'rejected')

		expect(await publicView(approvedId, approved)).toEqual({
			direct: 200,
			listed: true,
		})
		for (const [id, name] of [
			[pendingId, pending],
			[rejectedId, rejected],
		]) {
			const view = await publicView(id, name)
			expect([403, 404]).toContain(view.direct)
			expect(view.listed).toBe(false)
		}
	})
})
