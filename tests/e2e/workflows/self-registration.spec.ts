// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * Self-registration: a visitor who is not signed in signs up an organisation
 * through the public sign-up form, and the registration lands in the admin's
 * moderation queue as pending (REQ in open-data-publishing, task 12).
 *
 * The sign-up form is the portal's (board SkPublic; decision 29 Nov 2026,
 * option b): it posts to stackiq's intake endpoint (`POST /api/intake/register`)
 * server to server. This spec posts to that endpoint as a caller with no
 * session, the way the portal's form does, and checks the moderation queue.
 * The portal page itself is covered by portaliq's own e2e. The second scenario
 * of the requirement (a generic create cannot skip the intake) is a server
 * rule, covered by PHPUnit, not here.
 *
 * Written from the change's scenario; not yet run against a live instance.
 *
 * @spec openspec/changes/archive/2026-11-30-capability-rows-the-code-does-not-yet-meet/specs/open-data-publishing/spec.md
 */
import { expect, request as playwrightRequest, test } from '@playwright/test'
import {
	BASE_URL,
	deleteObject,
	findAll,
	newApiContext,
	resolveConfig,
	RUN_ID,
} from './_fixtures.ts'

const supplier = `${RUN_ID} Leverancier B.V.`

// @e2e open-data-publishing::a-supplier-signs-up-without-an-account
test('a supplier signs up without an account and appears as pending in the moderation queue', async () => {
	// A caller with no session at all, as the portal's form posts.
	const visitor = await playwrightRequest.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
	})
	const sent = await visitor.post('/index.php/apps/stackiq/api/intake/register', {
		data: { organisation: { name: supplier, type: 'Supplier' } },
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(sent.status(), 'the intake acknowledges the registration').toBe(202)
	expect((await sent.json())?.status).toBe('pending')
	await visitor.dispose()

	// The admin finds it pending.
	const admin = await newApiContext()
	const cfg = await resolveConfig(admin)
	const found = (
		await findAll(admin, cfg.register, cfg.organisatie_schema, RUN_ID)
	).find((org) => org.name === supplier)
	expect(found, 'the registration is stored').toBeTruthy()
	expect(found?.registrationStatus).toBe('pending')

	// An anonymous caller cannot read it back.
	const anonymous = await playwrightRequest.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
	})
	const listed = await anonymous.get(
		`/index.php/apps/openregister/api/objects/${cfg.register}/${cfg.organisatie_schema}?_search=${encodeURIComponent(RUN_ID)}`,
	)
	const rows = listed.ok() ? ((await listed.json())?.results ?? []) : []
	expect((rows as Array<{ name?: string }>).map((row) => row.name)).not.toContain(
		supplier,
	)
	await anonymous.dispose()

	const id = String((found as { id?: string } | undefined)?.id ?? '')
	if (id) await deleteObject(admin, cfg.register, cfg.organisatie_schema, id)
	await admin.dispose()
})
