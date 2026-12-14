// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Exchange tab's Integrations card (board SkSettingsExchange):
 * stackiq's integriq connection rows in their declared order, each with why
 * and when, a three-tone chip; Add integration opens integriq; without
 * integriq the card says so and its buttons stay off.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'
import {
	APP_CONNECTIONS_PATH,
	CHECK_ALL_PATH,
	connectionLine,
	connectionRows,
	statusTone,
	toneLabel,
} from '../../src/utils/integrationsOverview.js'

vi.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: vi.fn(), post: vi.fn() },
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => '/index.php' + url }))
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (match, key) =>
			key in vars ? vars[key] : match,
		),
	translatePlural: (app, one, many, count, vars = {}) =>
		(count === 1 ? one : many).replace(/\{(\w+)\}/g, (match, key) =>
			key in vars ? vars[key] : match,
		),
}))
vi.mock('@nextcloud/vue', () => ({
	NcButton: {
		inheritAttrs: false,
		props: ['disabled', 'href'],
		emits: ['click'],
		render() {
			return h(
				'button',
				{
					...this.$attrs,
					'data-href': this.href,
					disabled: this.disabled,
					onClick: () => this.$emit('click'),
				},
				this.$slots.default?.(),
			)
		},
	},
	NcNoteCard: {
		props: ['type'],
		render() {
			return h(
				'p',
				{ ...this.$attrs, 'data-note': this.type },
				this.$slots.default?.(),
			)
		},
	},
	NcLoadingIcon: {
		render() {
			return h('i')
		},
	},
}))

vi.mock('../../src/components/AlwaysVisibleSection.vue', () => ({
	default: {
		name: 'AlwaysVisibleSection',
		template: '<section><slot /></section>',
	},
}))

const { default: IntegrationsOverview } =
	await import('../../src/views/settings/sections/IntegrationsOverview.vue')

const stubs = {
	AlwaysVisibleSection: {
		template:
			'<section><slot /><div v-if="$slots.bodyActions" data-testid="body-actions"><slot name="bodyActions" /></div></section>',
	},
	Plus: true,
	PowerPlugOutline: true,
	Refresh: true,
}

const EMAIL = {
	id: 'a',
	app: 'stackiq',
	key: 'email',
	title: 'Email',
	description: 'Sends account mail',
	status: 'configured',
	checkedAt: '2026-11-30T08:12:00Z',
	order: 1,
}
const FEDERATION = {
	id: 'b',
	app: 'stackiq',
	key: 'federation',
	title: 'Catalogue federation',
	status: 'limited',
	statusMessage: 'apps.wshd.nl did not answer',
	checkedAt: '2026-11-30T06:00:00Z',
	order: 0,
}
const EOL = {
	id: 'c',
	app: 'stackiq',
	key: 'eol-feed',
	title: 'End-of-life feed',
	description: 'endoflife.date',
	status: 'disabled',
	order: 2,
}
const OTHER = {
	id: 'd',
	app: 'dossiq',
	key: 'email',
	title: 'Dossiq email',
	status: 'error',
	order: 0,
}

function tr(text, vars = {}) {
	return text.replace(/\{(\w+)\}/g, (match, key) =>
		key in vars ? vars[key] : match,
	)
}

/**
 * @return {Promise<object>} The mounted card after its load.
 */
async function mountCard() {
	const wrapper = mount(IntegrationsOverview, { global: { stubs } })
	await flushPromises()
	return wrapper
}

beforeEach(() => vi.clearAllMocks())
afterEach(() => vi.unstubAllGlobals())

describe('the integrations card helpers', () => {
	it("folds the seven statuses into the board's tones, unknown as needing attention", () => {
		expect(
			[
				'configured',
				'simulated',
				'limited',
				'unconfigured',
				'error',
				'unavailable',
				'disabled',
				'new',
				undefined,
			].map(statusTone),
		).toEqual([
			'ok',
			'ok',
			'warning',
			'warning',
			'error',
			'error',
			'off',
			'warning',
			'warning',
		])
		expect(
			['ok', 'warning', 'error', 'off', 'odd'].map((tone) =>
				toneLabel(tone, tr),
			),
		).toEqual([
			'Works',
			'Needs attention',
			'Does not work',
			'Off',
			'Needs attention',
		])
	})

	it("keeps only stackiq's rows, in their declared order", () => {
		expect(
			connectionRows({ results: [EMAIL, OTHER, EOL, FEDERATION] }).map(
				(row) => row.key,
			),
		).toEqual(['federation', 'email', 'eol-feed'])
		expect(connectionRows([EMAIL]).map((row) => row.key)).toEqual(['email'])
		expect(connectionRows(null)).toEqual([])
	})

	it('says why and when: the status message first, else what the connection is for', () => {
		const date = (iso) => iso.slice(11, 16)
		expect(connectionLine(FEDERATION, tr, date)).toBe(
			'apps.wshd.nl did not answer · last checked 06:00',
		)
		expect(connectionLine(EMAIL, tr, date)).toBe(
			'Sends account mail · last checked 08:12',
		)
		expect(connectionLine({ title: 'x' }, tr, date)).toBe('not checked yet')
	})
})

