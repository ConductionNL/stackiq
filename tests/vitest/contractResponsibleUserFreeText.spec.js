// @vitest-environment jsdom
/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * A free-text value is not accepted as the contract's responsible user
 * (contracts-expiry-and-owner REQ-CEO-004): the contract form's user picker
 * only offers what the Nextcloud user search answers, so a typed name that
 * matches no user leaves nothing to pick and `responsibleUser` empty.
 *
 * The library's CnFormDialog methods run with a small state as `this`, over
 * the app's real contract schema and fragment, with the core autocomplete
 * call mocked to answer no users.
 *
 * @spec openspec/specs/contract-expiry-and-owner/spec.md#requirement-req-ceo-004-a-contract-shall-name-one-responsible-nextcloud-user-picked-from-the-users-of-the-instance
 */

import { describe, expect, it, vi } from 'vitest'
import fragment from '../../lib/Settings/register.d/contracts-expiry-and-owner.json'
import register from '../../lib/Settings/softwarecatalogus_register.json'

const searched = []

vi.mock('@nextcloud/axios', () => ({
	default: {
		get: vi.fn(async (url, config) => {
			searched.push(config?.params?.search)
			return { data: { ocs: { data: [] } } }
		}),
	},
}))

vi.mock('@nextcloud/router', async (importOriginal) => ({
	...(await importOriginal()),
	generateOcsUrl: (path) => '/ocs/v2.php/' + path,
}))

const { fieldsFromSchema } =
	await import('../../node_modules/@conduction/nextcloud-vue/src/utils/schema.js')
const { default: CnFormDialog } =
	await import('../../node_modules/@conduction/nextcloud-vue/src/components/CnFormDialog/CnFormDialog.vue')

const contract = register.components.schemas.catalogContract
const schema = {
	...contract,
	properties: {
		...contract.properties,
		responsibleUser:
			fragment.components.schemas.catalogContract.properties.responsibleUser,
	},
}

/**
 * A form state with CnFormDialog's methods bound to it.
 *
 * @return {object} The state.
 */
function formState() {
	const state = {
		schema,
		formData: {},
		referenceLabels: {},
		asyncState: { responsibleUser: { loading: false, options: [] } },
	}
	for (const [name, method] of Object.entries(CnFormDialog.methods)) {
		state[name] = method.bind(state)
	}
	return state
}

describe('a free-text responsible user', () => {
	const field = fieldsFromSchema(schema).find((f) => f.key === 'responsibleUser')

	it('is a searched user picker, not a field that takes typed text', () => {
		const state = formState()
		expect(state.isUserField(field)).toBe(true)
		expect(field.widget).toBe('user')
		expect(field.taggable).toBeUndefined()
	})

	it('offers no value and leaves responsibleUser empty for a name no user matches', async () => {
		const state = formState()

		await state.loadAsyncOptions(field, 'Nobody Byname')

		expect(searched).toContain('Nobody Byname')
		expect(state.getEffectiveOptions(field)).toEqual([])
		expect(state.formData.responsibleUser).toBeUndefined()
	})
})
