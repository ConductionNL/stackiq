/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A process can point at a GEMMA reference process, and its page shows that
 * reference: the process schema's referenceProcess is a related-object
 * reference to an imported architecture element of type BusinessProcess,
 * and the process detail page's data card includes it, which the library
 * renders by name with a link to the element's page (business-process-mapping,
 * "A process points at its GEMMA reference process").
 *
 * @spec openspec/specs/business-process-mapping/spec.md
 */

import { describe, expect, it } from 'vitest'
import fragment from '../../lib/Settings/register.d/architecture-process-mapping.json'
import pages from '../../src/manifest.d/architecture-process-mapping.json'

describe('a process and its GEMMA reference process', () => {
	it('references an imported BusinessProcess element', () => {
		const reference = fragment.components.schemas.process.properties.referenceProcess

		expect(reference.$ref).toBe('#/components/schemas/element')
		expect(reference.objectConfiguration).toEqual({
			handling: 'related-object',
			queryParams: 'type=BusinessProcess',
		})
	})

	it('shows the reference on the process page', () => {
		const page = pages.pages.find((p) => p.id === 'ProcesDetail')
		const data = page.config.widgets.find((w) => w.type === 'data')

		expect(data.content.include).toContain('referenceProcess')
	})
})
