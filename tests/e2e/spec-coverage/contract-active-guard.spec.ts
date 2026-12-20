// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * A contract becomes Active only through an approved decision (REQ-SCCD-007).
 *
 * Seeds a contract in negotiation through the objects API, asks for Active the way
 * a user's save would, and checks the refusal and the contract page: the status
 * the page shows is still In negotiation.
 *
 * @spec openspec/specs/contract-decision-delegation/spec.md#requirement-req-sccd-007-a-contract-becomes-active-only-through-an-approved-decision
 */
import type { APIRequestContext } from '@playwright/test'
import type { VoorzieningenConfig } from '../workflows/_fixtures.ts'

import { expect, test } from '@playwright/test'
import {
	createObject,
	deleteObject,
	newApiContext,
	resolveConfig,
	RUN_ID,
} from '../workflows/_fixtures.ts'
import { dismissSupportDialog, gotoAppRoute } from '../workflows/_ui.ts'

let apiCtx: APIRequestContext
let cfg: VoorzieningenConfig
const seeded: Array<[string, string]> = []
const ids: Record<string, string> = {}
const contractNumber = `${RUN_ID}-guard`

async function seed(schema: string, data: Record<string, unknown>): Promise<string> {
	const id = await createObject(apiCtx, cfg.register, schema, data)
	seeded.push([schema, id])
	return id
}

function objectsUrl(id?: string): string {
	return `/index.php/apps/openregister/api/objects/${cfg.register}/${cfg.contract_schema}${id ? `/${id}` : ''}`
}

test.beforeAll(async () => {
	apiCtx = await newApiContext()
	cfg = await resolveConfig(apiCtx)
	ids.supplier = await seed('organization', {
		name: `${RUN_ID} guard supplier`,
		type: 'Supplier',
	})
	ids.municipality = await seed('organization', {
		name: `${RUN_ID} guard municipality`,
		type: 'Municipality',
	})
	ids.app = await seed('module', {
		name: `${RUN_ID} guard application`,
		provider: ids.supplier,
	})
	ids.usage = await seed('usage', {
		module: ids.app,
		consumer: ids.municipality,
		status: 'In production',
	})
	ids.contract = await seed('catalogContract', {
		contractNumber,
		contractType: 'SLA',
		status: 'In negotiation',
		startDate: '2026-01-01',
		cost: 1200,
		costPeriod: 'Annually',
		usage: ids.usage,
	})
})

test.afterAll(async () => {
	if (!apiCtx) return
	for (const [schema, id] of seeded.reverse()) {
		await deleteObject(apiCtx, cfg.register, schema, id)
	}
	await apiCtx.dispose()
})

// @e2e contract-decision-delegation::a-user-cannot-create-an-active-contract
test('a contract cannot be saved as Active, and its page keeps saying In negotiation', async ({
	page,
}) => {
	const attempt = await apiCtx.put(objectsUrl(ids.contract), {
		data: {
			contractNumber,
			contractType: 'SLA',
			status: 'Active',
			startDate: '2026-01-01',
			cost: 1200,
			costPeriod: 'Annually',
			usage: ids.usage,
		},
		failOnStatusCode: false,
	})
	expect(attempt.ok(), `Active was accepted: ${attempt.status()}`).toBeFalsy()
	expect(attempt.status()).toBeGreaterThanOrEqual(400)
	expect(attempt.status()).toBeLessThan(500)

	const stored = await (await apiCtx.get(objectsUrl(ids.contract))).json()
	expect(stored.status).toBe('In negotiation')

	await gotoAppRoute(page, `/contracten/${ids.contract}`)
	await dismissSupportDialog(page)
	await expect(page.getByText(contractNumber).first()).toBeVisible({
		timeout: 30000,
	})
	await expect(page.getByText('In negotiation').first()).toBeVisible({
		timeout: 30000,
	})
	await expect(page.getByText('Active', { exact: true })).toHaveCount(0)
})

// @e2e contract-decision-delegation::a-user-cannot-create-an-active-contract
test('a new contract cannot be created Active', async () => {
	const number = `${RUN_ID}-new-active`
	const attempt = await apiCtx.post(objectsUrl(), {
		data: {
			contractNumber: number,
			contractType: 'SLA',
			status: 'Active',
			startDate: '2026-01-01',
			cost: 1,
			costPeriod: 'Annually',
			usage: ids.usage,
		},
		failOnStatusCode: false,
	})
	expect(attempt.ok(), `Active create accepted: ${attempt.status()}`).toBeFalsy()
	expect(attempt.status()).toBeGreaterThanOrEqual(400)
	expect(attempt.status()).toBeLessThan(500)

	const list = await (
		await apiCtx.get(
			`${objectsUrl()}?contractNumber=${encodeURIComponent(number)}`,
		)
	).json()
	expect(list.results ?? list.data ?? []).toHaveLength(0)
})

// @e2e contract-decision-delegation::decidesk-unavailable-blocks-approval
test('submitting for approval without decidesk fails and leaves the contract alone', async ({
	page,
}) => {
	const config = await (
		await apiCtx.get('/index.php/apps/stackiq/api/contracts/approval/config')
	).json()
	test.skip(
		config.configured === true,
		'decidesk is installed here; the unavailable path needs it absent',
	)

	const submit = await apiCtx.post(
		`/index.php/apps/stackiq/api/contracts/${ids.contract}/approval/submit`,
		{ failOnStatusCode: false },
	)
	expect(submit.ok(), `submit answered ${submit.status()}`).toBeFalsy()

	const stored = await (await apiCtx.get(objectsUrl(ids.contract))).json()
	expect(stored.status).toBe('In negotiation')
	expect(stored.approvalState ?? 'none').toBe('none')
	expect(stored.approvalDecisionId ?? null).toBeFalsy()

	await gotoAppRoute(page, `/contracten/${ids.contract}`)
	await dismissSupportDialog(page)
	await expect(page.getByText('In negotiation').first()).toBeVisible({
		timeout: 30000,
	})
})
