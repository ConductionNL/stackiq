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
		:id="part === 'templates' ? 'section-email-templates' : 'section-email'"
		:name="sectionName"
		:description="sectionDescription"
		:loading="loading"
		:showSaveButton="part !== 'templates'"
		:canSave="canSave"
		:saving="saving"
		saveButtonText="Save Email Settings"
		:hasInfoContent="true"
		@save="saveEmailSettings">
		<NcNoteCard
			v-if="transportUnset"
			type="warning"
			data-testid="email-transport-warning">
			<p>
				{{
					t(
						'stackiq',
						'No mail transport is set, so registration, activation and account mails are not sent.',
					)
				}}
			</p>
			<!-- On the Access tab (templates only) the transport lives on the General tab. -->
			<a
				v-if="part === 'templates'"
				href="#general"
				data-testid="email-transport-link">
				{{ t('stackiq', 'Set up the mail transport') }}
			</a>
			<NcButton v-else variant="tertiary" @click="activeTab = 'settings'">
				{{ t('stackiq', 'Set up the mail transport') }}
			</NcButton>
		</NcNoteCard>
		<!-- Board SkAdminAccess: the Access tab draws only 'E-mailsjablonen'
		     (part="templates", no sub-tabs); sending, types and testing sit on
		     the General tab (part="transport"). part="all" keeps all four. -->
		<component
			:is="part === 'templates' ? 'div' : 'StandardTabs'"
			v-bind="part === 'templates' ? {} : { tabs: subTabs, activeTab }"
			@update:activeTab="activeTab = $event">
			<div
				v-if="showsTransport"
				v-show="activeTab === 'settings'"
				class="tab-panel">
				<div class="email-settings-section">
					<h3>Email Settings</h3>
					<p>
						Configure email notifications for organization and user
						events
					</p>

					<!-- Enable Email Notifications -->
					<div class="setting-group">
						<NcCheckboxRadioSwitch
							v-model="emailSettings.enabled"
							type="switch">
							Enable Email Notifications
						</NcCheckboxRadioSwitch>
						<p class="setting-description">
							Enable or disable all email notifications from the system
						</p>
					</div>

					<!-- Sender Information -->
					<div class="setting-group">
						<h4>Sender Information</h4>
						<NcTextField
							label="Sender Email"
							placeholder="noreply@example.com"
							:disabled="!emailSettings.enabled"
							:modelValue="
								(emailSettings.senderEmail || '').toString()
							"
							@update:modelValue="
								emailSettings.senderEmail = $event
							" />
						<NcTextField
							label="Sender Name"
							placeholder="Stackiq"
							:disabled="!emailSettings.enabled"
							:modelValue="(emailSettings.senderName || '').toString()"
							@update:modelValue="emailSettings.senderName = $event" />
					</div>

					<!-- Test Receiver Override -->
					<div class="setting-group">
						<h4>Test Configuration</h4>
						<NcTextField
							label="Test Receiver Override"
							placeholder="test@example.com"
							:disabled="!emailSettings.enabled"
							:modelValue="
								(emailSettings.testReceiverOverride || '').toString()
							"
							@update:modelValue="
								emailSettings.testReceiverOverride = $event
							" />
						<p class="setting-description">
							If set, all emails will be sent to this address instead
							of the intended recipients (useful for testing)
						</p>
					</div>

					<!-- Portal sign-in -->
					<div class="setting-group">
						<h4>Portal sign-in</h4>
						<NcTextField
							label="Sign-in portal"
							placeholder="portal slug"
							:modelValue="
								(emailSettings.portalSignInPortal || '').toString()
							"
							@update:modelValue="
								emailSettings.portalSignInPortal = $event
							" />
						<p class="setting-description">
							The Portaliq portal new contacts sign in to. The account
							mails link to it and new contacts get an account there.
							Leave empty to link to the Nextcloud login page.
						</p>
					</div>

					<!-- Transport Configuration -->
					<div class="setting-group">
						<h4>Email Transport</h4>
						<!-- `:reduce` keeps the STRING in the model. The options are
						     {label,value} objects, so without it v-model would store the
						     whole object and `transportType === 'smtp'` below (and the
						     saved payload) would silently break. Under Vue 2 this binding
						     was `:value.sync`, which NcSelect never emitted — it never
						     round-tripped at all, so the mismatch was latent until the
						     binding became live. -->
						<NcSelect
							v-model="emailSettings.transportType"
							:reduce="(option) => option.value"
							:options="[
								{ label: 'SMTP', value: 'smtp' },
								{ label: 'Mailjet', value: 'mailjet' },
								{ label: 'SendGrid', value: 'sendgrid' },
								{ label: 'Local Mail', value: 'mail' },
							]"
							inputLabel="Transport Type"
							:disabled="!emailSettings.enabled" />
					</div>

					<!-- SMTP Configuration -->
					<div
						v-if="emailSettings.transportType === 'smtp'"
						class="setting-group smtp-config">
						<h4>SMTP Configuration</h4>
						<div class="smtp-fields">
							<NcTextField
								label="SMTP Host"
								placeholder="smtp.gmail.com"
								:disabled="!emailSettings.enabled"
								:modelValue="
									(emailSettings.smtpHost || '').toString()
								"
								@update:modelValue="
									emailSettings.smtpHost = $event
								" />
							<NcTextField
								label="SMTP Port"
								placeholder="587"
								type="text"
								:disabled="!emailSettings.enabled"
								:modelValue="
									emailSettings.smtpPort == null
										? ''
										: String(emailSettings.smtpPort)
								"
								@update:modelValue="
									emailSettings.smtpPort = $event
								" />
							<!-- See the transport select above: `:reduce` keeps the stored
							     value a plain string rather than the {label,value} option. -->
							<NcSelect
								v-model="emailSettings.smtpEncryption"
								:reduce="(option) => option.value"
								:options="[
									{ label: 'None', value: 'none' },
									{ label: 'TLS', value: 'tls' },
									{ label: 'SSL', value: 'ssl' },
								]"
								inputLabel="Encryption"
								:disabled="!emailSettings.enabled" />
							<NcTextField
								label="SMTP Username"
								placeholder="your-email@gmail.com"
								:disabled="!emailSettings.enabled"
								:modelValue="
									(emailSettings.smtpUsername || '').toString()
								"
								@update:modelValue="
									emailSettings.smtpUsername = $event
								" />
							<NcPasswordField
								label="SMTP Password"
								placeholder="Your app password"
								:disabled="!emailSettings.enabled"
								:modelValue="
									(emailSettings.smtpPassword || '').toString()
								"
								@update:modelValue="
									emailSettings.smtpPassword = $event
								" />
						</div>
					</div>

					<!-- Mailjet Configuration -->
					<div
						v-else-if="emailSettings.transportType === 'mailjet'"
						class="setting-group">
						<h4>Mailjet Configuration</h4>
						<NcTextField
							label="Mailjet API Key"
							:disabled="!emailSettings.enabled"
							:modelValue="
								(emailSettings.mailjetApiKey || '').toString()
							"
							@update:modelValue="
								emailSettings.mailjetApiKey = $event
							" />
						<NcPasswordField
							label="Mailjet API Secret"
							:disabled="!emailSettings.enabled"
							:modelValue="
								(emailSettings.mailjetApiSecret || '').toString()
							"
							@update:modelValue="
								emailSettings.mailjetApiSecret = $event
							" />
					</div>
				</div>
			</div>

			<div
				v-if="showsTransport"
				v-show="activeTab === 'email-types'"
				class="tab-panel">
				<div class="email-types-section">
					<h3>Email Types</h3>
					<p>Configure which types of emails are automatically sent</p>

					<div class="email-type-group">
						<NcCheckboxRadioSwitch
							v-model="emailSettings.organizationRegistrationEnabled"
							type="switch"
							:disabled="!emailSettings.enabled">
							Organization Registration
						</NcCheckboxRadioSwitch>
						<p class="setting-description">
							Send emails when new organizations are registered
						</p>
					</div>

					<div class="email-type-group">
						<NcCheckboxRadioSwitch
							v-model="emailSettings.organizationActivationEnabled"
							type="switch"
							:disabled="!emailSettings.enabled">
							Organization Activation
						</NcCheckboxRadioSwitch>
						<p class="setting-description">
							Send emails when organizations are activated
						</p>
					</div>

					<div class="email-type-group">
						<NcCheckboxRadioSwitch
							v-model="emailSettings.userCreationEnabled"
							type="switch"
							:disabled="!emailSettings.enabled">
							User Creation
						</NcCheckboxRadioSwitch>
						<p class="setting-description">
							Send emails when new user accounts are created
						</p>
					</div>

					<div class="email-type-group">
						<NcCheckboxRadioSwitch
							v-model="emailSettings.userPasswordEnabled"
							type="switch"
							:disabled="!emailSettings.enabled">
							Password Reset
						</NcCheckboxRadioSwitch>
						<p class="setting-description">
							Send emails for password reset requests
						</p>
					</div>
				</div>
			</div>

			<div
				v-if="showsTransport"
				v-show="activeTab === 'testing'"
				class="tab-panel">
				<div class="email-testing-section">
					<h3>Email Testing</h3>
					<p>
						Test your email configuration to ensure emails are delivered
						correctly
					</p>

					<!-- Connection Test -->
					<div class="test-group">
						<h4>Connection Test</h4>
						<p>Test the connection to your email provider</p>
						<NcButton
							variant="secondary"
							:disabled="!emailSettings.enabled || testingConnection"
							@click="testEmailConnection">
							<template #icon>
								<NcLoadingIcon v-if="testingConnection" :size="20" />
								<Email v-else :size="20" />
							</template>
							{{
								testingConnection ? 'Testing...' : 'Test Connection'
							}}
						</NcButton>

						<div v-if="connectionTestResult" class="test-result">
							<NcNoteCard
								:type="
									connectionTestResult.success
										? 'success'
										: 'error'
								">
								{{ connectionTestResult.message }}
							</NcNoteCard>
						</div>
					</div>

					<!-- Send Test Email -->
					<div class="test-group">
						<h4>Send Test Email</h4>
						<p>Send a test email to verify delivery</p>
						<NcTextField
							v-model="testEmailAddress"
							label="Test Email Address"
							placeholder="test@example.com" />
						<NcButton
							variant="primary"
							:disabled="
								!emailSettings.enabled
								|| testingEmail
								|| !testEmailAddress
							"
							@click="sendTestEmail">
							<template #icon>
								<NcLoadingIcon v-if="testingEmail" :size="20" />
								<Email v-else :size="20" />
							</template>
							{{ testingEmail ? 'Sending...' : 'Send Test Email' }}
						</NcButton>

						<div v-if="testEmailResult" class="test-result">
							<NcNoteCard
								:type="
									testEmailResult.success ? 'success' : 'error'
								">
								{{ testEmailResult.message }}
							</NcNoteCard>
						</div>
					</div>
				</div>
			</div>

			<div
				v-if="showsTemplates"
				v-show="part === 'templates' || activeTab === 'templates'"
				class="tab-panel"
				data-testid="email-templates-panel">
				<div class="email-templates-section">
					<h3 v-if="part !== 'templates'">
						{{ t('stackiq', 'Email templates') }}
					</h3>
					<p>
						{{
							t(
								'stackiq',
								'The mails for registration, activation, new accounts and password reset.',
							)
						}}
					</p>

					<div class="template-tabs">
						<div class="tab-buttons">
							<NcButton
								v-for="template in availableTemplates"
								:key="template.key"
								:variant="
									activeTemplate === template.key
										? 'primary'
										: 'secondary'
								"
								@click="activeTemplate = template.key">
								{{ template.name }}
							</NcButton>
						</div>

						<div v-if="activeTemplate" class="template-editor">
							<div class="template-info">
								<h4>{{ getActiveTemplateName() }}</h4>
								<p>{{ getActiveTemplateDescription() }}</p>
								<div class="available-variables">
									<h5>
										{{ t('stackiq', 'Available variables') }}
									</h5>
									<div class="variables-list">
										<!-- A real button rather than a clickable span: this inserts a
										     template variable into the editor, so it is a control, and
										     a keyboard or screen-reader user could not reach it at all
										     while it was a span (WCAG 2.1.1). type="button" keeps it
										     from submitting the settings form. -->
										<button
											v-for="(
												description, variable
											) in getActiveTemplateVariables()"
											:key="variable"
											type="button"
											class="variable-tag"
											:title="description"
											@click="insertVariable(variable)">
											{{ formatTemplateVariable(variable) }}
										</button>
									</div>
								</div>
							</div>

							<NcTextArea
								:modelValue="getActiveTemplateContent()"
								:placeholder="
									t('stackiq', 'Enter the template text here…')
								"
								:label="t('stackiq', 'Template text')"
								rows="15"
								@update:modelValue="updateTemplateContent($event)" />

							<div class="template-actions">
								<NcButton variant="secondary" @click="resetTemplate">
									{{ t('stackiq', 'Reset to default') }}
								</NcButton>
								<NcButton
									variant="primary"
									:disabled="loading || savingTemplate"
									@click="saveTemplate">
									<template #icon>
										<NcLoadingIcon
											v-if="savingTemplate"
											:size="20" />
										<Save v-else :size="20" />
									</template>
									{{ t('stackiq', 'Save template') }}
								</NcButton>
							</div>

							<div v-if="templateSaveResult" class="save-results">
								<NcNoteCard
									:type="
										templateSaveResult.success
											? 'success'
											: 'error'
									">
									{{
										templateSaveResult.message
										|| 'Template saved successfully!'
									}}
								</NcNoteCard>
							</div>
						</div>
					</div>
				</div>
			</div>
		</component>

		<!-- Info Content Slot -->
		<template #info-content>
			<div class="email-config-info">
				<h3>About Email Configuration</h3>
				<p>
					Configure email notifications and templates for various system
					events including user registration, organization activation, and
					password resets.
				</p>

				<h4>Email Settings</h4>
				<p>Configure the basic email transport and sender information:</p>
				<ul>
					<li>
						<strong>Transport Type</strong> - Choose between SMTP,
						Mailjet, or other email services
					</li>
					<li>
						<strong>Sender Information</strong> - Set the 'From' name and
						email address
					</li>
					<li>
						<strong>SMTP Configuration</strong> - Host, port, encryption,
						and authentication details
					</li>
					<li>
						<strong>Test Override</strong> - Redirect all emails to a
						test address during development
					</li>
				</ul>

				<h4>Email Types</h4>
				<p>Control which types of emails are sent automatically:</p>
				<ul>
					<li>
						<strong>Organization Registration</strong> - Sent when a new
						organization is registered
					</li>
					<li>
						<strong>Organization Activation</strong> - Sent when an
						organization is activated
					</li>
					<li>
						<strong>User Creation</strong> - Sent when a new user account
						is created
					</li>
					<li>
						<strong>Password Reset</strong> - Sent when users request
						password resets
					</li>
				</ul>

				<h4>Email Templates</h4>
				<p>Customize the content and appearance of system emails:</p>
				<ul>
					<!-- v-pre: the braces below are LITERAL documentation of the email
					     template placeholders, not Vue interpolation. Without it Vue
					     compiles them to `organization.name` / `user.email` lookups on
					     this component, neither of which exists, and rendering the panel
					     throws "Cannot read properties of undefined (reading 'name')". -->
					<li v-pre>
						<strong>Template Variables</strong> - Use placeholders like
						{{ organization.name }} and {{ user.email }}
					</li>
					<li>
						<strong>HTML Support</strong> - Include formatting, links,
						and basic styling
					</li>
					<li>
						<strong>Personalization</strong> - Templates are
						automatically populated with relevant data
					</li>
					<li>
						<strong>Multi-language</strong> - Support for different
						languages and locales
					</li>
				</ul>

				<h4>Testing</h4>
				<p>Validate your email configuration:</p>
				<ul>
					<li>
						<strong>Connection Test</strong> - Verify SMTP settings and
						connectivity
					</li>
					<li>
						<strong>Template Preview</strong> - See how emails will look
						with sample data
					</li>
					<li>
						<strong>Test Emails</strong> - Send actual test emails to
						verify delivery
					</li>
					<li>
						<strong>Override Testing</strong> - Use test receiver
						override during development
					</li>
				</ul>

				<h4>Gmail Configuration</h4>
				<p>For Gmail/Google Workspace accounts:</p>
				<ul>
					<li>Use smtp.gmail.com as the host</li>
					<li>Set port to 587 with TLS encryption</li>
					<li>Enable 2-factor authentication on your Google account</li>
					<li>Generate an App Password for the SMTP username/password</li>
					<li>Never use your regular Google password for SMTP</li>
				</ul>
			</div>
		</template>
	</AlwaysVisibleSection>
