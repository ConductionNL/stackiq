<!--
  - SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<!--
 - @copyright Copyright (c) 2023 Ruben Linde <info@conduction.nl>
 - @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 -
 - Licensed under the EUPL, Version 1.2 or – as soon they will be approved by
 - the European Commission – subsequent versions of the EUPL (the "Licence");
 - You may not use this work except in compliance with the Licence.
 - You may obtain a copy of the Licence at:
 -
 - https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 -
 - Unless required by applicable law or agreed to in writing, software
 - distributed under the Licence is distributed on an "AS IS" basis,
 - WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 - See the Licence for the specific language governing permissions and
 - limitations under the Licence.
 -->

<template>
	<AlwaysVisibleSection
		:name="sectionName"
		:description="sectionDescription"
		:loading="loading"
		:loadingText="t('stackiq', 'Loading user groups…')"
		:showSaveButton="true"
		:showRefreshButton="true"
		:canSave="hasChanges"
		:saving="savingGroups"
		:hasInfoContent="showsGroups"
		:data-testid="'usergroups-part-' + part"
		@save="saveAllGroups"
		@refresh="loadAllGroups({ announce: true })">
		<NcNoteCard
			v-if="transportUnset && showsGroups"
			type="warning"
			data-testid="usergroups-transport-warning">
			<p>
				{{
					t(
						'stackiq',
						'No mail transport is set, so registration, activation and account mails are not sent.',
					)
				}}
				<a href="#section-email">{{
					t('stackiq', 'Set up the mail transport')
				}}</a>
			</p>
		</NcNoteCard>
		<!-- Board SkAdminAccess: the Access tab draws only 'Rollen en groepen'
		     (part="roles", no sub-tabs); the three group lists sit on the General
		     tab (part="groups"). part="all" keeps the four sub-tabs together. -->
		<component
			:is="tabbed ? 'StandardTabs' : 'div'"
			v-bind="tabbed ? { tabs: subTabs, activeTab } : {}"
			@update:activeTab="activeTab = $event">
			<!-- Generic Groups Tab -->
			<div
				v-if="showsGroups"
				v-show="activeTab === 'generic-groups'"
				class="tab-panel">
				<h3>Generic User Groups</h3>
				<p>
					Define the list of generic user groups that can be assigned to
					users based on their roles
				</p>

				<div class="groups-configuration">
					<h4>Current Generic User Groups</h4>
					<div class="group-list">
						<div
							v-for="(group, index) in genericUserGroups"
							:key="index"
							class="group-item">
							<NcTextField
								:modelValue="(group || '').toString()"
								placeholder="Group name"
								label="Group Name"
								@update:modelValue="
									updateGroupName(index, $event)
								" />
							<NcButton
								variant="tertiary-no-background"
								aria-label="Remove group"
								@click="removeGroup(index)">
								<template #icon>
									<Close :size="16" />
								</template>
							</NcButton>
						</div>
					</div>

					<div class="group-actions">
						<NcButton variant="secondary" @click="addGroup">
							<template #icon>
								<Plus :size="20" />
							</template>
							Add Group
						</NcButton>
					</div>

					<div
						v-if="groupValidation && groupValidation.errors.length > 0"
						class="validation-errors">
						<NcNoteCard type="error">
							<template #icon>
								<Alert :size="20" />
							</template>
							<strong>Validation Errors:</strong>
							<ul>
								<li
									v-for="error in groupValidation.errors"
									:key="error">
									{{ error }}
								</li>
							</ul>
						</NcNoteCard>
					</div>

					<div v-if="groupsSaveResult" class="save-results">
						<NcNoteCard v-if="groupsSaveResult.success" type="success">
							Groups saved successfully!
						</NcNoteCard>
						<NcNoteCard v-else type="error">
							{{ groupsSaveResult.error || 'Failed to save groups' }}
						</NcNoteCard>
					</div>

					<div class="groups-info">
						<h4>Group Information</h4>
						<p>These groups will be used for:</p>
						<ul>
							<li>
								<strong>Role-based assignment:</strong> Users will be
								automatically assigned to groups based on their roles
							</li>
							<li>
								<strong>Permission management:</strong> Groups can be
								used to control access to different parts of the
								system
							</li>
							<li>
								<strong>Organization structure:</strong> Special
								groups like 'ambtenaar' are available for manual
								assignment (no automatic assignment based on
								organization type)
							</li>
						</ul>

						<div class="default-groups-info">
							<h5>Recommended Groups:</h5>
							<ul>
								<li v-for="group in genericUserGroups" :key="group">
									<code>{{ group }}</code> -
									{{ getGroupDescription(group) }}
								</li>
							</ul>
						</div>
					</div>
				</div>
			</div>

			<!-- Organization Admin Groups Tab -->
			<div
				v-if="showsGroups"
				v-show="activeTab === 'organization-admin-groups'"
				class="tab-panel">
				<h3>Organization Admin Groups</h3>
				<p>
					Define groups that organization administrators (first contacts)
					are automatically assigned to
				</p>

				<div class="groups-configuration">
					<h4>Current Organization Admin Groups</h4>
					<div class="group-list">
						<div
							v-for="(group, index) in organizationAdminGroups"
							:key="index"
							class="group-item">
							<NcTextField
								:modelValue="group || ''"
								placeholder="Group name"
								label="Group Name"
								@update:modelValue="
									updateOrganizationAdminGroupName(index, $event)
								" />
							<NcButton
								variant="tertiary-no-background"
								aria-label="Remove group"
								@click="removeOrganizationAdminGroup(index)">
								<template #icon>
									<Close :size="16" />
								</template>
							</NcButton>
						</div>
					</div>

					<div class="group-actions">
						<NcButton
							variant="secondary"
							@click="addOrganizationAdminGroup">
							<template #icon>
								<Plus :size="20" />
							</template>
							Add Organization Admin Group
						</NcButton>
					</div>

					<div
						v-if="organizationAdminGroupsSaveResult"
						class="save-results">
						<NcNoteCard
							:type="
								organizationAdminGroupsSaveResult.success
									? 'success'
									: 'error'
							">
							{{
								organizationAdminGroupsSaveResult.success
									? 'Organization admin groups saved successfully!'
									: organizationAdminGroupsSaveResult.error
							}}
						</NcNoteCard>
					</div>

					<div class="groups-info">
						<h4>Organization Admin Group Information</h4>
						<p>These groups will be assigned to:</p>
						<ul>
							<li>
								<strong>First contacts:</strong> The first contact
								person created for an organization
							</li>
							<li>
								<strong>Organization administrators:</strong> Users
								designated as organization administrators
							</li>
							<li>
								<strong>Management permissions:</strong> Users who
								need to manage their organization's data
							</li>
						</ul>
					</div>
				</div>
			</div>

			<!-- Super User Groups Tab -->
			<div
				v-if="showsGroups"
				v-show="activeTab === 'super-user-groups'"
				class="tab-panel">
				<h3>Super User Groups</h3>
				<p>
					Define groups that super users (system administrators) are
					automatically assigned to
				</p>

				<div class="groups-configuration">
					<h4>Current Super User Groups</h4>
					<div class="group-list">
						<div
							v-for="(group, index) in superUserGroups"
							:key="index"
							class="group-item">
							<NcTextField
								:modelValue="group || ''"
								placeholder="Group name"
								label="Group Name"
								@update:modelValue="
									updateSuperUserGroupName(index, $event)
								" />
							<NcButton
								variant="tertiary-no-background"
								aria-label="Remove group"
								@click="removeSuperUserGroup(index)">
								<template #icon>
									<Close :size="16" />
								</template>
							</NcButton>
						</div>
					</div>

					<div class="group-actions">
						<NcButton variant="secondary" @click="addSuperUserGroup">
							<template #icon>
								<Plus :size="20" />
							</template>
							Add Super User Group
						</NcButton>
					</div>

					<div v-if="superUserGroupsSaveResult" class="save-results">
						<NcNoteCard
							:type="
								superUserGroupsSaveResult.success
									? 'success'
									: 'error'
							">
							{{
								superUserGroupsSaveResult.success
									? 'Super user groups saved successfully!'
									: superUserGroupsSaveResult.error
							}}
						</NcNoteCard>
					</div>

					<div class="groups-info">
						<h4>Super User Group Information</h4>
						<p>These groups will be assigned to:</p>
						<ul>
							<li>
								<strong>System administrators:</strong> Users with
								full system access
							</li>
							<li>
								<strong>Platform managers:</strong> Users who manage
								the entire platform
							</li>
							<li>
								<strong>Advanced permissions:</strong> Users who need
								access to all system features
							</li>
						</ul>
					</div>
				</div>
			</div>

			<!-- Role Mapping Tab (organisations-role-mapping-and-access-review) -->
			<div
				v-if="showsRoles"
				v-show="!tabbed || activeTab === 'role-mapping'"
				class="tab-panel"
				data-testid="usergroups-role-mapping">
				<h3 v-if="tabbed">
					{{ t('stackiq', 'Role mapping') }}
				</h3>
				<p>
					{{
						t(
							'stackiq',
							'Choose, per catalogue role, which of your own groups grant it. Members of those groups are kept in the role group the access rules use.',
						)
					}}
				</p>

				<NcNoteCard v-if="roleNames.length === 0" type="info">
					{{ t('stackiq', 'The role mapping is not loaded yet.') }}
				</NcNoteCard>

				<table
					v-else
					class="role-mapping-table"
					data-testid="role-mapping-table">
					<thead>
						<tr>
							<th scope="col">
								{{ t('stackiq', 'Role') }}
							</th>
							<th scope="col">
								{{ t('stackiq', 'May') }}
							</th>
							<th scope="col">
								{{ t('stackiq', 'Groups that grant this role') }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="role in roleNames"
							:key="role"
							:data-testid="'role-mapping-row-' + role">
							<th scope="row">
								{{ role }}
								<code class="role-mapping-table__group">{{
									store.roleMapping[role].group
								}}</code>
							</th>
							<td :data-testid="'role-mapping-may-' + role">
								{{ roleMay(role) }}
							</td>
							<td>
								<NcSelect
									:modelValue="
										store.roleMapping[role].sourceGroups
									"
									:options="groupOptions"
									:multiple="true"
									:taggable="true"
									:inputLabel="
										t('stackiq', 'Groups that grant {role}', {
											role,
										})
									"
									:placeholder="t('stackiq', 'No group')"
									@update:modelValue="
										setSourceGroups(role, $event)
									" />
							</td>
						</tr>
					</tbody>
				</table>

				<h4>{{ t('stackiq', 'Default role per organisation type') }}</h4>
				<p>
					{{
						t(
							'stackiq',
							'A contact person of an organisation of this type holds this role.',
						)
					}}
				</p>
				<div class="organisation-type-roles">
					<NcSelect
						v-for="type in organisationTypes"
						:key="type"
						:modelValue="store.organisationTypeRoles[type] || null"
						:options="roleNames"
						:inputLabel="organisationTypeLabel(type)"
						:placeholder="t('stackiq', 'No role')"
						:data-testid="'organisation-type-role-' + type"
						@update:modelValue="setOrganisationTypeRole(type, $event)" />
				</div>

				<h4>{{ t('stackiq', 'Access review') }}</h4>
				<NcTextField
					:modelValue="String(store.accessReviewIntervalDays ?? '')"
					type="number"
					min="1"
					max="3650"
					:label="t('stackiq', 'Review interval in days')"
					:helperText="
						t(
							'stackiq',
							'A person is due for review when their access was not reviewed within this many days.',
						)
					"
					data-testid="access-review-interval"
					@update:modelValue="setReviewInterval($event)" />
			</div>
		</component>

		<!-- Info Content Slot -->
		<template #info-content>
			<div class="user-groups-info">
				<h3>About User Groups</h3>
				<p>
					User groups in Stackiq are used to organize users and control
					access to different parts of the system. There are three types of
					user groups:
				</p>

				<h4>Generic User Groups</h4>
				<p>
					These are general-purpose groups that can be assigned to any user
					based on their role or function. Common examples include:
				</p>
				<ul>
					<li>
						<strong>ambtenaar</strong> - For government employees (manual
						assignment only)
					</li>
					<li><strong>leverancier</strong> - For suppliers and vendors</li>
					<li><strong>consultant</strong> - For external consultants</li>
					<li><strong>beheerder</strong> - For system administrators</li>
				</ul>

				<h4>Organization Admin Groups</h4>
				<p>
					These groups are automatically assigned to users who are
					designated as organization administrators or first contacts. They
					typically have elevated permissions within their organization
					scope.
				</p>

				<h4>Super User Groups</h4>
				<p>
					These groups are reserved for system administrators and platform
					managers who need access to all system features and data across
					all organizations.
				</p>

				<h4>Group Assignment</h4>
				<p>Users are assigned to groups based on:</p>
				<ul>
					<li>Their role in the organization (automatic assignment)</li>
					<li>
						Whether they are the first contact for an organization
						(automatic assignment)
					</li>
					<li>Their system-level permissions (automatic assignment)</li>
					<li>
						Manual assignment by administrators for special groups (e.g.
						'ambtenaar')
					</li>
				</ul>

				<h4>Best Practices</h4>
				<ul>
					<li>Keep group names descriptive and consistent</li>
					<li>
						Avoid creating too many groups - this can complicate
						management
					</li>
					<li>
						Use generic groups for most users, admin groups sparingly
					</li>
					<li>Test group assignments after making changes</li>
				</ul>
			</div>
		</template>
	</AlwaysVisibleSection>
</template>

<script>
/**
 * User Groups Configuration Component
 *
 * This component handles the configuration of user groups for different
 * user types in the Stackiq application.
 *
 * @author Ruben Linde <info@conduction.nl>
 * @copyright 2023 Conduction B.V.
 * @license EUPL-1.2
 * @version 1.0.0
 */

import { showError, showSuccess } from '@nextcloud/dialogs'
// Nextcloud Vue components
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcNoteCard, NcSelect, NcTextField } from '@nextcloud/vue'
import Alert from 'vue-material-design-icons/Alert.vue'
import Close from 'vue-material-design-icons/Close.vue'
// Icons
import Plus from 'vue-material-design-icons/Plus.vue'
// Components
import AlwaysVisibleSection from '../../../components/AlwaysVisibleSection.vue'
import StandardTabs from '../../../components/StandardTabs.vue'
import { settingsStore } from '../../../store/store.js'
import { isTransportUnset } from '../../../utils/emailTemplates.js'

