// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * E2e coverage for openspec/changes/cmdb-export-import (the "CMDB import"
 * section of stackiq's Nextcloud admin settings).
 *
 * Every scenario the spec tags `@e2e tests/e2e/spec-coverage/cmdb-import.spec.ts`
 * is driven here through the REAL settings page: the NcSelect municipality
 * chooser, the real file input (`setInputFiles`), the Import button and the
 * rendered report. The API is used for setup (a run-unique municipality),
 * for the "no object written" checks, and for cleanup.
 *
 * The municipality is created per run (`Gemeente Voorbeeldstad <RUN_ID>`),
 * because the import's match key is scoped to the municipality: a fixed name
 * would make the first import of a second run report `unchanged`, not
 * `created`.
 *
 * A second municipality is typed in as a new name (`Gemeente Nieuwstad
 * <RUN_ID>`), so the import creates it; the cleanup removes it too.
 *
 * The anonymised fixtures are committed under tests/fixtures/cmdb/ (see its
 * README). A missing fixture fails the test that needs it: a skip would read
 * as no evidence, not as a pass.
 *
 * Owner contacts the import creates in the admin's Nextcloud address book
 * are not removed by the cleanup below; the OpenRegister objects are.
 *
 * The last test checks, without signing in, that the imported owners are
 * not readable anonymously: neither through OpenRegister's objects API nor
 * in an OpenCatalogi search hit (skipped when OpenCatalogi is not installed).
 *
 * openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation: a later export that
 * moved APPID 1234 to "Gearchiveerde Applicaties" and dropped APPID 2 archives
 * the one and moves the other to the trash, the Applications page lists 1234
 * under "Archived", and the original export brings both back. The cleanup
 * looks through OpenRegister's archive lens too, so an interrupted run
 * leaves no archived application of the run's municipality behind; a
 * soft-deleted one cannot be listed and stays in the trash until its purge
 * date (design.md, D9).
 */

import type { APIRequestContext, Locator, Page, Response } from '@playwright/test'
import type { VoorzieningenConfig } from '../workflows/_fixtures.ts'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import {
	BASE_URL,
	createObject,
	deleteObject,
	findAll,
	newApiContext,
	resolveConfig,
	RUN_ID,
} from '../workflows/_fixtures.ts'
import {
	dismissFirstRunWizard,
	dismissSupportDialog,
	gotoAppRoute,
} from './_helpers.ts'

const FIXTURES_DIR = path.resolve(__dirname, '../../fixtures/cmdb')
const EXPORT_FIXTURE = path.join(FIXTURES_DIR, 'topdesk-export-anonymised.xlsx')
const MISSING_COLUMN_FIXTURE = path.join(FIXTURES_DIR, 'topdesk-missing-appid.xlsx')
// The later export: APPID 1234 only on "Gearchiveerde Applicaties", APPID 2 on no sheet.
const ARCHIVED_FIXTURE = path.join(
	FIXTURES_DIR,
	'topdesk-archived-applications.xlsx',
)
// The application name of APPID 1234 in the anonymised export.
const ARCHIVED_APPLICATION_NAME = 'Aangetekend Mailen'
// The owner values the anonymised export holds (tests/fixtures/cmdb/README.md).
const OWNER_VALUES = ['Achternaam', 'Voornaam', 'Teamleider Applicatiebeheer']

type UploadFile = Parameters<Locator['setInputFiles']>[0]

const MUNICIPALITY_NAME = `Gemeente Voorbeeldstad ${RUN_ID}`
const NEW_MUNICIPALITY_NAME = `Gemeente Nieuwstad ${RUN_ID}`
const IMPORT_PATH = '/index.php/apps/stackiq/api/cmdb-import'
// The page builds its URL with generateUrl(), which drops `/index.php` on an
// instance with pretty URLs, so the browser-side matchers use the path tail.
const IMPORT_ROUTE = '**/apps/stackiq/api/cmdb-import'
const CANCEL_ROUTE = '**/apps/stackiq/api/cmdb-import/*/cancel'
const PROGRESS_ROUTE = '**/apps/stackiq/api/progress/cmdb-*'

/**
 * Whether a response is the answer to the import upload.
 *
 * @param response The response
 */
function isImportAnswer(response: Response): boolean {
	return (
		new URL(response.url()).pathname.endsWith('/apps/stackiq/api/cmdb-import')
		&& response.request().method() === 'POST'
	)
}

/**
 * Whether a request is the page's cancel request.
 *
 * @param url The request URL
 * @param method The request method
 */
function isCancelRequest(url: string, method: string): boolean {
	return (
		/\/apps\/stackiq\/api\/cmdb-import\/[^/]+\/cancel$/.test(
			new URL(url).pathname,
		) && method === 'POST'
	)
}

let config: VoorzieningenConfig
let municipalityUuid = ''
let newMunicipalityUuid = ''