</template>

<script>
/**
 * Email Configuration Component
 *
 * This component handles email settings configuration including
 * transport settings, email types, testing, and template management.
 *
 * @author Ruben Linde <info@conduction.nl>
 * @copyright 2023 Conduction B.V.
 * @license EUPL-1.2
 * @version 1.0.0
 */

import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
// Nextcloud Vue components
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcLoadingIcon,
	NcNoteCard,
	NcPasswordField,
	NcSelect,
	NcTextArea,
	NcTextField,
} from '@nextcloud/vue'
// Icons
import Save from 'vue-material-design-icons/ContentSave.vue'
import Email from 'vue-material-design-icons/Email.vue'
// Components
import AlwaysVisibleSection from '../../../components/AlwaysVisibleSection.vue'
// Bootstrap Vue components for tabs
import StandardTabs from '../../../components/StandardTabs.vue'
import { settingsStore } from '../../../store/store.js'
import {
	isTransportUnset,
	messageOf,
	templateUrl,
} from '../../../utils/emailTemplates.js'

/**
 * The section's initial flags, fields and results.
 */
const INITIAL_STATE = {
	activeTab: 'settings', // Default active tab
	saving: false,
	testingConnection: false,
	testingEmail: false,
	savingTemplate: false,
	testEmailAddress: '',
	connectionTestResult: null,
	testEmailResult: null,
	templateSaveResult: null,
	activeTemplate: 'organization_registration',
}

