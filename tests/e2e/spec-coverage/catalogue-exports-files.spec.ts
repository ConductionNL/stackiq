/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e — what the catalogue exports put in the file
 * (catalogue-exports-and-reports REQ-CER-001, REQ-CER-002).
 *
 * Each test narrows a list in the browser (search, a quick filter), opens its
 * Export menu, downloads the file and reads the rows back: the CSV as text,
 * the Excel file by unzipping its shared strings. Fixtures are seeded as the
 * admin through OpenRegister and removed again.
 *
 * @spec openspec/specs/catalogue-exports-and-reports/spec.md
 */

import type { APIRequestContext, Download, Page } from '@playwright/test'
import type { VoorzieningenConfig } from '../workflows/_fixtures.ts'

import { expect, test } from '@playwright/test'
import { inflateRawSync } from 'node:zlib'
import {
	createObject,
	deleteObject,
	newApiContext,
	resolveConfig,
	RUN_ID,
} from '../workflows/_fixtures.ts'
import { APP_BASE, dismissSupportDialog, dismissWalkthrough } from './_helpers.ts'

test.describe.configure({ mode: 'serial' })

let ctx: APIRequestContext
let config: VoorzieningenConfig
const created: Array<[string, string]> = []

/**
 * Seed one object and keep it for cleanup.
 *
 * @param schema The schema slug.
 * @param data   The object.
 * @return Its id.
 */
async function seed(schema: string, data: Record<string, unknown>): Promise<string> {
	const id = await createObject(ctx, config.register, schema, data)
	created.push([schema, id])
	return id
}

/**
 * The bytes of a download.
 *
 * @param file The download.
 * @return Its content.
 */
async function bytesOf(file: Download): Promise<Buffer> {
	const chunks = await (await file.createReadStream()).toArray()
	return Buffer.concat(chunks.map((chunk) => Buffer.from(chunk)))
}

/**
 * One file out of a zip archive (an .xlsx), read through its central directory.
 *
 * @param zip  The archive.
 * @param name The entry's path.
 * @return The entry's text, '' when it is not there.
 */
function zipEntry(zip: Buffer, name: string): string {
	const end = zip.lastIndexOf(Buffer.from([0x50, 0x4b, 0x05, 0x06]))
	let at = zip.readUInt32LE(end + 16)
	for (let i = 0; i < zip.readUInt16LE(end + 10); i++) {
		const method = zip.readUInt16LE(at + 10)
		const size = zip.readUInt32LE(at + 20)
		const nameLength = zip.readUInt16LE(at + 28)
		const extra = zip.readUInt16LE(at + 30) + zip.readUInt16LE(at + 32)
		const local = zip.readUInt32LE(at + 42)
		if (zip.toString('utf8', at + 46, at + 46 + nameLength) === name) {
			const start =
				local
				+ 30
				+ zip.readUInt16LE(local + 26)
				+ zip.readUInt16LE(local + 28)
			const data = zip.subarray(start, start + size)
			return (method === 8 ? inflateRawSync(data) : data).toString('utf8')
		}
		at += 46 + nameLength + extra
	}
	return ''
}

/**
 * Every text cell of an .xlsx file (inline and shared strings).
 *
 * @param xlsx The workbook.
 * @return The cell texts, in order.
 */
function xlsxTexts(xlsx: Buffer): string[] {
	expect(xlsx.subarray(0, 2).toString(), 'an Excel file is a zip archive').toBe(
		'PK',
	)
	const xml =
		zipEntry(xlsx, 'xl/sharedStrings.xml')
		+ zipEntry(xlsx, 'xl/worksheets/sheet1.xml')
	return [...xml.matchAll(/<t[^>]*>([^<]*)<\/t>/g)].map((match) => match[1])
}

/**
 * Open a list page with a search and wait until it shows a row.
 *
 * @param page  The page.
 * @param route The app route.
 * @param shows A text the list must show.
 * @return The main region.
 */
async function openList(page: Page, route: string, shows: string) {
	await page.goto(`${APP_BASE}${route}?_search=${encodeURIComponent(RUN_ID)}`)
	await dismissSupportDialog(page)
	await dismissWalkthrough(page)
	const main = page.locator('main').first()
	await expect(main.getByText(shows).first()).toBeVisible({ timeout: 30_000 })
	return main
}

/**
 * Choose an entry of the page's Export menu and wait for the file. The library
 * list pages carry an Export menu; Applications and Services keep both exports
 * in their header's Actions menu.
 *
 * @param page  The page.
 * @param entry Export as CSV or Export as Excel.
 * @return The download.
 */
