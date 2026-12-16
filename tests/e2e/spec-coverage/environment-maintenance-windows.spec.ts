// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * Environment maintenance windows: staff plan a window on one client
 * environment, record when the test environment got the same versions, and a
 * client's request to move the update is held without moving the date.
 *
 * Environments and windows are seeded through the OpenRegister objects API
 * (the call the Plan maintenance form makes) and removed afterwards. The
 * scenarios carrying `@e2e exclude` are covered by unit tests (recipient
 * resolver, release plan count, the deferred completed event).
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md
 */
import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute } from './_helpers.ts'

const OBJECTS = '/index.php/apps/openregister/api/objects/stackiq'
const RUN = Date.now().toString(36)
const ZUIDDRECHT = '0b5f4c1e-6a59-4a0b-9d3f-3f6a2a2b1c01'
const NOORDERWAARD = '0b5f4c1e-6a59-4a0b-9d3f-3f6a2a2b1c02'
const OTHER_CLIENT = '0b5f4c1e-6a59-4a0b-9d3f-3f6a2a2b1c99'
const TICKET = '7c1d2e3f-4a5b-4c6d-8e7f-9a0b1c2d3e4f'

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
 * Open an environment page and bring its Planned maintenance widget into view
 * (the grid renders a widget's content only once it is on screen).
 *
 * @param page The page.
 * @param env The environment id.
 * @return The widget.
 */
async function maintenanceWidget(page: Page, env: string) {
	await gotoAppRoute(page, `/omgevingen/${env}`)
	const widget = page
		.locator('main')
		.getByRole('group', { name: 'env-maintenance' })
	await widget.scrollIntoViewIfNeeded()
	await expect(
		widget.getByRole('heading', { name: 'Planned maintenance' }),
	).toBeVisible()
	return widget
}

test.describe('environment maintenance windows', () => {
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
	 * Read one object.
	 *
	 * @param page The page.
	 * @param schema The schema slug.
	 * @param id The id.
	 * @return The stored object.
	 */
	async function read(
		page: Page,
		schema: string,
		id: string,
	): Promise<Record<string, unknown>> {
		const res = await page.request.get(`${OBJECTS}/${schema}/${id}`)
		expect(res.ok(), await res.text()).toBe(true)
		return res.json()
	}

	/**
	 * An active hosted environment of a client.
	 *
	 * @param page The page.
	 * @param name The environment name.
	 * @param client The client uuid.
	 * @param nextcloudVersion The Nextcloud version.
	 * @return Its id.
	 */
	async function environment(
		page: Page,
		name: string,
		client: string,
		nextcloudVersion: string,
	): Promise<string> {
		return create(page, 'environment', {
			name: `${name} ${RUN}`,
			host: `${name.toLowerCase()}-${RUN}.conduction.cloud`,
			kind: 'instance',
			status: 'active',
			client,
			clientName: `Gemeente ${name} ${RUN}`,
			hostingParty: 'Procolix, Ede',
			hostingLocation: 'NL',
			nextcloudVersion,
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

	// @e2e maintenance-and-supplier-roadmap::noor-plans-zuiddrechts-upgrade
	test('a window planned on Zuiddrecht carries its client and three changes', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/omgevingen')
		const env = await create(page, 'environment', {
			name: `Zuiddrecht ${RUN}`,
			host: `zuiddrecht-${RUN}.conduction.cloud`,
			kind: 'instance',
			status: 'active',
			client: ZUIDDRECHT,
			clientName: `Gemeente Zuiddrecht ${RUN}`,
			nextcloudVersion: '31.0.4',
			apps: [
				{
					appId: 'dossiq',
					name: 'Dossiq',
					installedVersion: '2.4.1',
					enabled: true,
				},
				{
					appId: 'openregister',
					name: 'OpenRegister',
					installedVersion: '3.1.0',
					enabled: true,
				},
			],
		})
		const changes = [
			{ target: 'nextcloud', fromVersion: '31.0.4', toVersion: '32.0.0' },
			{ target: 'dossiq', fromVersion: '2.4.1', toVersion: '2.5.0' },
			{ target: 'openregister', fromVersion: '3.1.0', toVersion: '3.2.0' },
		]
		// The request names another client: stackiq stamps the environment's.
		const id = await create(page, 'maintenanceWindow', {
			title: `Release 2026.12 ${RUN}`,
			environment: env,
			client: OTHER_CLIENT,
			release: `2026.12-${RUN}`,
			startsAt: '2026-12-18T20:00:00+01:00',
			endsAt: '2026-12-18T22:00:00+01:00',
			changes,
			downtimeMinutes: 15,
			runbookUrl: 'https://docs.conduction.nl/runbooks/release-2026-12',
		})

		const stored = await read(page, 'maintenanceWindow', id)
		expect(stored.status).toBe('planned')
		expect(stored.client).toBe(ZUIDDRECHT)
		expect(stored.environment).toBe(env)
		expect(
			(stored.changes as Array<Record<string, unknown>>).map((c) => [
				c.target,
				c.fromVersion,
				c.toVersion,
			]),
		).toEqual(changes.map((c) => [c.target, c.fromVersion, c.toVersion]))

		const row = (await maintenanceWidget(page, env))
			.getByRole('row')
			.filter({ hasText: `2026.12-${RUN}` })
		await expect(row).toBeVisible()
		await expect(row).toContainText('15')
		await expect(row).toContainText(/planned/i)
	})

	// @e2e maintenance-and-supplier-roadmap::the-test-environment-went-first
	test('a window holds the date its test environment got the update', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/omgevingen')
		const env = await environment(page, 'Noorderwaard', NOORDERWAARD, '33.0.1')
		const id = await create(page, 'maintenanceWindow', {
			title: `Nextcloud 33.0.2 ${RUN}`,
			environment: env,
			release: `33.0.2-${RUN}`,
			startsAt: '2026-12-20T02:00:00+01:00',
			endsAt: '2026-12-20T03:00:00+01:00',
			changes: [
				{ target: 'nextcloud', fromVersion: '33.0.1', toVersion: '33.0.2' },
			],
		})

		const window = await read(page, 'maintenanceWindow', id)
		const res = await page.request.put(`${OBJECTS}/maintenanceWindow/${id}`, {
			headers: { requesttoken: await requestToken(page) },
			data: { ...window, testedOnTestEnvironmentAt: '2026-12-13' },
		})
		expect(res.ok(), await res.text()).toBe(true)

		const stored = await read(page, 'maintenanceWindow', id)
		expect(stored.testedOnTestEnvironmentAt).toBe('2026-12-13')
		expect(stored.client).toBe(NOORDERWAARD)
	})

	// @e2e maintenance-and-supplier-roadmap::sanne-asks-to-move-the-update
	test('a move request with its ticket keeps the date until staff change it', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/omgevingen')
		const env = await environment(page, 'Noorderwaard', NOORDERWAARD, '33.0.1')
		const id = await create(page, 'maintenanceWindow', {
			title: `Nextcloud 33.0.2 ${RUN}`,
			environment: env,
			release: `move-${RUN}`,
			startsAt: '2026-12-20T02:00:00+01:00',
			endsAt: '2026-12-20T03:00:00+01:00',
			agreement: 'awaiting',
		})
		const before = await read(page, 'maintenanceWindow', id)

		const res = await page.request.put(`${OBJECTS}/maintenanceWindow/${id}`, {
			headers: { requesttoken: await requestToken(page) },
			data: { ...before, agreement: 'move-requested', ticket: TICKET },
		})
		expect(res.ok(), await res.text()).toBe(true)

		const stored = await read(page, 'maintenanceWindow', id)
		expect(stored.agreement).toBe('move-requested')
		expect(stored.ticket).toBe(TICKET)
		expect(stored.startsAt).toBe(before.startsAt)
		expect(stored.endsAt).toBe(before.endsAt)

		const row = (await maintenanceWidget(page, env))
			.getByRole('row')
			.filter({ hasText: `move-${RUN}` })
		await expect(row).toBeVisible()
		await expect(row).toContainText(/move/i)
	})
})