/**
 * The email templates an administrator can edit, with the variables each
 * one offers; the labels in the reader's language.
 *
 * @return {Array<{key: string, name: string, description: string, variables: object}>}
 */
function availableTemplateDefinitions() {
	return [
		{
			key: 'organization_registration',
			name: t('stackiq', 'Registration'),
			description: t(
				'stackiq',
				'Email sent when a new organisation is registered',
			),
			variables: {
				'organization.name': t('stackiq', 'Name of the organisation'),
				'organization.email': t(
					'stackiq',
					'Contact email of the organisation',
				),
				'organization.website': t('stackiq', 'Website of the organisation'),
				'user.name': t('stackiq', 'Name of the registering user'),
				'user.email': t('stackiq', 'Email of the registering user'),
				activation_url: t('stackiq', 'Address to activate the organisation'),
			},
		},
		{
			key: 'organization_activation',
			name: t('stackiq', 'Activation'),
			description: t(
				'stackiq',
				'Email sent when an organisation is activated',
			),
			variables: {
				'organization.name': t('stackiq', 'Name of the organisation'),
				'organization.email': t(
					'stackiq',
					'Contact email of the organisation',
				),
				'user.name': t('stackiq', 'Name of the contact person'),
				'user.email': t('stackiq', 'Email of the contact person'),
				login_url: t('stackiq', 'Address to log in'),
			},
		},
		{
			key: 'user_creation',
			name: t('stackiq', 'New account'),
			description: t(
				'stackiq',
				'Email sent when a new user account is created',
			),
			variables: {
				'user.name': t('stackiq', 'Name of the new user'),
				'user.email': t('stackiq', 'Email of the new user'),
				'user.username': t('stackiq', 'Username of the new account'),
				'organization.name': t('stackiq', "Name of the user's organisation"),
				login_url: t('stackiq', 'Address to log in'),
				password_reset_url: t(
					'stackiq',
					'Address to set the first password',
				),
			},
		},
		{
			key: 'password_reset',
			name: t('stackiq', 'Forgotten password'),
			description: t(
				'stackiq',
				'Email sent when someone asks to reset their password',
			),
			variables: {
				'user.name': t('stackiq', 'Name of the user'),
				'user.email': t('stackiq', 'Email of the user'),
				reset_url: t('stackiq', 'Address to reset the password'),
				expiry_time: t('stackiq', 'When the reset link expires'),
			},
		},
	]
}

