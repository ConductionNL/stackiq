// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * Client environments: staff record a client's Nextcloud environment, see its
 * apps and versions, what the client uses, a self-hosted environment with only
 * what its client reports, and a retired environment that keeps its changes.
 *
 * Environments and events are seeded through the OpenRegister objects API (the
 * same call the form makes) and removed afterwards. The scenarios carrying
 * `@e2e exclude` are covered by tests/Unit/Settings/ClientEnvironmentFragmentTest.php
 * (schema refusal, RBAC) and tests/Unit/Service/Environment (the deferred diff).
 *
 * @spec openspec/specs/client-environment-installation/spec.md
 */
import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { collectAppErrors, expectNoAppErrors, gotoAppRoute } from './_helpers.ts'

const OBJECTS = '/index.php/apps/openregister/api/objects/stackiq'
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

test.describe('client environments', () => {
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
	 * An active environment of Gemeente Zuiddrecht.
	 *
	 * @param page The page.
	 * @param fields Fields over the defaults.
	 * @return Its id.
	 */
	async function zuiddrecht(
		page: Page,
		fields: Record<string, unknown> = {},
	): Promise<string> {
		return create(page, 'environment', {
			name: `Zuiddrecht ${RUN}`,
			host: `zuiddrecht-${RUN}.conduction.cloud`,
			kind: 'instance',
			status: 'active',
			client: CLIENT,
			clientName: `Gemeente Zuiddrecht ${RUN}`,
			hostingParty: 'Procolix, Ede',
			hostingLocation: 'NL',
			packageName: 'Common Ground+ met SLA Plus',
			clientSince: '2024-03-14',
			nextcloudVersion: '31.0.4',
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

	// @e2e client-environment-installation::staff-records-zuiddrechts-environment
	test('the Environments page lists Zuiddrecht under its client as active', async ({
		page,
	}) => {
		const bag = collectAppErrors(page)
		await gotoAppRoute(page, '/omgevingen')
		await zuiddrecht(page)

		await gotoAppRoute(page, '/omgevingen')
		const row = page
			.locator('main')
			.getByRole('row')
			.filter({ hasText: `zuiddrecht-${RUN}.conduction.cloud` })
		await expect(row).toBeVisible()
		await expect(row).toContainText(`Gemeente Zuiddrecht ${RUN}`)
		await expect(row).toContainText(/active/i)
		expectNoAppErrors(bag)
	})

	// @e2e client-environment-installation::a-report-sets-the-app-list
	test('a report sets exactly the apps it names, with their versions', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/omgevingen')
		const id = await zuiddrecht(page, {
			nextcloudEdition: 'Enterprise',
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
				{
					appId: 'filinq',
					name: 'Filinq',
					installedVersion: '1.8.2',
					enabled: true,
				},
			],
		})

		const stored = await (
			await page.request.get(`${OBJECTS}/clientEnvironment/${id}`)
		).json()
		expect(
			(stored.apps as Array<Record<string, unknown>>).map((a) => [
				a.appId,
				a.installedVersion,
			]),
		).toEqual([
			['dossiq', '2.4.1'],
			['openregister', '3.1.0'],
			['filinq', '1.8.2'],
		])

		await gotoAppRoute(page, `/omgevingen/${id}`)
		const main = page.locator('main')
		await expect(main.getByText('31.0.4').first()).toBeVisible()
		for (const version of ['2.4.1', '3.1.0', '1.8.2']) {
			await expect(main.getByText(version).first()).toBeVisible()
		}
	})

	// @e2e client-environment-installation::in-use-numbers-sit-on-the-environment-contracted-numbers-do-not
	test('the environment returns what is in use and no contracted numbers', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/omgevingen')
		const id = await zuiddrecht(page, {
			storageUsedBytes: 612_000_000_000,
			usersTotal: 212,
			usersActive30d: 188,
		})

		const stored = await (
			await page.request.get(`${OBJECTS}/clientEnvironment/${id}`)
		).json()
		expect([
			stored.storageUsedBytes,
			stored.usersTotal,
			stored.usersActive30d,
		]).toEqual([612_000_000_000, 212, 188])
		for (const key of Object.keys(stored)) {
			expect(key).not.toMatch(/contract(ed)?Storage|licen[cs]e/i)
		}
	})

	// @e2e client-environment-installation::veldhuis-reports-its-own-versions
	test('a self-hosted environment holds its versions and no hosting party', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/omgevingen')
		const id = await create(page, 'environment', {
			name: `Veldhuis ${RUN}`,
			host: `cloud-${RUN}.veldhuis.nl`,
			kind: 'self-hosted',
			source: 'self-report',
			status: 'active',
			client: CLIENT,
			clientName: `Veldhuis Engineering ${RUN}`,
			nextcloudVersion: '31.0.4',
			apps: [
				{
					appId: 'pipelinq',
					name: 'Pipelinq',
					installedVersion: '1.5.2',
					enabled: true,
				},
			],
		})

		const stored = await (
			await page.request.get(`${OBJECTS}/clientEnvironment/${id}`)
		).json()
		expect(stored.nextcloudVersion).toBe('31.0.4')
		expect(stored.apps[0].installedVersion).toBe('1.5.2')
		expect(stored.hostingParty ?? null).toBeNull()

		await gotoAppRoute(page, `/omgevingen/${id}`)
		const main = page.locator('main')
		await expect(main.getByText('1.5.2').first()).toBeVisible()
		await expect(main.getByText('Procolix')).toHaveCount(0)
	})

	// @e2e client-environment-installation::a-retired-environment-keeps-its-history
	test('a retired environment still lists its changes', async ({ page }) => {
		await gotoAppRoute(page, '/omgevingen')
		const id = await zuiddrecht(page)
		await create(page, 'environmentEvent', {
			environment: id,
			client: CLIENT,
			type: 'app-updated',
			label: `Filinq updated from 1.8.1 to 1.8.2 ${RUN}`,
			occurredAt: '2026-12-05T10:00:00+00:00',
			tone: 'change',
			appId: 'filinq',
			fromVersion: '1.8.1',
			toVersion: '1.8.2',
		})
		const res = await page.request.put(`${OBJECTS}/clientEnvironment/${id}`, {
			headers: { requesttoken: await requestToken(page) },
			data: {
				...(await (
					await page.request.get(`${OBJECTS}/clientEnvironment/${id}`)
				).json()),
				status: 'retired',
			},
		})
		expect(res.ok(), await res.text()).toBe(true)

		expect(
			(
				await (
					await page.request.get(`${OBJECTS}/clientEnvironment/${id}`)
				).json()
			).status,
		).toBe('retired')

		await gotoAppRoute(page, `/omgevingen/${id}`)
		const main = page.locator('main')
		await expect(main.getByText(`Zuiddrecht ${RUN}`).first()).toBeVisible()
		await expect(
			main.getByText(`Filinq updated from 1.8.1 to 1.8.2 ${RUN}`),
		).toBeVisible()
	})
})
