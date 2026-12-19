/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The organisation form's data and the user account shown on a contact person.
 *
 * @spec openspec/specs/fe-organizations/spec.md
 */

import { describe, expect, it } from 'vitest'
import {
	applyUserInfo,
	contactpersoonKey,
	contactUser,
} from '../../src/components/contactpersoonUser.js'
import {
	emptyOrganisationForm,
	organisationFormData,
	organisationTypeOptions,
} from '../../src/modals/organisationForm.js'

describe('organisationFormData', () => {
	it('starts a new organisation as an empty draft', () => {
		const form = emptyOrganisationForm()
		expect(form.status).toBe('Draft')
		expect(form.name).toBe('')
		expect(form.contactpersonen).toEqual([])
		expect(emptyOrganisationForm()).not.toBe(form)
	})

	it('takes the known fields of an organisation and keeps defaults for empty ones', () => {
		const form = organisationFormData(
			{
				name: 'Gemeente X',
				status: '',
				cbs: 'GM0001',
				contactpersonen: [{ id: 1 }],
				extra: 'no',
			},
			false,
		)
		expect(form.name).toBe('Gemeente X')
		expect(form.cbs).toBe('GM0001')
		expect(form.status).toBe('Draft')
		expect(form.contactpersonen).toEqual([{ id: 1 }])
		expect(form).not.toHaveProperty('extra')
	})

	it('leaves the contact persons out of a copy', () => {
		const form = organisationFormData(
			{ name: 'X', contactpersonen: [{ id: 1 }] },
			true,
		)
		expect(form.name).toBe('X')
		expect(form.contactpersonen).toEqual([])
	})

	it('offers the four organisation types', () => {
		expect(organisationTypeOptions().map((o) => o.value)).toEqual([
			'Municipality',
			'Supplier',
			'Collaboration',
			'Community',
		])
	})
})

describe('contactpersoonKey', () => {
	it('is the id, else the uuid', () => {
		expect(contactpersoonKey({ id: 'a', uuid: 'b' })).toBe('a')
		expect(contactpersoonKey({ uuid: 'b' })).toBe('b')
	})
})

describe('contactUser', () => {
	it("prefers the API user's groups and disabled flag over the data", () => {
		const user = contactUser(
			{ user: { groups: ['admin'], disabled: true } },
			{
				hasUser: true,
				data: { username: 'jan', groups: ['x'], disabled: false },
			},
		)
		expect(user).toEqual({
			hasUser: true,
			username: 'jan',
			groups: ['admin'],
			disabled: true,
		})
	})

	it('falls back to the data, then to defaults', () => {
		expect(
			contactUser(
				{},
				{ hasUser: true, data: { groups: ['x'], disabled: true } },
			),
		).toEqual({
			hasUser: true,
			username: '',
			groups: ['x'],
			disabled: true,
		})
		expect(contactUser({}, { hasUser: false, data: {} })).toEqual({
			hasUser: false,
			username: '',
			groups: [],
			disabled: false,
		})
	})
})

describe('applyUserInfo', () => {
	it('writes the user and maps enabled to disabled, also in the data', () => {
		const contact = { data: {} }
		applyUserInfo(contact, {
			hasUser: true,
			username: 'jan',
			groups: ['g'],
			enabled: false,
			displayName: 'Jan',
			lastLogin: 5,
		})
		expect(contact.user).toEqual({
			hasUser: true,
			username: 'jan',
			groups: ['g'],
			disabled: true,
			displayName: 'Jan',
			lastLogin: 5,
		})
		expect(contact.data).toEqual({
			disabled: true,
			groups: ['g'],
			username: 'jan',
		})
	})

	it('keeps an existing user object, defaults groups and leaves absent data alone', () => {
		const user = { other: 1 }
		const contact = { user }
		applyUserInfo(contact, { hasUser: true, username: 'p', enabled: true })
		expect(contact.user).toBe(user)
		expect(user.other).toBe(1)
		expect(user.groups).toEqual([])
		expect(user.disabled).toBe(false)
		expect(contact).not.toHaveProperty('data')
	})
})
