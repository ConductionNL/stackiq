// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The admin page is one CnAdminSettingsShell with tabs (fleet rule
 * admin-settings-tabs, ADR-004 Settings): the board look, an underline strip,
 * the open tab in the address fragment and only the open tab mounted. The
 * strip is General, then the three tabs the boards draw (SkSettingsData,
 * SkSettingsExchange, SkAdminAccess), and each tab holds the
 * sections its board draws.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */

import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

const store = vi.hoisted(() => ({}))

vi.mock('@conduction/nextcloud-vue', async () => ({
	CnDialog: (await import('./stubs/nextcloud-vue.js')).CnDialog,
	CnAdminSettingsShell: {},
	CnDataTable: {},
	CnStatusBadge: {},
}))
vi.mock('@nextcloud/dialogs', () => ({
	showError: vi.fn(),
	showSuccess: vi.fn(),
	showWarning: vi.fn(),
	showInfo: vi.fn(),
}))
vi.mock('@nextcloud/initial-state', () => ({
	loadState: (app, key, fallback) => fallback,
}))
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
	translatePlural: (app, singular, plural, count) =>
		count === 1 ? singular : plural,
	getLanguage: () => 'en',
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => '/index.php' + path }))
vi.mock('../../src/store/store.js', () => ({ settingsStore: store }))

const { default: StackiqSettings } =
	await import('../../src/views/settings/StackiqSettings.vue')
const { default: DataTab } =
	await import('../../src/views/settings/tabs/DataTab.vue')
const { default: ExchangeTab } =
	await import('../../src/views/settings/tabs/ExchangeTab.vue')
const { default: AccessTab } =
	await import('../../src/views/settings/tabs/AccessTab.vue')

const SECTIONS = [
	'StatisticsOverview',
	'OpenRegisterIntegration',
	'CronjobConfiguration',
	'UserGroupsConfiguration',
	'OrganizationSynchronization',
	'ArchiMateImportExport',
	'CmdbImport',
	'EmailConfiguration',
	'ModerationQueue',
	'FederationSettings',
	'EolSyncSettings',
	'IntegrationsOverview',
	'ItsmExchange',
	'CatalogueWebhooks',
	'StandardsBulkUpdate',
	'ExampleData',
]

/**
 * Stubs that render every section as a marker carrying its component name.
 *
 * @return {object} The stubs.
 */
function sectionStubs() {
	const stubs = {}
	for (const name of SECTIONS) {
		stubs[name] = {
			props: ['type', 'part'],
			template: `<i data-section="${name}" :data-type="type || part" />`,
		}
	}
	return stubs
}

/**
 * The section markers a wrapper renders, in order.
 *
 * @param {object} wrapper A mounted wrapper.
 * @return {Array<string>} Component names, a parameterised queue as `ModerationQueue:<type>`, a split section as `<name>:<part>`.
 */
function sectionsOf(wrapper) {
	return wrapper.findAll('[data-section]').map((el) => {
		const type = el.attributes('data-type')
		return el.attributes('data-section') + (type ? ':' + type : '')
	})
}

/**
 * Mount the admin root with a shell double that records its props and renders
 * the first tab (default slot) and every `tab-<id>` slot into its own panel.
 *
 * @return {Promise<object>} The wrapper and the shell's recorded props.
 */
async function mountRoot() {
	Object.assign(store, {
		loadingGeneralSettings: false,
		loading: false,
		settings: { catalogLocation: '' },
		versionInfo: {},
		loadSettings: vi.fn(async () => {}),
		loadVersionInfo: vi.fn(async () => {}),
	})
	const seen = {}
	let emitTab = () => {}
	const shell = {
		inheritAttrs: false,
		props: {
			tabs: Array,
			tabsVariant: String,
			tabInFragment: Boolean,
			lazyTabs: Boolean,
			sectionColumns: Number,
			look: String,
			title: String,
			breadcrumbs: Array,
			docUrl: String,
		},
		emits: ['tab-change'],
		setup(props, { attrs, emit }) {
			Object.assign(seen, { props, attrs })
			emitTab = (id) => emit('tab-change', id)
		},
		template:
			'<div><div data-panel="first"><slot /></div><div v-for="tab in tabs" :key="tab.id" :data-panel="tab.id"><slot :name="`tab-${tab.id}`" /></div></div>',
	}
	const wrapper = mount(StackiqSettings, {
		global: {
			stubs: {
				CnAdminSettingsShell: shell,
				AlwaysVisibleSection: { template: '<section><slot /></section>' },
				NcButton: { template: '<button><slot /></button>' },
				NcTextField: { template: '<input>' },
				Web: true,
				DataTab: { template: '<i data-tab="data" />' },
				ExchangeTab: { template: '<i data-tab="exchange" />' },
				AccessTab: { template: '<i data-tab="access" />' },
				...sectionStubs(),
			},
		},
	})
	await flushPromises()
	return { wrapper, seen, emitTab: (id) => emitTab(id) }
}