// Nextcloud Vue components

export default {
	name: 'UserGroupsConfiguration',

	components: {
		AlwaysVisibleSection,
		StandardTabs,
		NcButton,
		NcTextField,
		NcNoteCard,
		NcSelect,
		Plus,
		Close,
		Alert,
	},

	props: {
		/**
		 * Which part of the section to draw: `roles` (the Access tab's Rollen en
		 * groepen table, board SkAdminAccess), `groups` (the three group lists,
		 * General tab) or `all` (both, as sub-tabs).
		 */
		part: {
			type: String,
			default: 'all',
			validator: (value) => ['all', 'roles', 'groups'].includes(value),
		},
	},

	/**
	 * Component setup function for Composition API
	 * Provides access to the settings store
	 *
	 * @return {object} Setup object with store reference
	 * @spec openspec/specs/fe-settings-ui/spec.md
	 */
	setup() {
		return {
			store: settingsStore,
		}
	},

	/**
	 * Component data
	 *
	 * @return {object} Component data
	 */
	data() {
		return {
			savingGroups: false,
			savingOrganizationAdminGroups: false,
			savingSuperUserGroups: false,
			groupValidation: null,
			groupsSaveResult: null,
			organizationAdminGroupsSaveResult: null,
			superUserGroupsSaveResult: null,
			activeTab: this.part === 'roles' ? 'role-mapping' : 'generic-groups', // Default active tab
		}
	},

	computed: {
		/**
		 * @return {boolean} Whether this part draws the three group lists.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		showsGroups() {
			return this.part !== 'roles'
		},

		/**
		 * @return {boolean} Whether this part draws the role mapping.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		showsRoles() {
			return this.part !== 'groups'
		},

		/**
		 * @return {boolean} Whether this part needs sub-tabs (more than one panel).
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		tabbed() {
			return this.part !== 'roles'
		},

		/**
		 * @return {Array<{key: string, title: string}>} The sub-tabs of this part.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		subTabs() {
			const tabs = [
				{ key: 'generic-groups', title: 'Generic Groups' },
				{
					key: 'organization-admin-groups',
					title: 'Organization Admin Groups',
				},
				{ key: 'super-user-groups', title: 'Super User Groups' },
			]
			return this.showsRoles
				? [
						...tabs,
						{ key: 'role-mapping', title: t('stackiq', 'Role mapping') },
					]
				: tabs
		},

		/**
		 * @return {string} The card title: the board's Rollen en groepen on Access.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		sectionName() {
			const names = {
				roles: t('stackiq', 'Roles and groups'),
				groups: t('stackiq', 'User groups'),
			}
			return names[this.part] || 'User Groups Configuration'
		},

		/**
		 * @return {string} The card subtitle.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		sectionDescription() {
			const descriptions = {
				roles: t(
					'stackiq',
					'Which of your groups grant each catalogue role, and what the role may do.',
				),

				groups: t(
					'stackiq',
					'The groups new users, organisation administrators and super users are put in.',
				),
			}
			return (
				descriptions[this.part]
				|| 'Configure user groups for different access levels and permissions'
			)
		},

		/**
		 * @return {boolean} Whether no mail transport is set, so no mail goes out.
		 * @spec openspec/changes/mail-template-editor-saves/specs/email-delivery/spec.md#requirement-the-settings-say-when-mail-is-not-being-sent-req-011
		 */
		transportUnset() {
			return isTransportUnset(this.store.emailSettings)
		},

		// Store-connected computed properties
		/**
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		loading() {
			return this.store.loading
		},

		genericUserGroups: {
			/**
			 * @spec openspec/specs/fe-settings-ui/spec.md
			 */
			get() {
				return this.store.genericUserGroups || []
			},

			/**
			 * @param value
			 * @spec openspec/specs/fe-settings-ui/spec.md
			 */
			set(value) {
				this.store.genericUserGroups = value
			},
		},

		organizationAdminGroups: {
			/**
			 * @spec openspec/specs/fe-settings-ui/spec.md
			 */
			get() {
				return this.store.organizationAdminGroups || []
			},

			/**
			 * @param value
			 * @spec openspec/specs/fe-settings-ui/spec.md
			 */
			set(value) {
				this.store.organizationAdminGroups = value
			},
		},

		superUserGroups: {
			/**
			 * @spec openspec/specs/fe-settings-ui/spec.md
			 */
			get() {
				return this.store.superUserGroups || []
			},

			/**
			 * @param value
			 * @spec openspec/specs/fe-settings-ui/spec.md
			 */
			set(value) {
				this.store.superUserGroups = value
			},
		},

		/**
		 * Check if there are any unsaved changes
		 *
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		hasChanges() {
			// This would ideally check if the current values differ from the saved values
			// For now, we'll just check if there are any groups defined
			return (
				this.genericUserGroups.length > 0
				|| this.organizationAdminGroups.length > 0
				|| this.superUserGroups.length > 0
				|| this.roleNames.length > 0
			)
		},

		/**
		 * The catalogue roles, in the order the server lists them.
		 *
		 * @return {string[]} The roles.
		 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-001-a-nextcloud-admin-shall-map-each-catalogue-role-onto-groups-of-their-choice
		 */
		roleNames() {
			return Object.keys(this.store.roleMapping || {})
		},

		/**
		 * The organisation types that have a default role setting.
		 *
		 * @return {string[]} The stored organisation type values.
		 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-001-a-nextcloud-admin-shall-map-each-catalogue-role-onto-groups-of-their-choice
		 */
		organisationTypes() {
			return Object.keys(this.store.organisationTypeRoles || {})
		},

		/**
		 * The Nextcloud groups to choose from, without the role groups themselves.
		 *
		 * @return {string[]} The group ids.
		 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-001-a-nextcloud-admin-shall-map-each-catalogue-role-onto-groups-of-their-choice
		 */
		groupOptions() {
			const roleGroups = Object.values(this.store.roleMapping || {}).map(
				(entry) => entry.group,
			)
			return (this.store.allGroups || [])
				.map((group) => (typeof group === 'string' ? group : group.id))
				.filter((id) => id && !roleGroups.includes(id))
		},
	},

	/**
	 * @spec openspec/specs/fe-settings-ui/spec.md
	 */
	mounted() {
		// ensure we fetch latest user groups when opening the section
		this.loadAllGroups().catch(() => {})
	},

	methods: {
		t,
		/**
		 * What a catalogue role may do, for the table's May column.
		 *
		 * @param {string} role The catalogue role.
		 * @return {string} The sentence, or '' for a role this page does not know.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		roleMay(role) {
			const may = {
				'Aanbod-beheerder': t(
					'stackiq',
					'Maintain the applications and services the organisation offers.',
				),

				'Gebruik-beheerder': t(
					'stackiq',
					"Maintain the organisation's application landscape: what it uses, its connections and contracts.",
				),

				'Gebruik-raadpleger': t(
					'stackiq',
					"Read the organisation's application landscape.",
				),

				'Functioneel-beheerder': t(
					'stackiq',
					"Review the organisation's access and follow its synchronisations.",
				),

				'Organisatie-beheerder': t(
					'stackiq',
					'Maintain the organisation and review who has access.',
				),

				'VNG-raadpleger': t('stackiq', 'Read the catalogue for VNG.'),
			}
			return may[role] || ''
		},

		/**
		 * Set the groups that grant a role.
		 *
		 * @param {string} role The catalogue role.
		 * @param {Array<string|object>} groups The chosen groups.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-001-a-nextcloud-admin-shall-map-each-catalogue-role-onto-groups-of-their-choice
		 */
		setSourceGroups(role, groups) {
			const ids = (groups || [])
				.map((group) =>
					typeof group === 'string'
						? group
						: group?.id || group?.label || '',
				)
				.map((id) => id.trim())
				.filter((id, index, all) => id !== '' && all.indexOf(id) === index)
			this.store.roleMapping[role] = {
				...this.store.roleMapping[role],
				sourceGroups: ids,
			}
		},

		/**
		 * Set the default role of an organisation type; empty means none.
		 *
		 * @param {string} type The stored organisation type.
		 * @param {string|null} role The role, or null for none.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-001-a-nextcloud-admin-shall-map-each-catalogue-role-onto-groups-of-their-choice
		 */
		setOrganisationTypeRole(type, role) {
			this.store.organisationTypeRoles = {
				...this.store.organisationTypeRoles,
				[type]: role || null,
			}
		},

		/**
		 * Set the review interval from the field's text.
		 *
		 * @param {string} value The days, as typed.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-003-a-functional-administrator-shall-review-the-access-of-their-organisations-people
		 */
		setReviewInterval(value) {
			const days = parseInt(value, 10)
			this.store.accessReviewIntervalDays = Number.isNaN(days) ? null : days
		},

		/**
		 * The label of an organisation type's default role field.
		 *
		 * @param {string} type The stored organisation type.
		 * @return {string} The label.
		 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-001-a-nextcloud-admin-shall-map-each-catalogue-role-onto-groups-of-their-choice
		 */
		organisationTypeLabel(type) {
			const labels = {
				Municipality: t('stackiq', 'Municipality'),
				Supplier: t('stackiq', 'Supplier'),
				Collaboration: t('stackiq', 'Collaboration'),
				Community: t('stackiq', 'Community'),
			}
			return labels[type] || type
		},

		/**
		 * Get description for a group
		 *
		 * @param {string} group Group name
		 * @return {string} Group description
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		getGroupDescription(group) {
			const descriptions = {
				ambtenaar: 'Government employee role (manual assignment only)',
				maintainer: 'Administrator role',
				gebruiker: 'Standard user role',
				organisatiebeheerder: 'Organization administrator role',
				superuser: 'System administrator role',
			}
			return descriptions[group] || 'Custom user group'
		},

		// Generic User Groups methods
		/**
		 * Add a new generic user group
		 *
		 * @return {void}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		addGroup() {
			this.genericUserGroups.push('')
		},

		/**
		 * Remove a generic user group
		 *
		 * @param {number} index Index of the group to remove
		 * @return {void}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		removeGroup(index) {
			this.genericUserGroups.splice(index, 1)
		},

		/**
		 * Update generic user group name
		 *
		 * @param {number} index Index of the group to update
		 * @param {string} value New group name
		 * @return {void}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		updateGroupName(index, value) {
			this.genericUserGroups[index] = value
		},

		// Organization Admin Groups methods
		/**
		 * Add a new organization admin group
		 *
		 * @return {void}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		addOrganizationAdminGroup() {
			this.organizationAdminGroups.push('')
		},

		/**
		 * Remove an organization admin group
		 *
		 * @param {number} index Index of the group to remove
		 * @return {void}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		removeOrganizationAdminGroup(index) {
			this.organizationAdminGroups.splice(index, 1)
		},

		/**
		 * Update organization admin group name
		 *
		 * @param {number} index Index of the group to update
		 * @param {string} value New group name
		 * @return {void}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		updateOrganizationAdminGroupName(index, value) {
			this.organizationAdminGroups[index] = value
		},

		// Super User Groups methods
		/**
		 * Add a new super user group
		 *
		 * @return {void}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		addSuperUserGroup() {
			this.superUserGroups.push('')
		},

		/**
		 * Remove a super user group
		 *
		 * @param {number} index Index of the group to remove
		 * @return {void}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		removeSuperUserGroup(index) {
			this.superUserGroups.splice(index, 1)
		},

		/**
		 * Update super user group name
		 *
		 * @param {number} index Index of the group to update
		 * @param {string} value New group name
		 * @return {void}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		updateSuperUserGroupName(index, value) {
			this.superUserGroups[index] = value
		},

		/**
		 * Save all groups using the centralized settings store
		 *
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		async saveAllGroups() {
			try {
				// Use the settings store's centralized save method
				await this.store.saveConfiguration()
				showSuccess(t('stackiq', 'All user groups saved successfully'))
			} catch (error) {
				console.error('Failed to save all groups:', error)
				showError(
					t('stackiq', 'Failed to save user groups: {error}', {
						error: error.message,
					}),
				)
			}
		},

		/**
		 * Load all groups from the store
		 *
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		async loadAllGroups({ announce = false } = {}) {
			try {
				await this.store.loadUserGroupsOnly()
				// Only the Refresh button says so; the load on opening the page stays quiet.
				if (announce) {
					showSuccess(t('stackiq', 'User groups reloaded successfully'))
				}
			} catch (error) {
				console.error('Failed to reload groups:', error)
				showError(
					t('stackiq', 'Failed to reload user groups: {error}', {
						error: error.message,
					}),
				)
			}
		},
	},
}
</script>

<style scoped>
.role-mapping-table {
	width: 100%;
	border-collapse: collapse;
	margin: 16px 0 24px;
}

.role-mapping-table th,
.role-mapping-table td {
	padding: 8px;
	/* The settings page sets nowrap; the May text has to wrap to keep the
	   group select inside the card (board SkAdminAccess). */
	white-space: normal;
	text-align: start;
	vertical-align: middle;
	border-bottom: 1px solid var(--color-border);
}