/**
 * Fail the calling test when a committed fixture is missing.
 *
 * @param file The fixture path
 */
function requireFixture(file: string): void {
	expect(
		fs.existsSync(file),
		`Fixture ${path.relative(process.cwd(), file)} is missing; it is committed under tests/fixtures/cmdb/ and rebuilt with build-fixtures.py.`,
	).toBe(true)
}

/**
 * All objects of a schema whose data mentions a municipality: its usages
 * (consumer), modules (externalKey) and contact persons (organization).
 *
 * @param ctx The API context
 * @param schema The schema id
 * @param uuid The municipality, by default the run's chosen one
 */
async function objectsOfMunicipality(
	ctx: APIRequestContext,
	schema: string,
	uuid: string = municipalityUuid,
): Promise<Array<Record<string, unknown>>> {
	const rows = await findAll(ctx, config.register, schema)
	return rows.filter((row) => JSON.stringify(row).includes(uuid))
}

/**
 * The objects of a schema that mention a municipality, through OpenRegister's
 * archive and trash lenses: `_archived` `true` lists the archive alone, `any`
 * the archive and the working set. `_includeDeleted` is sent for completeness:
 * the list cannot return a soft-deleted row even then (design.md, D9).
 *
 * @param ctx The API context
 * @param schema The schema id
 * @param lens The list lenses
 * @param lens.archived The `_archived` value
 * @param lens.includeDeleted Whether the trash is included
 * @param uuid The municipality, by default the run's chosen one
 */
async function objectsInLens(
	ctx: APIRequestContext,
	schema: string,
	lens: { archived: 'true' | 'any'; includeDeleted: boolean },
	uuid: string = municipalityUuid,
): Promise<Array<Record<string, unknown>>> {
	const res = await ctx.get(
		`/index.php/apps/openregister/api/objects/${config.register}/${schema}?_limit=5000&_archived=${lens.archived}&_includeDeleted=${lens.includeDeleted}`,
	)
	expect(
		res.ok(),
		`Listing ${schema} with _archived=${lens.archived} failed with ${res.status()}`,
	).toBe(true)
	const body = await res.json()
	const list = body?.results ?? body ?? []
	return (Array.isArray(list) ? list : []).filter((row) =>
		JSON.stringify(row).includes(uuid),
	)
}

/**
 * The organisations of type Municipality with exactly this name.
 *
 * @param ctx The API context
 * @param name The name
 */
async function municipalitiesNamed(
	ctx: APIRequestContext,
	name: string,
): Promise<Array<Record<string, unknown>>> {
	return (await findAll(ctx, config.register, config.organisatie_schema)).filter(
		(org) => org.type === 'Municipality' && org.name === name,
	)
}

/**
 * Count the objects the import can write for the run's municipality.
 *
 * @param ctx The API context
 */
async function countWritten(ctx: APIRequestContext): Promise<{
	modules: number
	usages: number
	contactPersons: number
	municipalities: number
}> {
	const municipalities = (
		await findAll(ctx, config.register, config.organisatie_schema)
	).filter((org) => org.type === 'Municipality')
	return {
		modules: (await objectsOfMunicipality(ctx, config.module_schema)).length,
		usages: (await objectsOfMunicipality(ctx, config.gebruik_schema)).length,
		contactPersons: (
			await objectsOfMunicipality(ctx, config.contactpersoon_schema)
		).length,
		municipalities: municipalities.length,
	}
}

/**
 * Open stackiq's admin settings and return the CMDB import section.
 *
 * @param page The page
 */
async function gotoCmdbSection(page: Page) {
	await page.goto('/settings/admin/stackiq#data', {
		waitUntil: 'domcontentloaded',
	})
	const section = page.locator('[data-testid="cmdb-import"]')
	await expect(section).toBeVisible({ timeout: 30000 })
	if (await dismissFirstRunWizard(page)) {
		await expect(section).toBeVisible({ timeout: 30000 })
	}
	await section.scrollIntoViewIfNeeded()
	return section
}

/**
 * Pick the run's municipality in the chooser, the way an admin does.
 *
 * @param page The page
 */
async function chooseMunicipality(page: Page): Promise<void> {
	const input = page.locator('#cmdb-import-municipality')
	await input.click()
	await input.fill(MUNICIPALITY_NAME)
	await page
		.getByRole('option')
		// hasText, not the accessible name: NcSelect splits a long option
		// into two spans for its middle ellipsis.
		.filter({ hasText: MUNICIPALITY_NAME })
		.first()
		.click()
	await expect(page.getByTestId('cmdb-import-municipality')).toContainText(
		MUNICIPALITY_NAME,
	)
}

/**
 * Type the name of a new municipality in the chooser and press Enter, the
 * way an admin adds one that is not in the list.
 *
 * @param page The page
 * @param name The name
 */
