/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-28-architecture-shared-usage-on-views/specs/shared-usage-on-views/spec.md#requirement-req-suv-002-a-shared-application-must-be-drawn-apart-from-an-own-application-without-relying-on-colour
 */

import { describe, expect, it } from 'vitest'
import {
	overlayRows,
	USAGE_ROW_HEIGHT,
	usageOverlayNodes,
} from '../../src/utils/usageOverlay.js'

function t(app, text, vars = {}) {
	return text.replace(/{(\w+)}/g, (_, key) => String(vars[key] ?? ''))
}

const component = {
	id: 'ref-1',
	usage: [{ '@self': { id: 'u-1' }, module: 'm-1', moduleName: 'Zaaksysteem' }],
	deelnamesGebruik: [
		{
			'@self': { id: 'u-2' },
			module: 'm-2',
			moduleName: 'Belastingen',
			_sourceOrganization: 'Gemeente Noord',
		},
	],
}
const both = { own: true, shared: true }

describe('usageOverlayNodes', () => {
	// @spec openspec/specs/module-overlay-rendering/spec.md#scenario-module-node-with-parent-reference-renders-inside-referentiecomponent
	it('nests one own and one shared node inside the component', () => {
		const nodes = usageOverlayNodes(component, {
			show: both,
			width: 200,
			height: 120,
			t,
		})
		expect(nodes).toHaveLength(2)
		for (const node of nodes) {
			expect(node.parentNode).toBe('ref-1')
			expect(node.extent).toBe('parent')
		}
		expect(nodes.map((node) => node.id)).toEqual([
			'ref-1::usage::u-1',
			'ref-1::usage::u-2',
		])
	})

	// @spec openspec/specs/module-overlay-rendering/spec.md#scenario-deelnames-node-has-visual-indicator-of-shared-ownership
	it('marks a shared node by class, badge and accessible name, not by colour', () => {
		const [own, shared] = usageOverlayNodes(component, {
			show: both,
			width: 200,
			height: 120,
			t,
		})
		expect(shared.class).toContain('usage-node--shared')
		expect(shared.data.badge).toBe('Shared')
		expect(shared.data.ariaLabel).toBe('Belastingen, shared by Gemeente Noord')
		// The canvas node announces `label` (CnFlowNode is the focusable element), so it says who shares it; `name` is shown.
		expect(shared.data.label).toBe('Belastingen, shared by Gemeente Noord')
		expect(shared.data.name).toBe('Belastingen')
		expect(shared.data.partner).toBe('Gemeente Noord')
		expect(own.class).toContain('usage-node--own')
		expect(own.data.badge).toBeNull()
		expect(own.data.ariaLabel).toBe('Zaaksysteem')
	})

	it('draws an application both owned and shared once, as owned', () => {
		const node = {
			...component,
			deelnamesGebruik: [
				{
					module: 'm-1',
					moduleName: 'Zaaksysteem',
					_sourceOrganization: 'X',
				},
			],
		}
		const nodes = usageOverlayNodes(node, {
			show: both,
			width: 200,
			height: 120,
			t,
		})
		expect(nodes).toHaveLength(1)
		expect(nodes[0].data.shared).toBe(false)
	})

	it('ends with "+N more" when the usages do not fit the component', () => {
		const many = {
			id: 'ref-2',
			usage: Array.from({ length: 6 }, (_, i) => ({
				id: 'u' + i,
				module: 'm' + i,
				moduleName: 'App ' + i,
			})),
		}
		const height = 32 + 6 + 3 * USAGE_ROW_HEIGHT
		const nodes = usageOverlayNodes(many, { show: both, width: 200, height, t })
		expect(nodes).toHaveLength(3)
		expect(nodes[2].data.label).toBe('+4 more')
		expect(nodes[2].data.more).toBe(4)
		expect(nodes.map((node) => node.position.y)).toEqual([
			height - 6 - 84,
			height - 6 - 56,
			height - 6 - 28,
		])
	})

	it('follows the switches, and draws nothing without a component id or usages', () => {
		expect(
			usageOverlayNodes(component, {
				show: { own: true, shared: false },
				width: 200,
				height: 120,
				t,
			}).map((node) => node.data.name),
		).toEqual(['Zaaksysteem'])
		expect(
			usageOverlayNodes(component, {
				show: { own: false, shared: true },
				width: 200,
				height: 120,
				t,
			}).map((node) => node.data.name),
		).toEqual(['Belastingen'])
		expect(
			usageOverlayNodes(
				{ ...component, id: '' },
				{
					show: both,
					width: 200,
					height: 120,
					t,
				},
			),
		).toEqual([])
		expect(
			usageOverlayNodes(
				{ id: 'x' },
				{ show: both, width: 200, height: 120, t },
			),
		).toEqual([])
	})
})

