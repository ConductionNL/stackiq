/*!
 * SPDX-FileCopyrightText: 2026 Conduction / Stackiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A merged-away organisation (the tombstone of an organisation merge) leaves
 * the default Organisations listing, while its record stays reachable by id.
 * The listing hides it through the page's status filter, so the filter must
 * name every status except `merged`, and `merged` must still be a status the
 * schema allows.
 *
 * @spec openspec/specs/organisation-merge/spec.md#scenario-tombstoned-organisation-is-excluded-from-the-default-organisation-listing
 */

import { describe, expect, it } from 'vitest'
import register from '../../lib/Settings/softwarecatalogus_register.json'
import manifest from '../../src/manifest.json'

const statusEnum = register.components.schemas.organization.properties.status.enum
const index = manifest.pages.find((page) => page.id === 'Organisaties')
const detail = manifest.pages.find(
	(page) => page.type === 'detail' && page.config?.schema === 'organization',
)

describe('the default organisation listing and the merge tombstone', () => {
	it('filters the index on every status except merged', () => {
		const shown = index.config.filter.status

		expect(statusEnum).toContain('merged')
		expect(shown).not.toContain('merged')
		expect([...shown].sort()).toEqual(
			statusEnum.filter((status) => status !== 'merged').sort(),
		)
	})

	it('keeps the record resolvable by id: the detail page applies no status filter', () => {
		expect(detail).toBeDefined()
		expect(detail.config.filter?.status).toBeUndefined()
	})
})