async function typeMunicipality(page: Page, name: string): Promise<void> {
	const input = page.locator('#cmdb-import-municipality')
	await input.click()
	await input.fill(name)
	await input.press('Enter')
	await expect(page.getByTestId('cmdb-import-municipality')).toContainText(name)
}

/**
 * Read one summary count from the rendered report.
 *
 * @param page The page
 * @param key The summary key (created, unchanged, …)
 */
function summaryValue(page: Page, key: string) {
	return page.locator(
		`[data-testid="cmdb-import-summary-${key}"] .cmdb-import__tile-value`,
	)
}

/**
 * The radio of one missing-records choice. NcCheckboxRadioSwitch puts the
 * data-testid on the input itself in newer @nextcloud/vue releases and on its
 * wrapper in older ones, so this finds either.
 *
 * @param section The CMDB import section
 * @param mode The choice: archive or keep
 */
function missingRecordsRadio(section: Locator, mode: 'archive' | 'keep') {
	const testId = `cmdb-import-missing-records-${mode}`
	return section.locator(
		`input[data-testid="${testId}"], [data-testid="${testId}"] input`,
	)
}

/**
 * The rendered report rows.
 *
 * @param page The page
 */
function reportRows(page: Page) {
	return page.locator(
		'[data-testid="cmdb-import-rows"] [data-testid="cn-object-row"]',
	)
}

/**
 * Choose a file, press Import and wait for the import request to answer.
 *
 * @param page The page
 * @param file The file to upload
 */
async function runImport(page: Page, file: UploadFile) {
	await page.locator('[data-testid="cmdb-import-file"]').setInputFiles(file)
	const answer = page.waitForResponse(isImportAnswer, { timeout: 120000 })
	await page.locator('[data-testid="cmdb-import-start"]').click()
	return await answer
}