.role-mapping-table__group {
	display: block;
	font-weight: normal;
	color: var(--color-text-maxcontrast);
}

.role-mapping-table td:last-child {
	min-width: 260px;
}

.organisation-type-roles {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
	gap: 12px;
	margin-bottom: 24px;
}

.generic-groups-section,
.organization-admin-groups-section,
.super-user-groups-section {
	margin-bottom: 40px;
	padding-bottom: 32px;
	border-bottom: 1px solid var(--color-border);
}

.super-user-groups-section {
	border-bottom: none;
	margin-bottom: 0;
	padding-bottom: 0;
}

.groups-configuration {
	margin-top: 20px;
}

.groups-configuration h4 {
	margin: 0 0 16px 0;
	font-weight: 600;
	color: var(--color-main-text);
}

.group-list {
	display: grid;
	gap: 12px;
	margin-bottom: 20px;
}

.group-item {
	display: flex;
	align-items: center;
	gap: 12px;
	padding: 12px 16px;
	background-color: var(--color-background-hover);
	border-radius: var(--border-radius);
	border: 1px solid var(--color-border);
}

.group-item .nc-text-field {
	flex: 1;
}

.group-actions {
	display: flex;
	gap: 12px;
	margin-bottom: 20px;
}

.validation-errors,
.save-results {
	margin-bottom: 20px;
}

