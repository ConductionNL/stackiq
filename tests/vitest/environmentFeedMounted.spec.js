// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * EnvironmentFeed as rendered: the flow-engine-missing banner, the set-up
 * sources, the button's enablement, the request it sends and the refusal
 * note after a failed set-up.
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-001-integriq-feeds-environments-without-stackiq-holding-a-credential
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const api = vi.hoisted(() => ({ config: {}, setup: null, calls: [] }))
const dialogs = vi.hoisted(() => ({ showError: vi.fn(), showSuccess: vi.fn() }))

vi.mock('@nextcloud/dialogs', () => dialogs)
vi.mock('../../src/utils/adminApi.js', () => ({
	apiRequest: async (route, init) => {
		api.calls.push(init === undefined ? [route] : [route, init])
		if (init !== undefined) {
			if (api.setup instanceof Error) throw api.setup
			return api.setup
		}
		return api.config
	},
}))

const { default: EnvironmentFeed } =
	await import('../../src/views/settings/sections/EnvironmentFeed.vue')

const stubs = {
	AlwaysVisibleSection: {
		props: ['name', 'loading', 'loadingText'],
		template:
			'<section :data-name="name" :data-loading="String(loading)"><slot /></section>',
	},
	NcNoteCard: {
		props: ['type'],
		template: '<div :data-note="type"><slot /></div>',
	},
	NcSelect: {
		props: ['modelValue', 'options', 'inputLabel'],
		emits: ['update:modelValue'],
		template:
			'<select :data-label="inputLabel" :data-options="options.length" @change="$emit(\'update:modelValue\', options[Number($event.target.value)])"><option v-for="(o, i) in options" :key="i" :value="i" /></select>',
	},
	NcTextField: {
		props: ['modelValue', 'label'],
		emits: ['update:modelValue'],
		template:
			'<input :data-label="label" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)">',
	},
	NcButton: {
		props: ['disabled'],
		emits: ['click'],
		template:
			'<button data-testid="setup" :disabled="disabled" @click="$emit(\'click\')"><slot name="icon" /><slot /></button>',
	},
	NcLoadingIcon: { template: '<i data-testid="spinner" />' },
	SwapHorizontal: { template: '<i data-testid="swap" />' },
}

async function mountSection() {
	const wrapper = mount(EnvironmentFeed, { global: { stubs } })
	await flushPromises()
	return wrapper
}

describe('EnvironmentFeed', () => {
	beforeEach(() => {
		api.config = {
			available: true,
			enabled: false,
			kinds: ['instance', 'self-hosted'],
			sources: {},
		}
		api.setup = null
		api.calls = []
		dialogs.showSuccess.mockReset()
	})

	it('warns when the flow engine is missing', async () => {
		api.config = { ...api.config, available: false }
		const wrapper = await mountSection()
		expect(wrapper.find('[data-note="warning"]').text()).toContain(
			'flow engine is not available',
		)
	})

	it('lists the set-up sources by host and kind', async () => {
		api.config = {
			...api.config,
			enabled: true,
			sources: {
				'src-zd': {
					host: 'zuiddrecht.conduction.cloud',
					kind: 'instance',
					setUpAt: '2026-12-13T10:00:00+00:00',
				},
			},
		}
		const wrapper = await mountSection()
		const list = wrapper.find('[data-testid="environment-feed-sources"]')
		expect(list.text()).toContain(
			'zuiddrecht.conduction.cloud: Instance we run, set up on',
		)
	})

	it('enables the button only with a source, and sends the kind and the trimmed source', async () => {
		api.setup = {
			created: true,
			host: 'zuiddrecht.conduction.cloud',
			flows: { inventory: 'f1', probe: 'f2' },
		}
		const wrapper = await mountSection()
		const button = wrapper.find('[data-testid="setup"]')
		expect(button.attributes('disabled')).toBeDefined()

		await wrapper.find('input').setValue(' zuiddrecht ')
		expect(button.attributes('disabled')).toBeUndefined()
		await button.trigger('click')
		await flushPromises()

		expect(api.calls).toContainEqual([
			'environments/feed',
			{ method: 'POST', body: { kind: 'instance', source: 'zuiddrecht' } },
		])
		expect(dialogs.showSuccess).toHaveBeenCalledWith(
			'The feed for zuiddrecht.conduction.cloud is set up.',
		)
		expect(wrapper.find('input').element.value).toBe('')
	})

	it('shows the server refusal word for word', async () => {
		api.setup = new Error(
			'Integriq has no source "elsewhere". Add the instance as a source in integriq first.',
		)
		const wrapper = await mountSection()
		await wrapper.find('select').setValue('1')
		await wrapper.find('input').setValue('elsewhere')
		await wrapper.find('[data-testid="setup"]').trigger('click')
		await flushPromises()

		expect(api.calls.at(-1)[1].body.kind).toBe('self-hosted')
		expect(wrapper.find('[data-note="error"]').text()).toBe(
			'Integriq has no source "elsewhere". Add the instance as a source in integriq first.',
		)
	})
})