describe('the integrations card', () => {
	it("lists stackiq's connections from integriq with a chip each", async () => {
		axios.get.mockResolvedValue({
			data: { results: [EMAIL, FEDERATION, EOL, OTHER] },
		})
		const wrapper = await mountCard()

		expect(axios.get).toHaveBeenCalledWith('/index.php' + APP_CONNECTIONS_PATH, {
			params: { app: 'stackiq', _limit: 50 },
		})
		const items = wrapper.findAll('li.integrations-item')
		expect(items.map((li) => li.find('.integrations-name').text())).toEqual([
			'Catalogue federation',
			'Email',
			'End-of-life feed',
		])
		expect(items.map((li) => li.find('.integrations-chip').text())).toEqual([
			'Needs attention',
			'Works',
			'Off',
		])
		expect(items[0].find('.integrations-chip').classes()).toContain(
			'integrations-chip--warning',
		)
	})

	it("opens integriq's Connections overview from Add integration and links the Integrations page", async () => {
		axios.get.mockResolvedValue({ data: { results: [EMAIL] } })
		const assign = vi.fn()
		vi.stubGlobal('location', { ...window.location, assign })
		const wrapper = await mountCard()

		const all = wrapper.find('[data-testid="integrations-all"]')
		expect(all.attributes('data-href')).toBe(
			'/index.php/apps/stackiq/settings/integrations?app=stackiq',
		)
		await wrapper.find('[data-testid="integrations-add"]').trigger('click')
		expect(assign).toHaveBeenCalledWith(
			'/index.php/apps/integriq/connections?app=stackiq&link=1',
		)
	})

	it('says integriq is missing and keeps the buttons off when the objects API answers 404', async () => {
		axios.get.mockRejectedValue(
			Object.assign(new Error('Not Found'), { response: { status: 404 } }),
		)
		const wrapper = await mountCard()

		expect(wrapper.find('[data-note="warning"]').text()).toContain(
			'Integriq is not installed',
		)
		expect(
			wrapper.find('[data-testid="integrations-add"]').attributes('disabled'),
		).toBeDefined()
		expect(
			wrapper.find('[data-testid="integrations-all"]').attributes('disabled'),
		).toBeDefined()
	})

	it('shows the error of any other failure and an empty line when integriq has no rows yet', async () => {
		axios.get.mockRejectedValueOnce(new Error('boom'))
		let wrapper = await mountCard()
		expect(wrapper.find('[data-note="warning"]').text()).toBe(
			'Could not load the integrations: boom',
		)
		expect(
			wrapper.find('[data-testid="integrations-add"]').attributes('disabled'),
		).toBeUndefined()

		axios.get.mockResolvedValueOnce({ data: { results: [OTHER] } })
		wrapper = await mountCard()
		expect(wrapper.find('[data-testid="integrations-empty"]').exists()).toBe(
			true,
		)
	})

	// @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-check-all-probes-stackiqs-connections-now-req-fe-313
	it('checks all through integriq, says how many and reads the rows again', async () => {
		axios.get.mockResolvedValueOnce({ data: { results: [EMAIL, FEDERATION] } })
		const wrapper = await mountCard()
		axios.post.mockResolvedValueOnce({ data: { app: 'stackiq', probed: 2 } })
		axios.get.mockResolvedValueOnce({
			data: { results: [{ ...FEDERATION, status: 'configured' }, EMAIL] },
		})

		await wrapper.get('[data-testid="integrations-check-all"]').trigger('click')
		await flushPromises()

		expect(axios.post).toHaveBeenCalledWith('/index.php' + CHECK_ALL_PATH, {
			app: 'stackiq',
		})
		expect(axios.get).toHaveBeenCalledTimes(2)
		expect(wrapper.get('[data-testid="integrations-check-result"]').text()).toBe(
			'Checked 2 integrations.',
		)
		expect(
			wrapper
				.get('[data-testid="integrations-check-result"]')
				.attributes('data-note'),
		).toBe('success')
	})

	// @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-check-all-probes-stackiqs-connections-now-req-fe-313
	it('says when nothing had a source, and names an integriq without the route', async () => {
		axios.get.mockResolvedValue({ data: { results: [EMAIL] } })
		const wrapper = await mountCard()

		axios.post.mockResolvedValueOnce({ data: { app: 'stackiq', probed: 0 } })
		await wrapper.get('[data-testid="integrations-check-all"]').trigger('click')
		await flushPromises()
		expect(wrapper.get('[data-testid="integrations-check-result"]').text()).toBe(
			'No integration has a linked source to check.',
		)

		axios.post.mockRejectedValueOnce(
			Object.assign(new Error('Not Found'), { response: { status: 404 } }),
		)
		await wrapper.get('[data-testid="integrations-check-all"]').trigger('click')
		await flushPromises()
		expect(wrapper.get('[data-testid="integrations-check-result"]').text()).toBe(
			'This version of integriq cannot check the integrations yet.',
		)
		expect(
			wrapper
				.get('[data-testid="integrations-check-result"]')
				.attributes('data-note'),
		).toBe('error')

		axios.post.mockRejectedValueOnce(
			Object.assign(new Error('Request failed'), {
				response: { status: 500, data: { error: 'store down' } },
			}),
		)
		await wrapper.get('[data-testid="integrations-check-all"]').trigger('click')
		await flushPromises()
		expect(wrapper.get('[data-testid="integrations-check-result"]').text()).toBe(
			'Could not check the integrations: store down',
		)
	})

	// @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-check-all-probes-stackiqs-connections-now-req-fe-313
	it('keeps Check all off without integriq or without rows', async () => {
		axios.get.mockRejectedValueOnce(
			Object.assign(new Error('Not Found'), { response: { status: 404 } }),
		)
		let wrapper = await mountCard()
		expect(
			wrapper
				.get('[data-testid="integrations-check-all"]')
				.attributes('disabled'),
		).toBeDefined()

		axios.get.mockResolvedValueOnce({ data: { results: [OTHER] } })
		wrapper = await mountCard()
		expect(
			wrapper
				.get('[data-testid="integrations-check-all"]')
				.attributes('disabled'),
		).toBeDefined()
	})
})