describe('the admin page is one shell with tabs', () => {
	it('draws General, Data, Exchange and Access, in that order', async () => {
		const { seen } = await mountRoot()
		expect(seen.props.tabs.map(({ id, label }) => ({ id, label }))).toEqual([
			{ id: 'general', label: 'General' },
			{ id: 'data', label: 'Data' },
			{ id: 'exchange', label: 'Exchange' },
			{ id: 'access', label: 'Access' },
		])
	})

	it('shows beside each tab the number of sections it draws, as the boards do', async () => {
		const { wrapper, seen } = await mountRoot()
		const counts = Object.fromEntries(
			seen.props.tabs.map((tab) => [tab.id, tab.count]),
		)
		expect(counts.general).toBe(
			sectionsOf(wrapper.find('[data-panel="first"]')).length,
		)
		const tabs = { data: DataTab, exchange: ExchangeTab, access: AccessTab }
		for (const [id, component] of Object.entries(tabs)) {
			expect(counts[id]).toBe(
				sectionsOf(mount(component, { global: { stubs: sectionStubs() } }))
					.length,
			)
		}
	})

	it('draws the board header: the app as title, the path to the open tab, the documentation link', async () => {
		const { wrapper, seen, emitTab } = await mountRoot()
		expect(seen.props.title).toBe('Stackiq')
		expect(seen.props.docUrl).toMatch(/^https:\/\//)
		expect(seen.props.breadcrumbs).toEqual([
			{ label: 'Administration settings', href: '/index.php/settings/admin' },
			{ label: 'Stackiq' },
			{ label: 'General' },
		])
		emitTab('exchange')
		await wrapper.vm.$nextTick()
		expect(seen.props.breadcrumbs[2]).toEqual({ label: 'Exchange' })
	})

	it('uses the board look, the underline strip, the fragment and lazy tabs', async () => {
		const { seen } = await mountRoot()
		expect(seen.props.look).toBe('board')
		expect(seen.props.tabsVariant).toBe('underline')
		expect(seen.props.tabInFragment).toBe(true)
		expect(seen.props.lazyTabs).toBe(true)
	})

	it('lays the cards on the two-column grid the boards draw', async () => {
		const { seen } = await mountRoot()
		expect(seen.props.sectionColumns).toBe(2)
	})

	it('keeps the sections no board draws on the first tab, and gives each other tab its component', async () => {
		const { wrapper } = await mountRoot()
		expect(sectionsOf(wrapper.find('[data-panel="first"]'))).toEqual([
			'StatisticsOverview',
			'OpenRegisterIntegration',
			'CronjobConfiguration',
			'UserGroupsConfiguration:groups',
			'EmailConfiguration:transport',
		])
		for (const id of ['data', 'exchange', 'access']) {
			expect(
				wrapper.find(`[data-panel="${id}"] [data-tab="${id}"]`).exists(),
			).toBe(true)
		}
		expect(wrapper.find('[data-panel="general"]').text()).toBe('')
	})
})

describe('each tab holds the sections its board draws', () => {
	it('Data (SkSettingsData): ArchiMate, end-of-life feed, organisation sync, standards bulk update, example data, CMDB import', () => {
		const wrapper = mount(DataTab, { global: { stubs: sectionStubs() } })
		expect(sectionsOf(wrapper)).toEqual([
			'ArchiMateImportExport',
			'EolSyncSettings',
			'OrganizationSynchronization',
			'StandardsBulkUpdate',
			'ExampleData',
			'CmdbImport',
		])
	})

	it('Exchange (SkSettingsExchange): federation, integrations, service desk exchange, webhooks', () => {
		const wrapper = mount(ExchangeTab, { global: { stubs: sectionStubs() } })
		expect(sectionsOf(wrapper)).toEqual([
			'FederationSettings',
			'IntegrationsOverview',
			'ItsmExchange',
			'CatalogueWebhooks',
		])
	})

	it('Access (SkAdminAccess): roles and groups, registration and review moderation, mail templates', () => {
		const wrapper = mount(AccessTab, { global: { stubs: sectionStubs() } })
		expect(sectionsOf(wrapper)).toEqual([
			'UserGroupsConfiguration:roles',
			'ModerationQueue',
			'ModerationQueue:software-review',
			'EmailConfiguration:templates',
		])
	})

	it('spans the cards the boards draw full width, and leaves the paired cards half width', () => {
		const wideOf = (tab) =>
			mount(tab, { global: { stubs: sectionStubs() } })
				.findAll('[data-section]')
				.filter((el) => el.classes().includes('cn-settings-section--wide'))
				.map((el) => el.attributes('data-section'))
		expect(wideOf(DataTab)).toEqual(['ArchiMateImportExport', 'CmdbImport'])
		expect(wideOf(ExchangeTab)).toEqual([
			'FederationSettings',
			'CatalogueWebhooks',
		])
		expect(wideOf(AccessTab)).toEqual([
			'UserGroupsConfiguration',
			'EmailConfiguration',
		])
	})

	it('every section of the page sits on exactly one tab', async () => {
		const { wrapper } = await mountRoot()
		const onRoot = sectionsOf(wrapper)
		const onTabs = [DataTab, ExchangeTab, AccessTab].flatMap((tab) =>
			sectionsOf(mount(tab, { global: { stubs: sectionStubs() } })),
		)
		const all = [...onRoot, ...onTabs].map((s) => s.split(':')[0])
		expect(new Set(all)).toEqual(new Set(SECTIONS))
		expect([...onRoot, ...onTabs]).toHaveLength(
			new Set([...onRoot, ...onTabs]).size,
		)
	})
})
