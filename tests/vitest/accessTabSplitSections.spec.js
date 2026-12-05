// @vitest-environment jsdom
/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * Board SkAdminAccess draws only 'Rollen en groepen' and 'E-mailsjablonen' on
 * the Access tab (decision 30 Nov 2026 07:41Z, option a). The user groups and
 * mail sections each draw one part: on Access the role table with its May
 * column and the template editor, without sub-tabs; on General the three group
 * lists and the mail transport. part="all" keeps every sub-tab.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */

import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { reactive } from 'vue'

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))
const axios = vi.hoisted(() => ({
	get: vi.fn().mockResolvedValue({ data: {} }),
	post: vi.fn(),
}))
vi.mock('@nextcloud/axios', () => ({ default: axios }))
const holder = vi.hoisted(() => ({ settingsStore: null }))
vi.mock('../../src/store/store.js', () => holder)

const { default: UserGroupsConfiguration } =
	await import('../../src/views/settings/sections/UserGroupsConfiguration.vue')
const { default: EmailConfiguration } =
	await import('../../src/views/settings/sections/EmailConfiguration.vue')

const SECTION = {
	props: ['name', 'description', 'hasInfoContent', 'showSaveButton'],
	template:
		'<section :data-name="name" :data-info="String(hasInfoContent)" :data-save="String(showSaveButton)"><slot /></section>',
}

/**
 * Mount a section over a store with two roles, a group list and a transport.
 *
 * @param {object} component The section.
 * @param {string} part The part to draw.
 * @param {object} extra Store fields to add.
 * @return {Promise<object>} The wrapper.
 */
async function mountPart(component, part, extra = {}) {
	holder.settingsStore = reactive({
		loading: false,
		saveConfiguration: vi.fn().mockResolvedValue(undefined),
		loadUserGroupsOnly: vi.fn().mockResolvedValue(undefined),
		genericUserGroups: ['software-catalog-users'],
		organizationAdminGroups: [],
		superUserGroups: ['admin'],
		allGroups: ['Inkoop'],
		roleMapping: {
			'Gebruik-beheerder': {
				group: 'gebruik-beheerder',
				sourceGroups: ['Inkoop'],
			},
			'VNG-raadpleger': { group: 'vng-raadpleger', sourceGroups: [] },
		},
		organisationTypeRoles: {},
		accessReviewIntervalDays: 365,
		emailSettings: { enabled: true, transportType: 'smtp' },
		...extra,
	})
	axios.get.mockClear()
	const wrapper = mount(component, {
		props: { part },
		global: {
			stubs: {
				AlwaysVisibleSection: SECTION,
				NcSelect: true,
				NcTextField: true,
				NcTextArea: true,
				Save: true,
				Email: true,
			},
		},
	})
	await flushPromises()
	return wrapper
}

describe('the user groups section, split over General and Access', () => {
	it("draws the board's Rollen en groepen on Access: no sub-tabs, a May column, no group lists", async () => {
		const wrapper = await mountPart(UserGroupsConfiguration, 'roles')

		expect(wrapper.find('section').attributes('data-name')).toBe(
			'Roles and groups',
		)
		expect(wrapper.find('.tab-navigation').exists()).toBe(false)
		expect(wrapper.find('[data-testid="role-mapping-table"]').isVisible()).toBe(
			true,
		)
		expect(wrapper.findAll('thead th').map((th) => th.text())).toEqual([
			'Role',
			'May',
			'Groups that grant this role',
		])
		expect(
			wrapper
				.find('[data-testid="role-mapping-may-Gebruik-beheerder"]')
				.text(),
		).toContain('application landscape')
		expect(
			wrapper
				.find('[data-testid="role-mapping-row-Gebruik-beheerder"] th')
				.text(),
		).toContain('gebruik-beheerder')
		expect(wrapper.text()).not.toContain('Generic User Groups')
		expect(wrapper.find('section').attributes('data-info')).toBe('false')
	})

	it('draws the three group lists on General, without the role mapping', async () => {
		const wrapper = await mountPart(UserGroupsConfiguration, 'groups')

		expect(wrapper.find('section').attributes('data-name')).toBe('User groups')
		expect(wrapper.findAll('.tab-button').map((b) => b.text())).toEqual([
			'Generic Groups',
			'Organization Admin Groups',
			'Super User Groups',
		])
		expect(
			wrapper.find('[data-testid="usergroups-role-mapping"]').exists(),
		).toBe(false)
		expect(wrapper.text()).toContain('Generic User Groups')
	})

	it('keeps all four sub-tabs together by default', async () => {
		const wrapper = await mountPart(UserGroupsConfiguration, 'all')

		expect(wrapper.findAll('.tab-button').map((b) => b.text())).toEqual([
			'Generic Groups',
			'Organization Admin Groups',
			'Super User Groups',
			'Role mapping',
		])
		expect(wrapper.find('section').attributes('data-name')).toBe(
			'User Groups Configuration',
		)
	})

	it('says nothing for a role it does not know', async () => {
		const wrapper = await mountPart(UserGroupsConfiguration, 'roles')
		expect(wrapper.vm.roleMay('Unknown')).toBe('')
	})

	it('shows the transport warning with the group lists, not with the role table', async () => {
		const noTransport = { emailSettings: { transportType: '' } }
		expect(
			(await mountPart(UserGroupsConfiguration, 'groups', noTransport))
				.find('[data-testid="usergroups-transport-warning"]')
				.exists(),
		).toBe(true)
		expect(
			(await mountPart(UserGroupsConfiguration, 'roles', noTransport))
				.find('[data-testid="usergroups-transport-warning"]')
				.exists(),
		).toBe(false)
	})
})

describe('the mail section, split over General and Access', () => {
	it("draws the board's E-mailsjablonen on Access: the template editor only, and loads the templates", async () => {
		const wrapper = await mountPart(EmailConfiguration, 'templates')

		expect(wrapper.find('section').attributes('data-name')).toBe(
			'Email templates',
		)
		expect(wrapper.find('section').attributes('data-save')).toBe('false')
		expect(wrapper.find('.tab-navigation').exists()).toBe(false)
		expect(
			wrapper.find('[data-testid="email-templates-panel"]').isVisible(),
		).toBe(true)
		expect(wrapper.text()).not.toContain('SMTP Configuration')
		expect(axios.get).toHaveBeenCalled()
	})

	it('draws sending, types and testing on General, and loads no templates there', async () => {
		const wrapper = await mountPart(EmailConfiguration, 'transport')

		expect(wrapper.find('section').attributes('data-name')).toBe(
			'Email Configuration',
		)
		expect(wrapper.findAll('.tab-button').map((b) => b.text())).toEqual([
			'Settings',
			'Email Types',
			'Testing',
		])
		expect(wrapper.find('[data-testid="email-templates-panel"]').exists()).toBe(
			false,
		)
		expect(axios.get).not.toHaveBeenCalled()
	})

	it('links the transport warning on Access to the General tab', async () => {
		const wrapper = await mountPart(EmailConfiguration, 'templates', {
			emailSettings: { transportType: null },
		})

		expect(
			wrapper.find('[data-testid="email-transport-link"]').attributes('href'),
		).toBe('#general')
	})
})