export default {
	name: 'EmailConfiguration',

	components: {
		AlwaysVisibleSection,
		NcButton,
		NcTextField,
		NcPasswordField,
		NcSelect,
		NcCheckboxRadioSwitch,
		NcTextArea,
		NcNoteCard,
		NcLoadingIcon,
		Save,
		Email,
		StandardTabs,
	},

	props: {
		/**
		 * Which part of the section to draw: `templates` (the Access tab's
		 * E-mailsjablonen, board SkAdminAccess), `transport` (sending, types
		 * and testing, General tab) or `all` (the four sub-tabs).
		 */
		part: {
			type: String,
			default: 'all',
			validator: (value) => ['all', 'transport', 'templates'].includes(value),
		},
	},

	/**
	 * @spec openspec/specs/fe-settings-ui/spec.md
	 */
	setup() {
		return {
			store: settingsStore,
		}
	},

	data() {
		return {
			...INITIAL_STATE,
			activeTab:
				this.part === 'templates' ? 'templates' : INITIAL_STATE.activeTab,

			availableTemplates: availableTemplateDefinitions(),

			templates: {},
		}
	},

	computed: {
		/**
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		loading() {
			return this.store.loading
		},

		emailSettings: {
			/**
			 * @spec openspec/specs/fe-settings-ui/spec.md
			 */
			get() {
				return this.store.emailSettings
			},

			/**
			 * @param value
			 * @spec openspec/specs/fe-settings-ui/spec.md
			 */
			set(value) {
				this.store.emailSettings = value
			},
		},

		/**
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		canSave() {
			// Always allow saving for email settings
			return true
		},

		/**
		 * @return {boolean} Whether this part draws sending, types and testing.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		showsTransport() {
			return this.part !== 'templates'
		},

		/**
		 * @return {boolean} Whether this part draws the template editor.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		showsTemplates() {
			return this.part !== 'transport'
		},

		/**
		 * @return {Array<{key: string, title: string}>} The sub-tabs of this part.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		subTabs() {
			const tabs = [
				{ key: 'settings', title: 'Settings' },
				{ key: 'email-types', title: 'Email Types' },
				{ key: 'testing', title: 'Testing' },
			]
			return this.showsTemplates
				? [...tabs, { key: 'templates', title: 'Templates' }]
				: tabs
		},

		/**
		 * @return {string} The card title: the board's E-mailsjablonen on Access.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		sectionName() {
			return this.part === 'templates'
				? t('stackiq', 'Email templates')
				: 'Email Configuration'
		},

		/**
		 * @return {string} The card subtitle.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		sectionDescription() {
			return this.part === 'templates'
				? t(
						'stackiq',
						'The mails for registration, activation, new accounts and password reset.',
					)
				: 'Configure email settings for notifications and user management'
		},

		/**
		 * @return {boolean} Whether no transport is set, so no mail goes out.
		 * @spec openspec/changes/mail-template-editor-saves/specs/email-delivery/spec.md#requirement-the-settings-say-when-mail-is-not-being-sent-req-011
		 */
		transportUnset() {
			return isTransportUnset(this.emailSettings)
		},
	},

	/**
	 * Load the templates, only where the template editor is drawn.
	 *
	 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
	 */
	async created() {
		if (this.showsTemplates) {
			await this.loadTemplates()
		}
	},

	methods: {
		t,

		/**
		 * Save email settings using the settings store
		 *
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		async saveEmailSettings() {
			this.saving = true
			try {
				await this.store.saveEmailSettings()
			} catch (error) {
				console.error('Failed to save email settings:', error)
			} finally {
				this.saving = false
			}
		},

		/**
		 * Test email connection using the settings store
		 *
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		async testEmailConnection() {
			this.testingConnection = true
			this.connectionTestResult = null

			try {
				const result = await this.store.testEmailConnection()
				this.connectionTestResult = result
			} catch (error) {
				console.error('Connection test failed:', error)
				this.connectionTestResult = {
					success: false,
					message: 'Connection test failed: ' + error.message,
				}
			} finally {
				this.testingConnection = false
			}
		},

		/**
		 * Send test email using the settings store
		 *
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		async sendTestEmail() {
			this.testingEmail = true
			this.testEmailResult = null

			try {
				const result = await this.store.sendTestEmail(this.testEmailAddress)
				this.testEmailResult = result
			} catch (error) {
				console.error('Test email failed:', error)
				this.testEmailResult = {
					success: false,
					message: 'Test email failed: ' + error.message,
				}
			} finally {
				this.testingEmail = false
			}
		},

		/**
		 * Load email templates from settings store
		 * Templates are loaded as part of the consolidated configuration
		 *
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		async loadTemplates() {
			const templates = {}
			await Promise.all(
				this.availableTemplates.map(async ({ key }) => {
					try {
						const { data } = await axios.get(templateUrl(key))
						templates[key] = data?.template || ''
					} catch {
						templates[key] = ''
					}
				}),
			)
			this.templates = templates
		},

		/**
		 * Get active template name
		 *
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		getActiveTemplateName() {
			const template = this.availableTemplates.find(
				(t) => t.key === this.activeTemplate,
			)
			return template ? template.name : ''
		},

		/**
		 * Get active template description
		 *
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		getActiveTemplateDescription() {
			const template = this.availableTemplates.find(
				(t) => t.key === this.activeTemplate,
			)
			return template ? template.description : ''
		},

		/**
		 * Get active template variables
		 *
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		getActiveTemplateVariables() {
			const template = this.availableTemplates.find(
				(t) => t.key === this.activeTemplate,
			)
			return template ? template.variables : {}
		},

		/**
		 * Get active template content
		 */
		getActiveTemplateContent() {
			return this.templates[this.activeTemplate] || ''
		},

		/**
		 * Update template content
		 *
		 * @param {string} content Description: New template content to save for the currently active template
		 * @return {void}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		updateTemplateContent(content) {
			this.templates = { ...this.templates, [this.activeTemplate]: content }
		},

		/**
		 * Format template variable for display
		 *
		 * @param {string} variable Description: Variable key (e.g., 'user.email') to format as a template placeholder
		 * @return {string}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		formatTemplateVariable(variable) {
			return `{{ ${variable} }}`
		},

		/**
		 * Insert variable into the active template at the end of the content
		 *
		 * @param {string} variable Description: Variable key to insert (e.g., 'organization.name')
		 * @return {void}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		insertVariable(variable) {
			const formattedVariable = this.formatTemplateVariable(variable)
			const currentContent = this.getActiveTemplateContent()
			this.updateTemplateContent(currentContent + formattedVariable)
		},

		/**
		 * Load the active template's default into the editor. It is stored
		 * when the administrator saves, like any other edit.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/mail-template-editor-saves/specs/email-delivery/spec.md#requirement-an-administrator-edits-and-saves-a-mail-template-req-010
		 */
		async resetTemplate() {
			this.templateSaveResult = null
			try {
				const { data } = await axios.get(
					templateUrl(this.activeTemplate) + '/default',
				)
				this.updateTemplateContent(data?.template || '')
			} catch (error) {
				showError(
					messageOf(error, 'The default template could not be loaded.'),
				)
			}
		},

		/**
		 * Store the active template through the backend. Success shows only
		 * when the backend confirms it; otherwise its message shows.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/mail-template-editor-saves/specs/email-delivery/spec.md#requirement-an-administrator-edits-and-saves-a-mail-template-req-010
		 */
		async saveTemplate() {
			this.savingTemplate = true
			this.templateSaveResult = null

			try {
				const { data } = await axios.post(templateUrl(this.activeTemplate), {
					template: this.getActiveTemplateContent(),
				})
				if (data?.success !== true) {
					throw new Error(
						data?.message || 'The template could not be saved.',
					)
				}

				this.templateSaveResult = {
					success: true,
					message: data.message || 'Template saved.',
				}
				showSuccess(this.templateSaveResult.message)
			} catch (error) {
				const message = messageOf(error, 'The template could not be saved.')
				this.templateSaveResult = { success: false, message }
				showError(message)
			} finally {
				this.savingTemplate = false
			}
		},
	},
}
</script>