.groups-info {
	padding: 16px;
	background-color: var(--color-background-hover);
	border-radius: var(--border-radius);
	border: 1px solid var(--color-border);
}

.groups-info h4,
.groups-info h5 {
	margin: 0 0 12px 0;
	font-weight: 600;
	color: var(--color-main-text);
}

.groups-info p {
	margin: 0 0 12px 0;
	color: var(--color-text-maxcontrast);
}

.groups-info ul {
	margin: 0 0 16px 0;
	padding-left: 20px;
}

.groups-info li {
	margin-bottom: 8px;
	color: var(--color-main-text);
}

.default-groups-info {
	margin-top: 16px;
	padding-top: 16px;
	border-top: 1px solid var(--color-border);
}

.default-groups-info code {
	background-color: var(--color-background-dark);
	padding: 2px 6px;
	border-radius: 4px;
	font-family: var(--font-face-monospace);
	font-size: 0.9em;
}

.loading-icon {
	display: flex;
	justify-content: center;
	margin: 40px 0;
}

/* New styles for tab implementation */
.user-groups-tabs {
	margin-bottom: 20px;
}

.tab-navigation {
	display: flex;
	gap: 10px;
	margin-bottom: 10px;
	border-bottom: 1px solid var(--color-border);
}

.tab-button {
	padding: 10px 15px;
	border: none;
	border-bottom: 2px solid transparent;
	background-color: var(--color-background-hover);
	color: var(--color-main-text);
	font-weight: 600;
	cursor: pointer;
	transition: border-bottom-color 0.3s ease;
}

.tab-button:hover {
	color: var(--color-main-text);
}

.tab-button.active {
	border-bottom-color: var(--color-primary);
	color: var(--color-primary);
}

.tab-content {
	padding: 20px;
	background-color: var(--color-background-hover);
	border-radius: var(--border-radius);
	border: 1px solid var(--color-border);
}

/* Panels are shown and hidden by v-show on the active tab. A display: none
   here outranked v-show (which only clears its inline style) and hid every
   panel, so the section rendered no settings at all. */

/* WCAG 2.3.3 — the tab underline transition is decorative; the active
   underline still moves, it just moves instantly. */
@media (prefers-reduced-motion: reduce) {
	.tab-button {
		transition: none;
	}
}
</style>
