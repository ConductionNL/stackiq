/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every page that mounts PublicationAction reads the record's rights, so a
 * reader the server refuses (publish, withdraw, edit all answer 403) is not
 * offered the Withdraw or Edit controls: the page withdraws them while
 * `@self.can.update` is false.
 *
 * @spec openspec/specs/open-data-publishing/spec.md
 */

import { describe, expect, it } from 'vitest'
import base from '../../src/manifest.json'

describe('pages with the publication actions', () => {
	const pages = base.pages.filter(
		(page) => page.actionsComponent === 'PublicationAction',
	)

	it('exist', () => {
		expect(pages.length).toBeGreaterThan(0)
	})

	it.each(pages.map((page) => [page.id, page]))(
		'%s reads the record rights',
		(id, page) => {
			expect(page.config.permissions).toBe(true)
		},
	)
})