describe('usageOverlayNodes placement (module-overlay-rendering)', () => {
	const ownOnly = { own: true, shared: false }
	const usages = (n) =>
		Array.from({ length: n }, (_, i) => ({
			'@self': { id: 'u-' + i },
			module: 'm-' + i,
			moduleName: 'App ' + i,
		}))
	const place = (n, height = 200, width = 240) =>
		usageOverlayNodes(
			{ id: 'R1', usage: usages(n) },
			{
				show: ownOnly,
				width,
				height,
				t,
			},
		)

	// @spec openspec/specs/module-overlay-rendering/spec.md#scenario-three-modules-stacked-vertically-inside-referentiecomponent
	it('stacks three applications 28 px apart, the last 6 px above the bottom edge', () => {
		const nodes = place(3)
		const ys = nodes.map((node) => node.position.y)
		expect(ys).toEqual([200 - 6 - 84, 200 - 6 - 56, 200 - 6 - 28])
		expect(ys[1] - ys[0]).toBe(28)
		expect(ys[2] - ys[1]).toBe(28)
		// A row is 4 px shorter than its slot, so no node overlaps the next.
		expect(nodes[0].style.height).toBe('24px')
	})

	// @spec openspec/specs/module-overlay-rendering/spec.md#scenario-single-module-uses-available-space
	it('lets a single application span the width less 6 px a side on the bottom row', () => {
		const [node] = place(1, 120, 200)
		expect(node.style.width).toBe('188px')
		expect(node.position).toEqual({ x: 6, y: 120 - 6 - 28 })
	})

	// @spec openspec/specs/module-overlay-rendering/spec.md#scenario-module-node-respects-parent-bounds
	it('keeps every node inside the component and below its 32 px header', () => {
		for (const node of place(3)) {
			expect(node.position.x).toBe(6)
			expect(node.position.y).toBeGreaterThanOrEqual(32)
			expect(node.position.y + 24).toBeLessThanOrEqual(200 - 6)
			expect(node.parentNode).toBe('R1')
			expect(node.extent).toBe('parent')
		}
		expect(place(1, 120, 300)[0].style.width).toBe('288px')
	})

	// @spec openspec/specs/module-overlay-rendering/spec.md#scenario-module-appears-in-multiple-referentiecomponenten
	it('draws one node per component for an application on three components, with distinct ids', () => {
		const usage = [
			{ '@self': { id: 'u-1' }, module: 'm-1', moduleName: 'Topdesk' },
		]
		const ids = ['R1', 'R2', 'R3'].flatMap((id) =>
			usageOverlayNodes(
				{ id, usage },
				{
					show: ownOnly,
					width: 200,
					height: 120,
					t,
				},
			),
		)
		expect(ids.map((node) => node.id)).toEqual([
			'R1::usage::u-1',
			'R2::usage::u-1',
			'R3::usage::u-1',
		])
		expect(ids.map((node) => node.parentNode)).toEqual(['R1', 'R2', 'R3'])
	})
})

describe('overlayRows', () => {
	it('lists own first, then shared', () => {
		expect(overlayRows(component, both).map((row) => row.shared)).toEqual([
			false,
			true,
		])
		expect(overlayRows(component, { own: false, shared: false })).toEqual([])
	})

	// @spec openspec/specs/deelnames-gebruik/spec.md#scenario-deelnames-nodes-are-distinguishable-in-node-lists
	it('lists the shared applications apart from the own ones, each naming its partner', () => {
		const nodes = usageOverlayNodes(component, {
			show: both,
			width: 200,
			height: 120,
			t,
		})
		expect(nodes.map((node) => [node.data.shared, node.data.partner])).toEqual([
			[false, null],
			[true, 'Gemeente Noord'],
		])
		expect(nodes[1].data.label).toContain('Gemeente Noord')
	})
})
