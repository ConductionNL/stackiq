/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec coverage: openspec/changes/archive/2026-11-30-capability-rows-the-code-does-not-yet-meet/specs/module-vulnerability-tracking/spec.md
 * (REQ-CLR-005 and REQ-CLR-018: a vulnerability opens from the list on its own page, with who is exposed).
 *
 * The admin API context seeds a municipality running an application in
 * production and a vulnerability against that application, and removes them.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	createObject,
	deleteObject,
	newApiContext,
	resolveConfig,
	RUN_ID,
} from './_fixtures.ts'

// The CVE pattern takes digits only (^CVE-\d{4}-\d{4,}$); RUN_ID carries letters and dashes.
const CVE = `CVE-2026-${RUN_ID.replace(/\D/g, '').slice(-6).padStart(4, '0')}`
const DOOMED = `CVE-2025-${RUN_ID.replace(/\D/g, '').slice(-6).padStart(4, '0')}`

test.describe('vulnerability page', () => {
	let admin: APIRequestContext
	let register = ''
	const seeded: Array<[string, string]> = []
	const ids: Record<string, string> = {}

	test.beforeAll(async () => {
		admin = await newApiContext()
		register = (await resolveConfig(admin)).register
		const seed = async (
			schema: string,
			data: Record<string, unknown>,
		): Promise<string> => {
			const id = await createObject(admin, register, schema, data)
			seeded.push([schema, id])
			return id
		}
		ids.org = await seed('organization', {
			name: `Gemeente ${RUN_ID}`,
			type: 'Municipality',
		})
		ids.module = await seed('module', { name: `Zaaksysteem ${RUN_ID}` })
		// In production means a start date in production and no phase-out date (REQ: exposure across in-production usage), not the status alone.
		ids.usage = await seed('usage', {
			consumer: ids.org,
			module: ids.module,
			status: 'In production',
			startDateInProduction: '2026-01-01',
		})
		ids.doomed = await seed('vulnerability', {
			name: DOOMED,
			shortDescription: `Withdrawn advisory ${RUN_ID}`,
			cveCode: DOOMED,
			cvssScore: 3.1,
			modules: [ids.module],
		})
		ids.vulnerability = await seed('vulnerability', {
			name: CVE,
			shortDescription: `Remote code execution in Zaaksysteem ${RUN_ID}`,
			cveCode: CVE,
			cvssScore: 9.1,
			modules: [ids.module],
		})
	})

	test.afterAll(async () => {
		for (const [schema, id] of seeded.reverse()) {
			await deleteObject(admin, register, schema, id)
		}
		await admin.dispose()
	})

	// @e2e openspec/changes/archive/2026-11-30-capability-rows-the-code-does-not-yet-meet/specs/module-vulnerability-tracking/spec.md#scenario-a-security-officer-opens-a-vulnerability-from-the-list
	// @e2e openspec/changes/archive/2026-11-30-capability-rows-the-code-does-not-yet-meet/specs/module-vulnerability-tracking/spec.md#scenario-a-security-officer-sees-who-is-exposed
	test('a row opens the vulnerability page, which shows the affected application and who is exposed', async ({
		page,
	}) => {
		await page.goto('/index.php/apps/stackiq/kwetsbaarheden', {
			waitUntil: 'domcontentloaded',
		})
		const row = page.locator('[data-testid="vuln-row"]', { hasText: CVE })
		await expect(row).toBeVisible({ timeout: 30_000 })
		await row.click()

		await expect(page).toHaveURL(
			new RegExp(`/kwetsbaarheden/${ids.vulnerability}`),
			{ timeout: 30_000 },
		)
		await expect(page.getByText(`Zaaksysteem ${RUN_ID}`).first()).toBeVisible({
			timeout: 30_000,
		})

		// The Exposure tab lives in the record sidebar, which mounts collapsed.
		const openSidebar = page.getByRole('button', {
			name: /Open sidebar|Zijbalk openen/i,
		})
		if (await openSidebar.isVisible().catch(() => false)) {
			await openSidebar.click()
		}
		await page.getByRole('tab', { name: /exposure|blootstelling/i }).click()
		await expect(page.getByText(`Gemeente ${RUN_ID}`).first()).toBeVisible({
			timeout: 30_000,
		})
	})

	// @e2e fe-object-modals::confirm-a-delete
	test('deleting a vulnerability from the list asks first and removes that one only', async ({
		page,
	}) => {
		await page.goto('/index.php/apps/stackiq/kwetsbaarheden', {
			waitUntil: 'domcontentloaded',
		})
		const doomed = page.locator('[data-testid="vuln-row"]', { hasText: DOOMED })
		await expect(doomed).toBeVisible({ timeout: 30_000 })
		await doomed.getByRole('button', { name: 'Delete' }).click()

		const dialog = page
			.getByRole('dialog')
			.filter({ hasText: `Delete ${DOOMED}` })
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		await expect(dialog).toContainText(
			`Do you want to permanently delete ${DOOMED}? This action cannot be undone.`,
		)
		await dialog.getByRole('button', { name: 'Delete', exact: true }).click()
		await expect(
			dialog.getByText('Publication successfully deleted'),
		).toBeVisible({ timeout: 30_000 })

		const gone = await admin.get(
			`/index.php/apps/openregister/api/objects/${register}/vulnerability/${ids.doomed}`,
		)
		expect(gone.status()).toBe(404)
		const kept = await admin.get(
			`/index.php/apps/openregister/api/objects/${register}/vulnerability/${ids.vulnerability}`,
		)
		expect(kept.ok()).toBe(true)
		seeded.splice(
			seeded.findIndex(([, id]) => id === ids.doomed),
			1,
		)

		await page.goto('/index.php/apps/stackiq/kwetsbaarheden', {
			waitUntil: 'domcontentloaded',
		})
		await expect(
			page.locator('[data-testid="vuln-row"]', { hasText: CVE }),
		).toBeVisible({ timeout: 30_000 })
		await expect(
			page.locator('[data-testid="vuln-row"]', { hasText: DOOMED }),
		).toHaveCount(0)
	})
})