<style scoped>
.email-settings-section,
.email-types-section,
.email-testing-section,
.email-templates-section {
	padding: 1rem 0;
}

.setting-group,
.email-type-group,
.test-group {
	margin-bottom: 2rem;
	padding-bottom: 1rem;
	border-bottom: 1px solid var(--color-border);
}

.setting-group:last-child,
.email-type-group:last-child,
.test-group:last-child {
	border-bottom: none;
}

.setting-group h4,
.test-group h4 {
	margin: 0 0 1rem 0;
	font-size: 1rem;
	font-weight: 600;
	color: var(--color-main-text);
}

.setting-description {
	margin: 0.5rem 0 0 0;
	font-size: 0.875rem;
	color: var(--color-text-maxcontrast);
}

.smtp-config .smtp-fields {
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 1rem;
}

.smtp-config .smtp-fields > :nth-child(3) {
	grid-column: 1 / -1;
}

.smtp-config .smtp-fields > :nth-child(4),
.smtp-config .smtp-fields > :nth-child(5) {
	grid-column: 1 / -1;
}

.test-result {
	margin-top: 1rem;
}

.template-tabs {
	margin-top: 1rem;
}

.tab-buttons {
	display: flex;
	gap: 0.5rem;
	margin-bottom: 1rem;
	flex-wrap: wrap;
}