async function exportAs(
	page: Page,
	entry: 'Export as CSV' | 'Export as Excel',
): Promise<Download> {
	const main = page.locator('main').first()
	await main
		.getByRole('button', { name: 'Export', exact: true })
		.or(main.getByRole('button', { name: 'Actions', exact: true }))
		.first()
		.click()
	const download = page.waitForEvent('download', { timeout: 60_000 })
	await page.getByRole('menuitem', { name: entry }).click()
	return await download
}

test.beforeAll(async () => {
	ctx = await newApiContext()
	config = await resolveConfig(ctx)
})

test.afterAll(async () => {
	for (const [schema, id] of created.reverse()) {
		await deleteObject(ctx, config.register, schema, id)
	}
	await ctx.dispose()
})

// @e2e catalogue-exports-and-reports::an-information-manager-exports-the-compliance-list
test('the compliance list exports the records it shows, as CSV', async ({
	page,
}) => {
	const urls = [1, 2].map((n) => `https://example.org/${RUN_ID}/evidence-${n}`)
	for (const [n, url] of urls.entries()) {
		await seed('compliancy', {
			standardVersion: `${RUN_ID} standard ${n + 1}`,
			url,
		})
	}
	const main = await openList(page, '/komplianties', `${RUN_ID} standard 1`)
	await expect(main.getByText(`${RUN_ID} standard 2`).first()).toBeVisible()
	await expect(main.getByText('Showing 2 of 2')).toBeVisible()

	const text = (await bytesOf(await exportAs(page, 'Export as CSV'))).toString(
		'utf8',
	)
	const rows = text
		.split(/\r?\n/)
		.filter((line) => line.trim() !== '')
		.slice(1)
	expect(rows, 'one row per record the list shows').toHaveLength(2)
	for (const url of urls) {
		expect(rows.filter((row) => row.includes(url))).toHaveLength(1)
	}
})

// @e2e catalogue-exports-and-reports::the-bbn-quick-filter-reaches-the-file
test('the BBN2 quick filter on Applications reaches the Excel file', async ({
	page,
}) => {
	const bbn2 = `${RUN_ID} BBN2 application`
	const bbn1 = `${RUN_ID} BBN1 application`
	await seed('module', { name: bbn2, bbnLevel: 'BBN2' })
	await seed('module', { name: bbn1, bbnLevel: 'BBN1' })
	const main = await openList(page, '/modules', bbn1)

	await main
		.getByRole('button', { name: 'BBN2', exact: true })
		.or(main.getByRole('tab', { name: /^BBN2/ }))
		.first()
		.click()
	await expect(main.getByText(bbn1)).toHaveCount(0, { timeout: 30_000 })
	await expect(main.getByText(bbn2).first()).toBeVisible()

	const request = page.waitForRequest((r) =>
		r.url().includes('/api/catalog/module/export'),
	)
	const file = exportAs(page, 'Export as Excel')
	const url = new URL((await request).url())
	expect(decodeURIComponent(url.search)).toContain('BBN2')
	const cells = xlsxTexts(await bytesOf(await file))
	expect(cells).toContain(bbn2)
	expect(cells).not.toContain(bbn1)
	expect(
		cells
			.filter((cell) => /^BBN\d$/.test(cell))
			.every((cell) => cell === 'BBN2'),
	).toBe(true)
})

// @e2e catalogue-exports-and-reports::merged-organisations-stay-out-of-the-organisations-export
// @e2e organisation-merge::tombstoned-organisation-is-excluded-from-the-default-organisation-listing
test('a merged organisation stays out of the Organisations CSV', async ({
	page,
}) => {
	const active = `${RUN_ID} active organisation`
	const merged = `${RUN_ID} merged organisation`
	await seed('organization', { name: active, type: 'Gemeente', status: 'Active' })
	const mergedId = await seed('organization', {
		name: merged,
		type: 'Gemeente',
		status: 'merged',
	})
	const main = await openList(page, '/organisaties', active)
	await expect(main.getByText(merged)).toHaveCount(0)

	const text = (await bytesOf(await exportAs(page, 'Export as CSV'))).toString(
		'utf8',
	)
	expect(text).toContain(active)
	expect(text).not.toContain(merged)

	// The tombstone stays readable by its uuid.
	await page.goto(`${APP_BASE}/organisaties/${mergedId}`)
	await expect(page.locator('main').first().getByText(merged).first()).toBeVisible(
		{ timeout: 30_000 },
	)
})
