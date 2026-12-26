/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A detail page's note must not say its schema declares no calendar or
 * contacts linkedType when the register fragment declares it, and a note
 * that rules out email must keep that rule true.
 *
 * @spec openspec/specs/catalog-integration-leaves/spec.md
 */

import { describe, expect, it } from 'vitest'
import fragment from '../../lib/Settings/register.d/catalog-integration-leaves.json'
import base from '../../src/manifest.json'

function leavesOf(schema) {
	return fragment.components.schemas[schema]?.configuration?.linkedTypes ?? []
}

/**
 * The detail pages whose note claims a schema declares no linkedType.
 *
 * @return {Array<{id: string, schema: string, note: string}>}
 */
function pagesClaimingNoLeaf() {
	return base.pages
		.filter((page) => page.type === 'detail')
		.map((page) => ({
			id: page.id,
			schema: page.config?.schema,
			note: JSON.stringify(page).replace(/\\"/g, '"'),
		}))
		.filter((page) => /declares NO [^.]*linkedType/.test(page.note))
}

describe('manifest notes about the leaves of a schema', () => {
	it('finds the two detail pages that carry such a note', () => {
		expect(
			pagesClaimingNoLeaf()
				.map((page) => page.id)
				.sort(),
		).toEqual(['ContactpersoonDetail', 'ContractDetail'])
	})

	it.each(pagesClaimingNoLeaf().map((page) => [page.id, page]))(
		'%s does not deny a leaf its schema declares',
		(id, page) => {
			const claim = page.note.match(/declares NO ([^.:]*?)linkedType/)[1]
			for (const leaf of ['calendar', 'contacts']) {
				if (claim.includes(leaf)) {
					expect(
						leavesOf(page.schema),
						`${id} denies ${leaf}`,
					).not.toContain(leaf)
				}
			}
			expect(claim, 'only email is ruled out by name or by pair').toMatch(
				/email/,
			)
			expect(leavesOf(page.schema)).not.toContain('email')
		},
	)
})