test.describe.serial('CMDB import section', () => {
	test.beforeAll(async () => {
		const ctx = await newApiContext()
		try {
			config = await resolveConfig(ctx)
			municipalityUuid = await createObject(
				ctx,
				config.register,
				config.organisatie_schema,
				{ name: MUNICIPALITY_NAME, type: 'Municipality', status: 'Active' },
			)
		} finally {
			await ctx.dispose()
		}
	})

	test.afterAll(async () => {
		const ctx = await newApiContext()
		try {
			for (const uuid of [municipalityUuid, newMunicipalityUuid]) {
				if (!uuid) {
					continue
				}
				for (const schema of [
					config.gebruik_schema,
					config.contactpersoon_schema,
					config.module_schema,
				]) {
					// Archived objects too: the archive test may have stopped half-way. A
					// soft-deleted one is not listable and stays in the trash until it is purged.
					for (const row of await objectsInLens(
						ctx,
						schema,
						{ archived: 'any', includeDeleted: true },
						uuid,
					)) {
						const id = String(
							row.id
								?? (row['@self'] as { id?: string } | undefined)?.id
								?? '',
						)
						if (id !== '') {
							await deleteObject(ctx, config.register, schema, id)
						}
					}
				}
				await deleteObject(
					ctx,
					config.register,
					config.organisatie_schema,
					uuid,
				)
			}
		} finally {
			await ctx.dispose()
		}
	})

	// @e2e cmdb-export-import::the-admin-runs-an-import-from-the-settings-page
	// @e2e cmdb-export-import::the-admin-picks-an-existing-municipality
	// @e2e cmdb-export-import::upload-with-a-per-row-report
	test('an admin imports the anonymised export for an existing municipality', async ({
		page,
	}) => {
		requireFixture(EXPORT_FIXTURE)
		const ctx = await newApiContext()
		const before = await countWritten(ctx)

		const section = await gotoCmdbSection(page)
		await chooseMunicipality(page)

		// Hold the import request for a moment so the running state is
		// observable. route.continue() forwards the original multipart body;
		// route.fetch() would re-send it without the file.
		await page.route(IMPORT_ROUTE, async (route) => {
			await new Promise((resolve) => setTimeout(resolve, 1500))
			await route.continue()
		})
		await page
			.locator('[data-testid="cmdb-import-file"]')
			.setInputFiles(EXPORT_FIXTURE)
		const answer = page.waitForResponse(isImportAnswer, { timeout: 120000 })
		await page.locator('[data-testid="cmdb-import-start"]').click()

		// A progress bar shows while the import runs.
		const progress = section.locator('[data-testid="cmdb-import-progress"]')
		await expect(progress).toBeVisible()
		await expect(progress.getByRole('progressbar')).toBeVisible()
		await expect(
			section.locator('[data-testid="cmdb-import-cancel"]'),
		).toBeVisible()

		const response = await answer
		expect(response.status()).toBe(200)
		await page.unroute(IMPORT_ROUTE)
		await expect(progress).toBeHidden({ timeout: 30000 })

		// Summary: 2 rows read, 2 created.
		await expect(
			section.locator('[data-testid="cmdb-import-summary"]'),
		).toBeVisible()
		await expect(summaryValue(page, 'rowsRead')).toHaveText('2')
		await expect(summaryValue(page, 'created')).toHaveText('2')

		// The report lists exactly the two data rows, not the hundreds of
		// formatted but empty rows below them, each created with a module link.
		const rows = reportRows(page)
		await expect(rows).toHaveCount(2)
		for (const [sheet, appId, name] of [
			['Onbeh Applicaties CMDB', '1234', 'Aangetekend Mailen'],
			['Beheerde Applicaties CMDB', '2', 'naamtest123'],
		]) {
			const row = rows.filter({ hasText: name })
			await expect(row).toHaveCount(1)
			await expect(row).toContainText(sheet)
			await expect(row.getByTestId('cmdb-import-row-number')).toHaveText('2')
			await expect(row.getByTestId('cmdb-import-app-id')).toHaveText(appId)
			await expect(row.locator('[data-outcome="created"]')).toBeVisible()
			await expect(
				row.locator('[data-testid="cmdb-import-module-link"]'),
			).toHaveAttribute('href', /\/apps\/stackiq\/modules\/[0-9a-f-]{36}$/)
		}

		// Filtering the table on `created` shows the two imported rows.
		await section.locator('#cmdb-import-outcome-filter').click()
		await page
			.getByRole('option')
			.filter({ hasText: /^\s*(Created|Aangemaakt)\s*$/ })
			.first()
			.click()
		await expect(rows).toHaveCount(2)

		// Both usages point at the chosen municipality, and no new
		// municipality was created.
		const after = await countWritten(ctx)
		expect(after.usages - before.usages).toBe(2)
		expect(after.modules - before.modules).toBe(2)
		expect(after.municipalities).toBe(before.municipalities)
		const usages = await objectsOfMunicipality(ctx, config.gebruik_schema)
		for (const usage of usages) {
			expect(String(usage.consumer)).toContain(municipalityUuid)
		}
		await ctx.dispose()
	})

	// @e2e cmdb-export-import::re-importing-the-same-export-creates-no-duplicates
	// @e2e cmdb-export-import::a-repeated-import-adds-no-objects
	test('importing the same export again reports both rows unchanged', async ({
		page,
	}) => {
		requireFixture(EXPORT_FIXTURE)
		const ctx = await newApiContext()
		const before = await countWritten(ctx)
		expect(
			before.modules,
			'the first import (previous test) must have written the modules this test imports again',
		).toBeGreaterThan(0)

		const section = await gotoCmdbSection(page)
		await chooseMunicipality(page)
		const response = await runImport(page, EXPORT_FIXTURE)
		expect(response.status()).toBe(200)

		await expect(summaryValue(page, 'rowsRead')).toHaveText('2')
		await expect(summaryValue(page, 'created')).toHaveText('0')
		await expect(summaryValue(page, 'unchanged')).toHaveText('2')
		await expect(
			reportRows(page).locator('[data-outcome="unchanged"]'),
		).toHaveCount(2)
		await expect(
			section.locator('[data-testid="cmdb-import-error"]'),
		).toHaveCount(0)

		// Same number of modules, usages, contact persons and municipalities.
		expect(await countWritten(ctx)).toEqual(before)
		await ctx.dispose()
	})

	// @e2e cmdb-export-import::an-application-that-moved-to-the-archive-sheet-is-archived
	// @e2e cmdb-export-import::the-applications-page-lists-the-archive-on-request
	// @e2e cmdb-export-import::an-archived-application-returns-to-the-export
	test('a later export archives what moved to the archive sheet, deletes what left, and the original brings both back', async ({
		page,
	}) => {
		requireFixture(EXPORT_FIXTURE)
		requireFixture(ARCHIVED_FIXTURE)
		const ctx = await newApiContext()
		const before = await countWritten(ctx)
		expect(
			before.modules,
			'the first import must have written the modules this test archives and deletes',
		).toBeGreaterThan(0)
		const archivedModules = async () =>
			(
				await objectsInLens(ctx, config.module_schema, {
					archived: 'true',
					includeDeleted: false,
				})
			).map((row) => String(row.externalNumber ?? ''))

		// 1. The later export, with the default choice: archive or delete.
		let section = await gotoCmdbSection(page)
		await chooseMunicipality(page)
		await expect(missingRecordsRadio(section, 'archive')).toBeChecked()
		let response = await runImport(page, ARCHIVED_FIXTURE)
		expect(response.status()).toBe(200)

		await expect(summaryValue(page, 'rowsRead')).toHaveText('0')
		await expect(summaryValue(page, 'archived')).toHaveText('1')
		await expect(summaryValue(page, 'deleted')).toHaveText('1')
		await expect(
			reportRows(page).locator('[data-outcome="archived"]'),
		).toHaveCount(1)
		await expect(
			reportRows(page).locator('[data-outcome="deleted"]'),
		).toHaveCount(1)

		// 1234 is in the archive, 2 in the trash; neither is in the working set.
		expect(await archivedModules()).toEqual(['1234'])
		const working = await countWritten(ctx)
		expect(working.modules).toBe(before.modules - 2)
		expect(working.usages).toBe(before.usages - 2)
		// Contact persons are never archived or deleted.
		expect(working.contactPersons).toBe(before.contactPersons)

		// 2. The Applications page lists 1234 only under the quick filter "Archived".
		await gotoAppRoute(page, '/modules')
		await dismissSupportDialog(page)
		// Not under the default tab. Nextcloud keeps polls open, so no network
		// idle wait: wait until the list has rendered, with rows or with its
		// empty state (the export holds only the two applications this test
		// took out, so on a clean instance the list is empty), then look.
		await expect(
			page
				.locator(
					'.faceted-catalog-index__list tbody tr, .faceted-catalog-index__list .empty-content',
				)
				.first(),
		).toBeVisible({
			timeout: 30000,
		})
		// Look for the row of this run's module, not for its name: an instance
		// that holds other data can list a module of another municipality
		// with the same name.
		const [archivedModule] = await objectsInLens(ctx, config.module_schema, {
			archived: 'true',
			includeDeleted: false,
		})
		const archivedRow = page.locator(
			`.faceted-catalog-index__list [data-testid-row-id="${String(archivedModule?.id ?? '')}"]`,
		)
		await expect(archivedRow).toHaveCount(0)
		await page.getByRole('tab', { name: 'Archived', exact: true }).click()
		await expect(archivedRow).toContainText(ARCHIVED_APPLICATION_NAME, {
			timeout: 30000,
		})

		// 3. The original export brings both back: no duplicates.
		section = await gotoCmdbSection(page)
		await chooseMunicipality(page)
		response = await runImport(page, EXPORT_FIXTURE)
		expect(response.status()).toBe(200)

		await expect(summaryValue(page, 'unarchived')).toHaveText('1')
		await expect(summaryValue(page, 'restored')).toHaveText('1')
		await expect(
			section.locator('[data-testid="cmdb-import-error"]'),
		).toHaveCount(0)
		expect(await archivedModules()).toEqual([])
		expect(await countWritten(ctx)).toEqual(before)
		await ctx.dispose()
	})

	// @e2e cmdb-export-import::the-admin-chooses-to-keep-missing-applications
	test('choosing "Keep them as they are" leaves the applications a later export no longer lists as they are', async ({
		page,
	}) => {
		requireFixture(EXPORT_FIXTURE)
		requireFixture(ARCHIVED_FIXTURE)
		const ctx = await newApiContext()
		const before = await countWritten(ctx)
		expect(
			before.modules,
			'the first import must have written the modules this test keeps',
		).toBeGreaterThan(0)

		// The same later export as the archive test, which archives 1234 and deletes 2.
		const section = await gotoCmdbSection(page)
		await chooseMunicipality(page)
		const keep = missingRecordsRadio(section, 'keep')
		// The switch hides its input behind a styled label, which Playwright's
		// check() waits on forever; a native click is what the label does.
		await keep.evaluate((el: HTMLInputElement) => el.click())
		await expect(keep).toBeChecked()
		await expect(missingRecordsRadio(section, 'archive')).not.toBeChecked()
		const response = await runImport(page, ARCHIVED_FIXTURE)
		expect(response.status()).toBe(200)
		// The outcome below shows the choice reached the server: the same
		// export archives and deletes under the default. Chromium does not hand
		// Playwright a multipart body that carries a file, so the request is
		// not read here; the jest test of CmdbImport.vue checks the form.

		await expect(summaryValue(page, 'rowsRead')).toHaveText('0')
		// The archived and deleted tiles only exist when the import did either.
		await expect(
			section.locator('[data-testid="cmdb-import-summary-archived"]'),
		).toHaveCount(0)
		await expect(
			section.locator('[data-testid="cmdb-import-summary-deleted"]'),
		).toHaveCount(0)
		await expect(
			reportRows(page).locator('[data-outcome="archived"]'),
		).toHaveCount(0)
		await expect(
			reportRows(page).locator('[data-outcome="deleted"]'),
		).toHaveCount(0)

		// Both applications are still in the working set; nothing is archived.
		expect(await countWritten(ctx)).toEqual(before)
		expect(
			await objectsInLens(ctx, config.module_schema, {
				archived: 'true',
				includeDeleted: false,
			}),
		).toEqual([])
		await ctx.dispose()
	})

	// @e2e cmdb-export-import::a-missing-required-column-is-named-in-the-422-response
	test('an export without a required column names the column and the sheet', async ({
		page,
	}) => {
		requireFixture(MISSING_COLUMN_FIXTURE)
		const ctx = await newApiContext()
		const before = await countWritten(ctx)

		const section = await gotoCmdbSection(page)
		await chooseMunicipality(page)
		const response = await runImport(page, MISSING_COLUMN_FIXTURE)

		expect(response.status()).toBe(422)
		const body = await response.json()
		expect(body.error).toBe('MISSING_COLUMN')
		expect(body.details).toEqual({
			sheet: 'Beheerde Applicaties CMDB',
			column: 'APPID',
		})

		const error = section.locator('[data-testid="cmdb-import-error"]')
		await expect(error).toBeVisible()
		await expect(error).toContainText('"Beheerde Applicaties CMDB"')
		await expect(error).toContainText('"APPID"')
		await expect(error).toContainText('MISSING_COLUMN')
		await expect(
			section.locator('[data-testid="cmdb-import-report"]'),
		).toHaveCount(0)

		expect(await countWritten(ctx)).toEqual(before)
		await ctx.dispose()
	})

	// @e2e cmdb-export-import::a-new-municipality-is-created-once-from-a-typed-name
	test('a typed municipality name creates one municipality, also when imported again', async ({
		page,
	}) => {
		requireFixture(EXPORT_FIXTURE)
		const ctx = await newApiContext()
		try {
			expect(
				await municipalitiesNamed(ctx, NEW_MUNICIPALITY_NAME),
			).toHaveLength(0)

			const section = await gotoCmdbSection(page)
			await typeMunicipality(page, NEW_MUNICIPALITY_NAME)
			await expect(
				section.getByTestId('cmdb-import-new-municipality'),
			).toContainText(NEW_MUNICIPALITY_NAME)

			const first = await runImport(page, EXPORT_FIXTURE)
			expect(first.status()).toBe(200)
			const report = await first.json()
			expect(report.municipality.created).toBe(true)
			newMunicipalityUuid = String(report.municipality.uuid)
			await expect(section.getByTestId('cmdb-import-finished')).toContainText(
				NEW_MUNICIPALITY_NAME,
			)

			const created = await municipalitiesNamed(ctx, NEW_MUNICIPALITY_NAME)
			expect(created).toHaveLength(1)
			expect(created[0].status).toBe('Active')

			// Later, on a freshly loaded page, the same name is typed again.
			await gotoCmdbSection(page)
			await typeMunicipality(page, NEW_MUNICIPALITY_NAME)
			const second = await runImport(page, EXPORT_FIXTURE)
			expect(second.status()).toBe(200)
			expect((await second.json()).municipality).toMatchObject({
				uuid: newMunicipalityUuid,
				created: false,
			})
			expect(
				await municipalitiesNamed(ctx, NEW_MUNICIPALITY_NAME),
			).toHaveLength(1)
		} finally {
			await ctx.dispose()
		}
	})

	test('a Cancel the server cannot match to a running import says so, and the import finishes', async ({
		page,
	}) => {
		requireFixture(EXPORT_FIXTURE)
		const section = await gotoCmdbSection(page)
		await chooseMunicipality(page)

		// Hold the upload until the cancel has been answered: the server has
		// no operation to cancel yet, so it answers 404 OPERATION_NOT_FOUND.
		let release: () => void = () => {}
		const held = new Promise<void>((resolve) => {
			release = resolve
		})
		await page.route(IMPORT_ROUTE, async (route) => {
			await held
			await route.continue()
		})
		await page.getByTestId('cmdb-import-file').setInputFiles(EXPORT_FIXTURE)
		const answer = page.waitForResponse(isImportAnswer, { timeout: 120000 })
		await page.getByTestId('cmdb-import-start').click()

		const cancelAnswer = page.waitForResponse((response) =>
			isCancelRequest(response.url(), response.request().method()),
		)
		await section.getByTestId('cmdb-import-cancel').click()
		const cancel = await cancelAnswer
		expect(cancel.status()).toBe(404)
		expect((await cancel.json()).error).toBe('OPERATION_NOT_FOUND')

		// The page says the cancel did not take, in the live region, and the
		// button can be pressed again.
		const status = section.getByTestId('cmdb-import-cancel-status')
		await expect(status).toBeVisible()
		await expect(status).not.toBeEmpty()
		await expect(section.getByTestId('cmdb-import-cancel')).toBeEnabled()

		release()
		expect((await answer).status()).toBe(200)
		await page.unroute(IMPORT_ROUTE)
		await expect(summaryValue(page, 'rowsRead')).toHaveText('2')
		await expect(section.getByTestId('cmdb-import-cancelled')).toHaveCount(0)
	})

	// @e2e cmdb-export-import::the-admin-follows-and-cancels-a-running-import
	test('the admin follows a running import and cancels it', async ({ page }) => {
		// The anonymised export has two data rows, so a real import finishes
		// before a cancel can land between two rows. The server half (stop
		// before the next row, keep the processed rows, report cancelled) is
		// pinned by CmdbExportImportServiceTest::testACancelStopsBetweenRows.
		// Here the server's answers are stubbed with what it sends for a
		// three-row import cancelled after row 1, and the test proves the
		// section's half: the progress, the cancel request for the page's own
		// operation, the "cancelling" status and the cancelled report.
		const section = await gotoCmdbSection(page)
		await chooseMunicipality(page)

		let operationId = ''
		let release: () => void = () => {}
		const held = new Promise<void>((resolve) => {
			release = resolve
		})
		await page.route(PROGRESS_ROUTE, (route) =>
			route.fulfill({
				json: {
					success: true,
					progress: {
						status: 'running',
						processed_items: 1,
						total_items: 3,
						percentage: 33,
					},
				},
			}),
		)
		await page.route(CANCEL_ROUTE, (route) =>
			route.fulfill({ json: { success: true, cancelRequested: true } }),
		)
		await page.route(IMPORT_ROUTE, async (route) => {
			const body = route.request().postDataBuffer()?.toString('latin1') ?? ''
			operationId =
				/name="operationId"\r\n\r\n([^\r\n]+)/.exec(body)?.[1] ?? ''
			await held
			await route.fulfill({
				json: {
					operationId,
					municipality: {
						uuid: municipalityUuid,
						name: MUNICIPALITY_NAME,
						created: false,
					},
					summary: {
						rowsRead: 3,
						created: 0,
						updated: 0,
						unchanged: 1,
						skipped: 0,
						failed: 0,
						warnings: 0,
					},
					importWarnings: [],
					rows: [
						{
							sheet: 'Onbeh Applicaties CMDB',
							row: 2,
							appId: '1234',
							name: 'Aangetekend Mailen',
							outcome: 'unchanged',
							reasons: [],
							warnings: [],
						},
					],
					cancelled: true,
				},
			})
		})

		await page.getByTestId('cmdb-import-file').setInputFiles(EXPORT_FIXTURE)
		await page.getByTestId('cmdb-import-start').click()

		// The progress the server reports is shown while the import runs.
		const progress = section.getByTestId('cmdb-import-progress')
		await expect(progress.getByRole('progressbar')).toBeVisible()
		await expect(progress).toContainText(/1\D+3/, { timeout: 10000 })

		const cancelRequest = page.waitForRequest((request) =>
			isCancelRequest(request.url(), request.method()),
		)
		await section.getByTestId('cmdb-import-cancel').click()
		const cancel = await cancelRequest
		expect(operationId).toMatch(/^cmdb-[A-Za-z0-9-]{8,64}$/)
		expect(new URL(cancel.url()).pathname).toContain(
			`/apps/stackiq/api/cmdb-import/${operationId}/cancel`,
		)
		await expect(section.getByTestId('cmdb-import-cancel-status')).toBeVisible()
		await expect(section.getByTestId('cmdb-import-cancel')).toBeDisabled()

		release()
		await expect(section.getByTestId('cmdb-import-cancelled')).toBeVisible()
		await expect(section.getByTestId('cmdb-import-finished')).toContainText(
			MUNICIPALITY_NAME,
		)
		await expect(reportRows(page)).toHaveCount(1)
		await expect(section.getByTestId('cmdb-import-progress')).toHaveCount(0)
		await page.unroute(IMPORT_ROUTE)
		await page.unroute(CANCEL_ROUTE)
		await page.unroute(PROGRESS_ROUTE)
	})

	// @e2e cmdb-export-import::a-file-that-is-not-xlsx-is-rejected
	test('a CSV, or a text file named .xlsx, is rejected as not xlsx', async ({
		page,
	}) => {
		const ctx = await newApiContext()
		const before = await countWritten(ctx)
		const csv = {
			name: 'applications.csv',
			mimeType: 'text/csv',
			buffer: Buffer.from('APPID;Applicatie Naam\n2;naamtest123\n'),
		}
		const textAsXlsx = {
			name: 'export.xlsx',
			mimeType:
				'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			buffer: Buffer.from('APPID;Applicatie Naam\n2;naamtest123\n'),
		}

		// The endpoint answers 400 NOT_XLSX for both.
		for (const file of [csv, textAsXlsx]) {
			const res = await ctx.post(IMPORT_PATH, {
				multipart: {
					cmdbFile: file,
					municipalityUuid,
				},
			})
			expect(res.status(), file.name).toBe(400)
			expect((await res.json()).error, file.name).toBe('NOT_XLSX')
		}

		// The section shows the NOT_XLSX message for both: for the CSV before
		// anything is sent, for the text file from the server's answer.
		const section = await gotoCmdbSection(page)
		await chooseMunicipality(page)
		const error = section.locator('[data-testid="cmdb-import-error"]')

		await page.locator('[data-testid="cmdb-import-file"]').setInputFiles(csv)
		await expect(error).toBeVisible()
		await expect(error).toContainText('NOT_XLSX')
		await expect(error).toContainText('.xlsx')

		const response = await runImport(page, textAsXlsx)
		expect(response.status()).toBe(400)
		await expect(error).toBeVisible()
		await expect(error).toContainText('NOT_XLSX')

		// No module, usage, contact person or municipality was written.
		expect(await countWritten(ctx)).toEqual(before)
		await ctx.dispose()
	})

	// @e2e cmdb-export-import::a-user-who-is-not-a-nextcloud-admin-cannot-import
	test('a signed-in user who is not a Nextcloud admin is refused', async () => {
		const ctx = await newApiContext()
		const userId = `cmdb-${RUN_ID}`
		const password = `Cmdb-${RUN_ID}-Pw!9`
		const created = await ctx.post('/ocs/v2.php/cloud/users?format=json', {
			form: { userid: userId, password },
		})
		expect(created.ok(), await created.text()).toBe(true)
		const user = await playwrightRequest.newContext({
			baseURL: BASE_URL,
			storageState: { cookies: [], origins: [] },
			httpCredentials: { username: userId, password, send: 'always' },
			extraHTTPHeaders: { 'OCS-APIREQUEST': 'true' },
		})
		try {
			// Prove the context is that user, so a 403 is the rule and not a failed login.
			const whoami = await user.get('/ocs/v2.php/cloud/user?format=json')
			expect(whoami.status()).toBe(200)
			expect((await whoami.json()).ocs.data.id).toBe(userId)

			const before = await countWritten(ctx)
			const res = await user.post(IMPORT_PATH, {
				multipart: {
					cmdbFile: {
						name: 'topdesk-export-anonymised.xlsx',
						mimeType:
							'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
						buffer: fs.readFileSync(EXPORT_FIXTURE),
					},
					municipalityUuid,
				},
			})
			expect(res.status()).toBe(403)
			const cancel = await user.post(`${IMPORT_PATH}/cmdb-abcdefgh/cancel`)
			expect(cancel.status()).toBe(403)
			expect(await countWritten(ctx)).toEqual(before)
		} finally {
			await user.dispose()
			await ctx.delete(`/ocs/v2.php/cloud/users/${userId}?format=json`)
			await ctx.dispose()
		}
	})

	// @e2e cmdb-export-import::imported-owners-are-never-readable-anonymously
	test('the imported owners are not readable without signing in', async () => {
		requireFixture(EXPORT_FIXTURE)
		const ctx = await newApiContext()
		const written = await countWritten(ctx)
		await ctx.dispose()
		expect(
			written.contactPersons,
			'the first import (first test) must have written the owners this test looks for',
		).toBeGreaterThan(0)

		// Inside the test runner a new request context inherits the project's
		// `use` options, including the admin storageState; clear it explicitly.
		const anonymous = await playwrightRequest.newContext({
			baseURL: BASE_URL,
			storageState: { cookies: [], origins: [] },
		})
		try {
			// Prove the context is anonymous before trusting an empty answer.
			const whoami = await anonymous.get(
				'/ocs/v2.php/cloud/user?format=json',
				{
					headers: { 'OCS-APIRequest': 'true' },
				},
			)
			expect(whoami.status(), 'the context must not be signed in').toBe(401)

			// OpenRegister: no contact person and no usage for an anonymous caller.
			for (const schema of [
				config.contactpersoon_schema,
				config.gebruik_schema,
			]) {
				const res = await anonymous.get(
					`/index.php/apps/openregister/api/objects/${config.register}/${schema}?_limit=200`,
				)
				if (res.ok()) {
					const body = await res.json()
					expect(
						body.total ?? (body.results ?? []).length,
						`schema ${schema}`,
					).toBe(0)
				} else {
					expect([401, 403], `schema ${schema}`).toContain(res.status())
				}
			}

			// OpenCatalogi: a search hit for an imported module names nobody.
			const search = await anonymous.get(
				'/index.php/apps/opencatalogi/api/search?_search=naamtest123&_limit=50',
			)
			test.skip(
				search.status() === 404,
				'OpenCatalogi is not installed on this instance.',
			)
			expect(search.ok()).toBe(true)
			const hits = ((await search.json()).results ?? []) as Array<
				Record<string, unknown>
			>
			for (const hit of hits) {
				const text = JSON.stringify(hit)
				for (const value of OWNER_VALUES) {
					expect(text, `search hit ${String(hit.id)}`).not.toContain(value)
				}
				for (const field of ['contactPerson', 'usages']) {
					const value = hit[field]
					const ids = Array.isArray(value) ? value : [value]
					for (const id of ids) {
						expect(
							id === null
								|| id === undefined
								|| typeof id === 'string',
							`${field} of search hit ${String(hit.id)} is an id or empty`,
						).toBe(true)
					}
				}
			}
		} finally {
			await anonymous.dispose()
		}
	})
})
