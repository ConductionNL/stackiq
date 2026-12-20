// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Data tab's example data card (board SkSettingsData, card
 * "Voorbeeldgegevens"): it reads the datasets the setup status offers, says
 * how many objects the shipped one carries, loads it through the setup
 * action the wizard posts, and offers nothing when no dataset ships.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/tasks.md#2-1
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const api = vi.hoisted(() => ({
	calls: [],
	datasets: [],
	answer: { success: true },
	fail: null,
}))
const dialogs = vi.hoisted(() => ({ showError: vi.fn(), showSuccess: vi.fn() }))

vi.mock('@nextcloud/dialogs', () => dialogs)
vi.mock('@nextcloud/l10n', () => {
	const fill = (text, vars = {}) =>
		text.replace(/{(\w+)}/g, (match, key) => (key in vars ? vars[key] : match))
	return {
		translate: (app, text, vars) => fill(text, vars),
		translatePlural: (app, one, many, count, vars) =>
			fill(count === 1 ? one : many, vars),
	}
})
vi.mock('../../src/utils/adminApi.js', () => ({
	apiRequest: async (route, init) => {
		api.calls.push(init === undefined ? [route] : [route, init])
		if (api.fail) {
			throw api.fail
		}
		return route === 'setup/status' ? { datasets: api.datasets } : api.answer
	},
}))

const { default: ExampleData } =
	await import('../../src/views/settings/sections/ExampleData.vue')

const stubs = {
	NcSettingsSection: {
		props: ['name', 'description'],
		template:
			'<section><h2>{{ name }}</h2><p class="desc">{{ description }}</p><slot /></section>',
	},
	NcNoteCard: {
		props: ['type'],
		template: '<div :data-note="type"><slot /></div>',
	},
	NcButton: {
		props: ['disabled'],
		emits: ['click'],
		template:
			'<button v-bind="$attrs" :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
	},
	NcLoadingIcon: { template: '<span class="spinner" />' },
	TrayArrowUp: true,
}

const SHIPPED = [
	{ id: 'none', label: 'None, I will set this up myself', objectCount: 0 },
	{ id: 'demo', label: 'Example data', objectCount: 76 },
]

/**
 * Mount the card once the setup status answered.
 *
 * @return {Promise<object>} The wrapper.
 */
async function mountCard() {
	const wrapper = mount(ExampleData, { global: { stubs } })
	await flushPromises()
	return wrapper
}

const loadButton = (wrapper) => wrapper.find('[data-testid="example-data-load"]')

beforeEach(() => {
	api.calls = []
	api.datasets = SHIPPED
	api.answer = { success: true, message: 'Imported 76 demo object(s).' }
	api.fail = null
	vi.clearAllMocks()
})

describe('the example data card', () => {
	it('draws the board card: title, description, what loads, one button', async () => {
		const wrapper = await mountCard()

		expect(wrapper.find('h2').text()).toBe('Example data')
		expect(wrapper.find('.desc').text()).toBe(
			'Puts a set of examples in place, so a new installation can be tried right away',
		)
		expect(wrapper.find('[data-note="info"]').text()).toBe(
			'Loads 76 example objects for every schema this app supplies. Safe to run more than once.',
		)
		expect(loadButton(wrapper).text()).toBe('Load example data')
		expect(loadButton(wrapper).attributes('disabled')).toBeUndefined()
		expect(api.calls).toEqual([['setup/status']])
	})

	it('names the applications, organisations, connections and contracts it loads, as the board draws', async () => {
		api.datasets = [
			SHIPPED[0],
			{
				...SHIPPED[1],
				objectsPerSchema: {
					module: 10,
					organization: 7,
					connection: 6,
					catalogContract: 1,
					usage: 8,
				},
			},
		]
		const wrapper = await mountCard()

		expect(wrapper.find('[data-note="info"]').text()).toBe(
			'Loads 10 applications, 7 organisations, 6 connections and 1 contract, among 76 example objects. Safe to run more than once.',
		)
	})

	it('falls back to the total when the dataset lacks one of the four named types', async () => {
		api.datasets = [
			SHIPPED[0],
			{
				...SHIPPED[1],
				objectsPerSchema: { module: 10, organization: 7, connection: 6 },
			},
		]
		const wrapper = await mountCard()

		expect(wrapper.find('[data-note="info"]').text()).toBe(
			'Loads 76 example objects for every schema this app supplies. Safe to run more than once.',
		)
	})

	it('loads the shipped dataset through the setup action', async () => {
		const wrapper = await mountCard()

		await loadButton(wrapper).trigger('click')
		await flushPromises()

		expect(api.calls.slice(1)).toEqual([
			[
				'setup/action/load-demo-data',
				{ method: 'POST', body: { dataset: 'demo' } },
			],
		])
		expect(dialogs.showSuccess).toHaveBeenCalledWith('Example data loaded')
	})

	it('says why when the import fails, whether refused or answered unsuccessful', async () => {
		const wrapper = await mountCard()
		api.answer = {
			success: false,
			message: 'Could not import the demo data: no register',
		}

		await loadButton(wrapper).trigger('click')
		await flushPromises()
		expect(dialogs.showError).toHaveBeenCalledWith(
			'Could not load the example data: Could not import the demo data: no register',
		)

		api.fail = new Error('Forbidden')
		await loadButton(wrapper).trigger('click')
		await flushPromises()
		expect(dialogs.showError).toHaveBeenLastCalledWith(
			'Could not load the example data: Forbidden',
		)
		expect(dialogs.showSuccess).not.toHaveBeenCalled()
	})

	it('offers no load when the installation ships no example data', async () => {
		api.datasets = [SHIPPED[0]]
		const wrapper = await mountCard()

		expect(wrapper.find('[data-testid="example-data-none"]').text()).toBe(
			'This installation ships no example data.',
		)
		expect(wrapper.find('[data-note="info"]').exists()).toBe(false)
		expect(loadButton(wrapper).attributes('disabled')).toBeDefined()
	})

	it('offers no load, and says so, when the setup status cannot be read', async () => {
		api.fail = new Error('Forbidden')
		const wrapper = await mountCard()

		expect(dialogs.showError).toHaveBeenCalledWith(
			'Could not read the example data: Forbidden',
		)
		expect(loadButton(wrapper).attributes('disabled')).toBeDefined()
	})
})
