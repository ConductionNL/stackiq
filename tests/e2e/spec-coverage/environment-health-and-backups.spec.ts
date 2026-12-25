// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * Environment health and back-ups: a workplace check is stored with its
 * client, thirty days with one outage read as 99.88%, the back-up policy and
 * the last restore test come back as recorded, and a self-hosted environment
 * gets no back-up rows.
 *
 * Rows are seeded through the OpenRegister objects API (the call a probe or
 * the platform makes) and removed afterwards. The stale rule and the incident
 * writer are covered by tests/Unit/Service/Environment.
 *
 * @spec openspec/specs/environment-health-and-backups/spec.md
 */
import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute } from './_helpers.ts'

const OBJECTS = '/index.php/apps/openregister/api/objects/stackiq'
const HEALTH = '/index.php/apps/stackiq/api/environments'
const RUN = Date.now().toString(36)
const CLIENT = '0b5f4c1e-6a59-4a0b-9d3f-3f6a2a2b1c01'

/**
 * The request token of the loaded app page, which every write needs.
 *
 * @param page The page.
 * @return The token.
 */
async function requestToken(page: Page): Promise<string> {
	return page.evaluate(
		() =>
			(window as unknown as { OC?: { requestToken?: string } }).OC
				?.requestToken ?? '',
	)
}

/**
 * The id of an object as the objects API returns it.
 *
 * @param object The object.
 * @return The id.
 */
function idOf(object: Record<string, unknown>): string {
	const self = (object['@self'] ?? {}) as Record<string, unknown>
	return String(object.id ?? self.id ?? object.uuid ?? '')
}

/**
 * A date a number of days before today, as YYYY-MM-DD (UTC).
 *
 * @param days Days back.
 * @return The date.
 */
function daysAgo(days: number): string {
	const date = new Date()
	date.setUTCDate(date.getUTCDate() - days)
	return date.toISOString().slice(0, 10)
}

/**
 * The health endpoint's answer for an environment, read as the app reads it.
 *
 * @param page The page.
 * @param env The environment id.
 * @param days The period in days.
 * @return The answer.
 */
async function readHealth(
	page: Page,
	env: string,
	days = 30,
): Promise<Record<string, any>> {
	const res = await page.request.get(`${HEALTH}/${env}/health?days=${days}`, {
		headers: { requesttoken: await requestToken(page) },
	})
	expect(res.status(), await res.text()).toBe(200)
	return res.json()
}

/**
 * Open an environment page and bring one widget into view (the grid renders a
 * widget's content only once it is on screen).
 *
 * @param page The page.
 * @param env The environment id.
 * @param widget The widget id.
 * @return The widget.
 */
async function widgetOn(page: Page, env: string, widget: string): Promise<Locator> {
	await gotoAppRoute(page, `/omgevingen/${env}`)
	const group = page.locator('main').getByRole('group', { name: widget })
	await group.scrollIntoViewIfNeeded()
	return group
}

