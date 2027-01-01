// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * The app page keeps serving the SPA shell once the generic app host owns
 * the health and metrics routes.
 *
 * A signed-in user opens the app root and deep-links to a frontend route.
 * Both answer 200 with the shell's host element, the shell mounts, and the
 * initial state the shell reads on first paint is on the page.
 */
import { expect, test } from '@playwright/test'
import { APP_BASE } from './_helpers.ts'

const PAGES = [
	{ name: 'the app root', path: `${APP_BASE}/` },
	{ name: 'a deep link to a frontend route', path: `${APP_BASE}/modules` },
]

for (const entry of PAGES) {
	// @e2e apphost-adoption::spa-still-renders
	test(`the SPA shell answers 200 with its initial state on ${entry.name}`, async ({
		page,
	}) => {
		const response = await page.goto(entry.path, {
			waitUntil: 'domcontentloaded',
		})
		expect(response?.status(), `HTTP status for ${entry.path}`).toBe(200)

		const host = page.locator('#stackiq')
		await expect(host).toBeAttached({ timeout: 30_000 })

		// The server renders the shell's initial state as hidden inputs, one per key.
		await expect(
			page.locator('input[id^="initial-state-stackiq-"]').first(),
		).toBeAttached()

		// A mounted shell replaces the empty host with real DOM.
		await expect
			.poll(async () => await host.evaluate((el) => el.children.length), {
				message: '#stackiq rendered no children, so the shell did not mount',
				timeout: 30_000,
			})
			.toBeGreaterThan(0)
	})
}
