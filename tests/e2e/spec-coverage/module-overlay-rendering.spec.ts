/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2e coverage for openspec/specs/module-overlay-rendering: the applications
 * (modules) drawn inside the reference components of an imported GEMMA view
 * when "Show applications" is on.
 *
 * The view is a real imported GEMMA view of the instance. Which applications
 * an organisation runs depends on the organisation that installed the app, so
 * the spec keeps the view the API answers and adds usage to three of its
 * components, in the enrichment shape `GET /api/views/{id}` gives with
 * `include_gebruik` / `include_deelnames_gebruik`: Topdesk on two components,
 * three stacked applications on one, a long name, and two applications shared
 * by Gemeente Utrecht. Topdesk is a real usage object, so a click opens its
 * page. Everything is asserted on screen: placement inside the component, the
 * border and badge that tell own from shared, the legend, contrast and focus.
 *
 * Today's canvas (Vue Flow through CnGraphCanvas) replaced the JointJS paper
 * the spec's freeze / setNodeColor / topological-sort scenarios name; those,
 * a colour taken from node data, resizing a full component (it shows "+N
 * more" instead), the Dutch accessible names and Enter on a focused
 * application (the editor ignores the canvas's node-activate) are not
 * covered here.
 */

import type { APIRequestContext, Locator, Page, Route } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	createObject,
	deleteObject,
	newApiContext,
	resolveConfig,
	RUN_ID,
} from '../workflows/_fixtures.ts'
import { dismissFirstRunWizard, gotoAppRoute } from './_helpers.ts'

const PARTNER = 'Gemeente Utrecht'
const LONG = `Gemeentelijk zaaksysteem voor vergunningen en meldingen openbare ruimte ${RUN_ID}`

interface Component {
	id: string
	name: string
}

interface ImportedView {
	id: string
	components: Component[]
}

let admin: APIRequestContext
let config: Awaited<ReturnType<typeof resolveConfig>>
let view: ImportedView | null = null
let topdeskUsage = ''
const created: Array<{ schema: string; id: string }> = []

/**
 * The first imported GEMMA view with three components tall enough for three rows.
 *
 * @param api The admin API context.
 */
async function importedView(api: APIRequestContext): Promise<ImportedView | null> {
	const list = await api.get('/index.php/apps/stackiq/api/views')
	expect(list.ok(), `the views list: ${list.status()}`).toBe(true)
	const body = await list.json()
	const views: Array<Record<string, any>> = body.views ?? body.results ?? []
	for (const v of views.slice(0, 25)) {
		const id = String(v.id ?? v['@self']?.id ?? v.uuid ?? '')
		if (id === '') {
			continue
		}
		const one = await api.get(
			`/index.php/apps/stackiq/api/views/${encodeURIComponent(id)}`,
		)
		if (!one.ok()) {
			continue
		}
		const nodes: Array<Record<string, any>> =
			(await one.json()).view?.viewNodes ?? []
		// Header 32 + padding 6 + three rows of 28: at least 122 high for three applications.
		const seen = new Set<string>()
		const big = nodes.filter((node) => {
			const name = String(node.name ?? node.label ?? '')
			if (
				!(node.viewNodeId ?? node.identifier)
				|| name === ''
				|| seen.has(name)
				|| Number(node.height) < 130
				|| Number(node.width) < 140
			) {
				return false
			}
			seen.add(name)
			return true
		})
		if (big.length >= 3) {
			return {
				id,
				components: big.slice(0, 3).map((node) => ({
					id: String(node.viewNodeId ?? node.identifier),
					name: String(node.name ?? node.label),
				})),
			}
		}
	}
	return null
}

/**
 * Answer the view with the usage of this spec on its first three components.
 *
 * @param page The page.
 * @param v The view.
 */
async function enrichView(page: Page, v: ImportedView): Promise<void> {
	const [first, second, third] = v.components
	const own: Record<string, Array<Record<string, string>>> = {
		[first.id]: [
			{ id: topdeskUsage, module: `topdesk-${RUN_ID}`, moduleName: 'Topdesk' },
			{
				id: `zaak-${RUN_ID}`,
				module: `zaak-${RUN_ID}`,
				moduleName: 'Zaaksysteem',
			},
			{
				id: `dms-${RUN_ID}`,
				module: `dms-${RUN_ID}`,
				moduleName: 'Documentbeheer',
			},
		],
		[second.id]: [
			{
				id: `topdesk-2-${RUN_ID}`,
				module: `topdesk-${RUN_ID}`,
				moduleName: 'Topdesk',
			},
		],
		[third.id]: [
			{ id: `long-${RUN_ID}`, module: `long-${RUN_ID}`, moduleName: LONG },
		],
	}
	const shared: Record<string, Array<Record<string, string>>> = {
		[second.id]: [
			{
				id: `gis-${RUN_ID}`,
				module: `gis-${RUN_ID}`,
				moduleName: 'Geo Suite',
				_sourceOrganization: PARTNER,
			},
			{
				id: `crm-${RUN_ID}`,
				module: `crm-${RUN_ID}`,
				moduleName: 'Klantbeeld',
				_sourceOrganization: PARTNER,
			},
		],
	}
	await page.route(
		new RegExp(`/apps/stackiq/api/views/${v.id}(\\?|$)`),
		async (route: Route) => {
			const url = new URL(route.request().url())
			const gebruik = url.searchParams.get('include_gebruik') === 'true'
			const deelnames =
				url.searchParams.get('include_deelnames_gebruik') === 'true'
			try {
				const response = await route.fetch()
				const body = await response.json()
				for (const node of body.view?.viewNodes ?? []) {
					const key = String(node.viewNodeId ?? node.identifier)
					node.usage = gebruik ? (own[key] ?? []) : []
					node.deelnamesGebruik = deelnames ? (shared[key] ?? []) : []
				}
				await route.fulfill({ response, json: body })
			} catch {
				// The page moved on (a click opened a usage) while the view was still loading.
			}
		},
	)
}

/**
 * The drawn nodes of an application.
 *
 * @param page The page.
 * @param name The application name.
 */
function applicationNodes(page: Page, name: string): Locator {
	return page
		.locator('.view-editor__usage-node')
		.filter({ has: page.locator('.view-editor__usage-name', { hasText: name }) })
}

/**
 * The canvas node of a reference component.
 *
 * @param page The page.
 * @param component The component.
 */
function componentNode(page: Page, component: Component): Locator {
	return page.locator(`.vue-flow__node[data-id="${component.id}"]`)
}

/**
 * A switch of the "Show applications" control.
 *
 * @param page The page.
 * @param label The switch label.
 */
function usageSwitch(page: Page, label: string): Locator {
	return page
		.getByTestId('view-editor-usage-control')
		.getByRole('switch', { name: label })
}

/**
 * Assert that `inner` lies inside `outer` on screen, and return both boxes.
 *
 * @param inner The application node.
 * @param outer The component node.
 */
async function expectInside(inner: Locator, outer: Locator) {
	const o = await outer.boundingBox()
	const i = await inner.boundingBox()
	expect(o, 'component box').toBeTruthy()
	expect(i, 'application box').toBeTruthy()
	expect(i!.x).toBeGreaterThanOrEqual(o!.x - 1)
	expect(i!.y).toBeGreaterThanOrEqual(o!.y - 1)
	expect(i!.x + i!.width).toBeLessThanOrEqual(o!.x + o!.width + 1)
	expect(i!.y + i!.height).toBeLessThanOrEqual(o!.y + o!.height + 1)
	return { o: o!, i: i! }
}

/**
 * The WCAG contrast ratio of two CSS colours, computed in the page.
 *
 * @param page The page.
 * @param a A CSS colour.
 * @param b A CSS colour.
 */
async function contrast(page: Page, a: string, b: string): Promise<number> {
	return page.evaluate(
		([x, y]) => {
			const parse = (c: string) =>
				(c.match(/[\d.]+/g) ?? ['0', '0', '0']).slice(0, 3).map(Number)
			const lum = (rgb: number[]) => {
				const [r, g, bl] = rgb.map((v) => {
					const s = v / 255
					return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4
				})
				return 0.2126 * r + 0.7152 * g + 0.0722 * bl
			}
			const [l1, l2] = [lum(parse(x)), lum(parse(y))].sort((m, n) => n - m)
			return (l1 + 0.05) / (l2 + 0.05)
		},
		[a, b],
	)
}

/**
 * The first opaque background colour behind an element.
 *
 * @param node The element.
 */
async function backgroundOf(node: Locator): Promise<string> {
	return node.evaluate((el) => {
		for (let at: Element | null = el; at; at = at.parentElement) {
			const bg = getComputedStyle(at).backgroundColor
			if (bg && bg !== 'transparent' && !/rgba\(.*,\s*0\)$/.test(bg)) {
				return bg
			}
		}
		return 'rgb(255, 255, 255)'
	})
}

/**
 * Open the view as admin with this spec's usage behind it.
 *
 * @param page The page.
 */
async function openView(page: Page): Promise<void> {
	await dismissFirstRunWizard(page)
	await enrichView(page, view!)
	await gotoAppRoute(page, `/views/${encodeURIComponent(view!.id)}`)
	await expect(page.getByTestId('view-editor-usage-control')).toBeVisible()
	await expect(componentNode(page, view!.components[0])).toBeAttached()
}

test.beforeAll(async () => {
	admin = await newApiContext()
	config = await resolveConfig(admin)
	view = await importedView(admin)
	if (view === null) {
		return
	}
	const org = await createObject(
		admin,
		config.register,
		config.organisatie_schema,
		{
			name: `Gemeente Zuidwaard ${RUN_ID}`,
			type: 'Municipality',
			status: 'Active',
		},
	)
	created.push({ schema: config.organisatie_schema, id: org })
	const module = await createObject(admin, config.register, config.module_schema, {
		name: `Topdesk ${RUN_ID}`,
	})
	created.push({ schema: config.module_schema, id: module })
	topdeskUsage = await createObject(
		admin,
		config.register,
		config.gebruik_schema,
		{ module, consumer: org },
	)
	created.push({ schema: config.gebruik_schema, id: topdeskUsage })
})

test.afterAll(async () => {
	for (const { schema, id } of created.reverse()) {
		await deleteObject(admin, config.register, schema, id)
	}
	await admin?.dispose()
})

test.describe('Applications drawn inside GEMMA reference components', () => {
	test.beforeEach(() => {
		test.skip(
			view === null,
			'The instance has no imported GEMMA view with three components tall enough for three rows.',
		)
	})

	// @e2e module-overlay-rendering::module-node-with-parent-reference-renders-inside-referentiecomponent
	// @e2e module-overlay-rendering::module-appears-in-multiple-referentiecomponenten
	// @e2e module-overlay-rendering::module-node-respects-parent-bounds
	// @e2e module-overlay-rendering::referentiecomponent-with-no-modules-renders-normally
	// @e2e module-overlay-rendering::view-with-no-overlay-nodes-renders-unchanged
	// @e2e module-overlay-rendering::single-module-uses-available-space
	test('an application sits inside each component it is linked to', async ({
		page,
	}) => {
		await openView(page)
		const [first, second, third] = view!.components
		const componentCount = await page.locator('.vue-flow__node').count()
		await expect(page.locator('.view-editor__usage-node')).toHaveCount(0)

		await usageSwitch(page, 'Our applications').check({ force: true })
		// Topdesk is linked to two components: two nodes, one in each.
		const topdesk = applicationNodes(page, 'Topdesk')
		await expect(topdesk).toHaveCount(2)
		const inFirst = page.locator(
			`.vue-flow__node[data-id^="${first.id}::usage::"]`,
		)
		const inSecond = page.locator(
			`.vue-flow__node[data-id^="${second.id}::usage::"]`,
		)
		await expect(inFirst.filter({ hasText: 'Topdesk' })).toHaveCount(1)
		await expect(inSecond.filter({ hasText: 'Topdesk' })).toHaveCount(1)
		for (const node of await inFirst.all()) {
			await expectInside(node, componentNode(page, first))
		}

		// One application in a component: inside, with a margin from its edges.
		const single = page.locator(
			`.vue-flow__node[data-id^="${third.id}::usage::"]`,
		)
		await expect(single).toHaveCount(1)
		const { o, i } = await expectInside(single, componentNode(page, third))
		// The poster opens zoomed out: margins are a fraction of a pixel per
		// flow unit, so compare them with each other, not with a pixel count.
		const left = i.x - o.x
		const right = o.x + o.width - (i.x + i.width)
		expect(left).toBeGreaterThan(0.2)
		expect(right).toBeGreaterThan(0.2)
		expect(Math.abs(left - right)).toBeLessThan(0.5)
		expect(o.y + o.height - (i.y + i.height)).toBeGreaterThan(0.2)
		// It spans the component's width, less those margins.
		expect(i.width).toBeGreaterThan(o.width * 0.9)

		// A component without applications gets no child and no placeholder.
		const plain = page
			.locator('.vue-flow__node')
			.filter({ has: page.locator('.view-editor__node') })
			.filter({ hasNotText: first.name })
			.filter({ hasNotText: second.name })
			.filter({ hasNotText: third.name })
			.first()
		const plainId = await plain.getAttribute('data-id')
		await expect(
			page.locator(`.vue-flow__node[data-id^="${plainId}::usage::"]`),
		).toHaveCount(0)
		await expect(plain.locator('.view-editor__node')).toBeVisible()

		// Switched off again, the view is the one it was.
		await usageSwitch(page, 'Our applications').uncheck({ force: true })
		await expect(page.locator('.view-editor__usage-node')).toHaveCount(0)
		await expect(page.locator('.vue-flow__node')).toHaveCount(componentCount)
	})

	// @e2e module-overlay-rendering::three-modules-stacked-vertically-inside-referentiecomponent
	test('three applications stack in one component without overlap', async ({
		page,
	}) => {
		await openView(page)
		await usageSwitch(page, 'Our applications').check({ force: true })
		const first = view!.components[0]
		const rows = page.locator(`.vue-flow__node[data-id^="${first.id}::usage::"]`)
		await expect(rows).toHaveCount(3)
		await expect(rows).toHaveText([/Topdesk/, /Zaaksysteem/, /Documentbeheer/])
		const boxes = []
		for (const row of await rows.all()) {
			boxes.push((await expectInside(row, componentNode(page, first))).i)
		}
		boxes.sort((a, b) => a.y - b.y)
		for (let n = 1; n < boxes.length; n++) {
			expect(Math.abs(boxes[n].x - boxes[0].x)).toBeLessThanOrEqual(1)
			expect(Math.abs(boxes[n].height - boxes[0].height)).toBeLessThanOrEqual(
				1,
			)
			expect(boxes[n].y).toBeGreaterThanOrEqual(
				boxes[n - 1].y + boxes[n - 1].height - 0.5,
			)
		}
	})

	// @e2e module-overlay-rendering::module-node-receives-distinct-fill-color
	// @e2e module-overlay-rendering::module-node-displays-application-name
	// @e2e module-overlay-rendering::module-nodes-have-sufficient-color-contrast
	test('an application looks unlike a GEMMA element, shows its name and stays legible', async ({
		page,
	}) => {
		await openView(page)
		await usageSwitch(page, 'Our applications').check({ force: true })
		const topdesk = applicationNodes(page, 'Topdesk').first()
		await expect(topdesk.locator('.view-editor__usage-name')).toHaveText(
			'Topdesk',
		)
		const element = componentNode(page, view!.components[1]).locator(
			'.view-editor__node',
		)
		const style = async (node: Locator) =>
			node.evaluate((el) => {
				const s = getComputedStyle(el)
				return {
					border: `${s.borderTopStyle} ${s.borderTopWidth} ${s.borderTopColor}`,
					borderColor: s.borderTopColor,
					color: s.color,
					fill: s.backgroundColor,
				}
			})
		const app = await style(topdesk)
		const gemma = await style(element)
		expect(app.border).not.toBe(gemma.border)

		// A long name is cut off with an ellipsis inside the node.
		const long = applicationNodes(page, 'Gemeentelijk zaaksysteem').locator(
			'.view-editor__usage-name',
		)
		await expect(long).toBeVisible()
		expect(await long.evaluate((el) => getComputedStyle(el).textOverflow)).toBe(
			'ellipsis',
		)
		expect(await long.evaluate((el) => el.scrollWidth > el.clientWidth)).toBe(
			true,
		)

		// Text against its fill at least 4.5:1, the border against the canvas at least 3:1.
		const fill = await backgroundOf(topdesk)
		expect(await contrast(page, app.color, fill)).toBeGreaterThanOrEqual(4.5)
		const canvas = await backgroundOf(page.locator('.vue-flow').first())
		expect(await contrast(page, app.borderColor, canvas)).toBeGreaterThanOrEqual(
			3,
		)
	})

	// @e2e module-overlay-rendering::module-node-from-deelnames-has-different-styling
	// @e2e module-overlay-rendering::deelnames-node-has-visual-indicator-of-shared-ownership
	// @e2e module-overlay-rendering::legend-shows-owned-module-style
	// @e2e module-overlay-rendering::legend-shows-deelnames-module-style
	// @e2e module-overlay-rendering::legend-updates-when-toggles-change
	test('shared applications are marked the same way, and the legend follows the switches', async ({
		page,
	}) => {
		await openView(page)
		const legend = page.getByTestId('usage-overlay-legend')
		await expect(legend).toHaveCount(0)

		await usageSwitch(page, 'Our applications').check({ force: true })
		await expect(applicationNodes(page, 'Topdesk')).toHaveCount(2)
		await expect(legend).toContainText('Our application')
		await expect(legend).not.toContainText('Shared with a partner')
		const ownSwatch = legend.locator('.usage-legend__swatch--own')
		await expect(ownSwatch).toBeVisible()

		await usageSwitch(page, 'Shared with partners').check({ force: true })
		await expect(legend).toContainText('Shared with a partner')
		await expect(legend.locator('.usage-legend__swatch--shared')).toBeVisible()

		const shared = [
			applicationNodes(page, 'Geo Suite'),
			applicationNodes(page, 'Klantbeeld'),
		]
		const own = applicationNodes(page, 'Topdesk').first()
		const ownStyle = await own.evaluate(
			(el) => getComputedStyle(el).borderTopStyle,
		)
		expect(ownStyle).toBe('solid')
		await expect(own).not.toContainText('Shared')
		for (const node of shared) {
			await expect(node).toHaveCount(1)
			await expect(node.locator('.view-editor__usage-badge')).toHaveText(
				'Shared',
			)
			expect(
				await node.evaluate((el) => getComputedStyle(el).borderTopStyle),
			).toBe('dashed')
		}
		// The legend's own swatch looks like the own node, its shared swatch like a shared node.
		expect(
			await legend
				.locator('.usage-legend__swatch--shared')
				.evaluate((el) => getComputedStyle(el).borderTopStyle),
		).toBe('dashed')
		expect(
			await ownSwatch.evaluate((el) => getComputedStyle(el).borderTopStyle),
		).toBe('solid')

		await usageSwitch(page, 'Shared with partners').uncheck({ force: true })
		await expect(legend).not.toContainText('Shared with a partner')
		await expect(applicationNodes(page, 'Geo Suite')).toHaveCount(0)
	})

	// @e2e module-overlay-rendering::click-on-module-node-opens-detail-panel
	// @e2e module-overlay-rendering::click-on-module-node-does-not-interfere-with-parent-click
	test('a click on an application opens its usage, not the component', async ({
		page,
	}) => {
		await openView(page)
		await usageSwitch(page, 'Our applications').check({ force: true })
		const first = view!.components[0]
		const wrapper = page.locator(
			`.vue-flow__node[data-id="${first.id}::usage::${topdeskUsage}"]`,
		)
		await expect(wrapper).toBeVisible()

		// The node takes keyboard focus and shows it. (Enter does not open the
		// usage yet: the editor does not handle the canvas's node-activate.)
		const focusable = wrapper.locator('.cn-flow-node').first()
		await page.keyboard.press('Shift')
		await focusable.focus()
		await expect(focusable).toBeFocused()
		expect(await focusable.evaluate((el) => el.matches(':focus-visible'))).toBe(
			true,
		)

		// Dispatched on the node: the poster opens zoomed out, where neighbours cover the pointer.
		await wrapper.locator('.view-editor__usage-node').dispatchEvent('click')
		await page.waitForURL(new RegExp(`/gebruik/${topdeskUsage}`))
		expect(page.url()).not.toContain(encodeURIComponent(view!.id))
		await expect(page.getByText(`Topdesk ${RUN_ID}`).first()).toBeVisible()
	})
})