test.describe('environment health and back-ups', () => {
	const created: Array<[string, string]> = []

	/**
	 * Create one object and remember it for cleanup.
	 *
	 * @param page The page.
	 * @param schema The schema slug.
	 * @param fields The object.
	 * @return Its id.
	 */
	async function create(
		page: Page,
		schema: string,
		fields: Record<string, unknown>,
	): Promise<string> {
		const res = await page.request.post(`${OBJECTS}/${schema}`, {
			headers: { requesttoken: await requestToken(page) },
			data: fields,
		})
		expect(res.ok(), await res.text()).toBe(true)
		const id = idOf(await res.json())
		expect(id).not.toBe('')
		created.push([schema, id])
		return id
	}

	/**
	 * An active hosted environment of a client.
	 *
	 * @param page The page.
	 * @param name The name.
	 * @param fields Fields over the defaults.
	 * @return Its id.
	 */
	async function environment(
		page: Page,
		name: string,
		fields: Record<string, unknown> = {},
	): Promise<string> {
		return create(page, 'environment', {
			name: `${name} ${RUN}`,
			host: `${name.toLowerCase()}-${RUN}.commonground.nu`,
			kind: 'instance',
			status: 'active',
			client: CLIENT,
			clientName: `Gemeente ${name} ${RUN}`,
			...fields,
		})
	}

	test.afterEach(async ({ page }) => {
		const token = await requestToken(page).catch(() => '')
		for (const [schema, id] of created.splice(0).reverse()) {
			await page.request
				.delete(`${OBJECTS}/${schema}/${id}`, {
					headers: { requesttoken: token },
				})
				.catch(() => {})
		}
	})

	// @e2e environment-health-and-backups::a-passing-workplace-check-is-stored
	test('a passing workplace check is stored with its client and shown on the page', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/omgevingen')
		const env = await environment(page, 'Noorderwaard')
		const id = await create(page, 'environmentCheck', {
			environment: env,
			client: 'forged',
			service: 'workplace',
			state: 'ok',
			text: `212 ms ${RUN}`,
			latencyMs: 212,
			checkedAt: '2026-12-13T09:12:00+01:00',
			expectedIntervalMinutes: 5,
		})

		const stored = await (
			await page.request.get(`${OBJECTS}/environmentCheck/${id}`)
		).json()
		expect([stored.state, stored.latencyMs, stored.client]).toEqual([
			'ok',
			212,
			CLIENT,
		])

		const widget = await widgetOn(page, env, 'env-health')
		const row = widget.getByRole('row').filter({ hasText: `212 ms ${RUN}` })
		await expect(row).toBeVisible()
		await expect(row).toContainText('workplace')
		await expect(row).toContainText('ok')
	})

	// @e2e environment-health-and-backups::one-outage-in-thirty-days
	test('thirty days with one outage of 50 minutes read as 99.88%', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/omgevingen')
		const env = await environment(page, 'Zuiddrecht')
		for (let back = 1; back <= 30; back++) {
			const outage = back === 17
			await create(page, 'availabilityDay', {
				environment: env,
				date: daysAgo(back),
				uptimePercent: outage ? 96.53 : 100,
				downMinutes: outage ? 50 : 0,
				incidents: outage
					? [
							{
								startedAt: `${daysAgo(back)}T14:10:00+01:00`,
								minutes: 50,
								text: `Storing zoekserver ${RUN}`,
							},
						]
					: [],
				basis: 'probe',
			})
		}

		const health = await readHealth(page, env, 30)
		expect(health.availability.knownDays).toBe(30)
		expect(health.availability.uptimePercent).toBe(99.88)
		expect(health.availability.incidents).toHaveLength(1)
		expect(health.availability.incidents[0]).toMatchObject({
			minutes: 50,
			date: daysAgo(17),
		})

		const widget = await widgetOn(page, env, 'env-availability')
		await expect(
			widget.getByRole('row').filter({ hasText: '96.53' }),
		).toContainText('50')
	})

	// @e2e environment-health-and-backups::the-policy-is-shown-as-recorded
	test('the back-up policy comes back as recorded', async ({ page }) => {
		await gotoAppRoute(page, '/omgevingen')
		const policy = {
			backupSchedule: 'daily',
			backupRetention: '30 days',
			backupLocation: `second data centre in NL ${RUN}`,
			backupEncrypted: true,
			restoreTargetHours: 4,
		}
		const env = await environment(page, 'Zuiddrecht', policy)

		const health = await readHealth(page, env)
		expect(health.backups.policy).toEqual(policy)

		const widget = await widgetOn(page, env, 'env-backup-policy')
		await expect(
			widget.getByText(`second data centre in NL ${RUN}`),
		).toBeVisible()
	})

	// @e2e environment-health-and-backups::the-last-restore-test-is-shown-with-its-result
	test('the last restore test is the newest, with its result', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/omgevingen')
		const env = await environment(page, 'Zuiddrecht')
		await create(page, 'backupRun', {
			environment: env,
			kind: 'restore-test',
			startedAt: '2026-10-03T02:00:00+02:00',
			result: 'failed',
			text: `October ${RUN}`,
		})
		await create(page, 'backupRun', {
			environment: env,
			kind: 'restore-test',
			startedAt: '2026-11-03T02:00:00+01:00',
			result: 'succeeded',
			text: `November ${RUN}`,
		})

		const health = await readHealth(page, env)
		expect(health.backups.lastRestoreTest).toMatchObject({
			result: 'succeeded',
			text: `November ${RUN}`,
		})

		const widget = await widgetOn(page, env, 'env-backups')
		await expect(
			widget.getByRole('row').filter({ hasText: 'succeeded' }),
		).toContainText('restore-test')
	})

	// @e2e environment-health-and-backups::a-back-up-run-for-a-self-hosted-environment-is-refused
	test('a back-up run for a self-hosted environment is refused', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/omgevingen')
		const env = await environment(page, 'Veldhuis', {
			kind: 'self-hosted',
			source: 'self-report',
		})
		const res = await page.request.post(`${OBJECTS}/backupRun`, {
			headers: { requesttoken: await requestToken(page) },
			data: {
				environment: env,
				kind: 'daily',
				startedAt: '2026-12-12T02:00:00+01:00',
				result: 'succeeded',
			},
		})
		expect(res.ok()).toBe(false)
		const runs = await (
			await page.request.get(`${OBJECTS}/backupRun?environment=${env}`)
		).json()
		expect(runs.total).toBe(0)
	})
})
