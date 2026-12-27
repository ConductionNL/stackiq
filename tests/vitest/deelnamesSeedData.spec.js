/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The seed data a developer verifies shared usage (deelnames) against: one
 * usage with another organisation as participant, one with two participants
 * that exist, and a participant that owns no usage itself.
 *
 * @spec openspec/specs/deelnames-gebruik/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const register = JSON.parse(
	readFileSync(
		resolve(__dirname, '../../lib/Settings/softwarecatalogus_register.json'),
		'utf8',
	),
)
const objects = register.components.objects
const usages = objects.filter((object) => object['@self'].schema === 'usage')
const organisations = objects.filter(
	(object) => object['@self'].schema === 'organization',
)

/**
 * The slug an `@ref:organization:<slug>` reference points at.
 *
 * @param {string} reference The reference.
 * @return {string} The slug.
 */
const slugOf = (reference) => reference.replace('@ref:organization:', '')

const organisationSlugs = organisations.map((organisation) => organisation['@self'].slug)

describe('the shared usage seed data', () => {
	it('has a usage owned by one organisation and shared with a different one', () => {
		const shared = usages.filter(
			(usage) =>
				(usage.participants ?? []).length > 0
				&& usage.participants.every(
					(participant) => participant !== usage.consumer,
				),
		)

		expect(shared.length).toBeGreaterThan(0)
	})

	it('has a usage with two or more participants, each an organisation that exists', () => {
		const many = usages.filter((usage) => (usage.participants ?? []).length >= 2)

		expect(many.length).toBeGreaterThan(0)
		for (const usage of many) {
			for (const participant of usage.participants) {
				expect(organisationSlugs).toContain(slugOf(participant))
			}
		}
	})

	it('has an organisation that owns no usage and takes part in one', () => {
		const owners = new Set(usages.map((usage) => slugOf(usage.consumer)))
		const participants = new Set(
			usages.flatMap((usage) => (usage.participants ?? []).map(slugOf)),
		)
		const onlyParticipating = [...participants].filter((slug) => !owners.has(slug))

		expect(onlyParticipating.length).toBeGreaterThan(0)
		for (const slug of onlyParticipating) {
			expect(organisationSlugs).toContain(slug)
		}
	})
})