.template-editor {
	margin-top: 1rem;
}

.template-info {
	margin-bottom: 1rem;
	padding: 1rem;
	background: var(--color-background-dark);
	border-radius: var(--border-radius);
	border: 1px solid var(--color-border);
}

.template-info h4 {
	margin: 0 0 0.5rem 0;
	font-size: 1rem;
	font-weight: 600;
}

.template-info p {
	margin: 0 0 1rem 0;
	color: var(--color-text-maxcontrast);
}

.available-variables h5 {
	margin: 0 0 0.5rem 0;
	font-size: 0.875rem;
	font-weight: 600;
}

.variables-list {
	display: flex;
	flex-wrap: wrap;
	gap: 0.5rem;
}

.variable-tag {
	display: inline-block;
	/* The element is now a <button>; reset the UA chrome so the visual
	   result is byte-for-byte what the <span> rendered. */
	border: none;
	appearance: none;
	padding: 0.25rem 0.5rem;
	background: var(--color-primary-light);
	color: var(--color-primary-text);
	border-radius: var(--border-radius);
	font-size: 0.75rem;
	font-family: monospace;
	cursor: pointer;
	transition: background-color 0.2s;
}

.variable-tag:hover {
	background: var(--color-primary);
}

.template-actions {
	display: flex;
	gap: 1rem;
	margin: 1rem 0;
}

.save-results {
	margin-top: 1rem;
}

/* WCAG 2.3.3 — the template-variable chip's hover transition is decorative. */
@media (prefers-reduced-motion: reduce) {
	.variable-tag {
		transition: none;
	}
}
</style>
