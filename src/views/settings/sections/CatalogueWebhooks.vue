<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
  -
  - Webhooks admin section: the OpenRegister webhooks on the catalogue
  - register, each with its address, the catalogue events it sends and its
  - last delivery; add, edit and remove go through OpenRegister's webhooks
  - API (admin-only there). Webhooks on other registers are not listed.
  -
  - @spec openspec/specs/platform-properties/spec.md#requirement-another-system-is-notified-when-a-catalogue-entry-changes-req-plat-005
  -->
<template>
	<AlwaysVisibleSection
		id="section-webhooks"
		:name="t('stackiq', 'Webhooks')"
		:description="
			t(
				'stackiq',
				'Notify another system when an application or a contract in the catalogue changes.',
			)
		"
		:loading="loading"
		:loadingText="t('stackiq', 'Loading webhooks…')">
		<NcNoteCard v-if="error" type="error">
			{{ error }}
		</NcNoteCard>

		<NcEmptyContent
			v-if="!error && webhooks.length === 0"
			:name="t('stackiq', 'No webhooks')"
			:description="
				t(
					'stackiq',
					'Add a webhook to tell another system when the catalogue changes.',
				)
			">
			<template #icon>
				<Webhook :size="40" />
			</template>
			<template #action>
				<NcButton
					variant="primary"
					:disabled="!target"
					data-testid="webhook-add"
					@click="openEditor(null)">
					{{ t('stackiq', 'Add webhook') }}
				</NcButton>
			</template>
		</NcEmptyContent>

		<!-- Board SkSettingsExchange: the webhooks as a table (address,
		     events, last delivery, actions) with Add webhook under it. -->
		<div v-else-if="webhooks.length > 0" class="webhook-table">
			<table>
				<thead>
					<tr>
						<th scope="col">
							{{ t('stackiq', 'Address') }}
						</th>
						<th scope="col">
							{{ t('stackiq', 'Events') }}
						</th>
						<th scope="col">
							{{ t('stackiq', 'Last delivery') }}
						</th>
						<th scope="col" class="webhook-actions-cell">
							{{ t('stackiq', 'Actions') }}
						</th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="webhook in webhooks"
						:key="webhook.id"
						class="webhook-item"
						:data-testid="'webhook-' + webhook.id">
						<td class="webhook-url">
							{{ webhook.url }}
						</td>
						<td class="webhook-events">
							{{ eventLabels(webhook) }}
						</td>
						<td>
							<span
								class="webhook-delivery"
								:class="deliveryClass(webhook)"
								>{{ deliveryText(webhook) }}</span
							>
						</td>
						<td class="webhook-actions-cell">
							<NcActions
								:aria-label="
									t('stackiq', 'Actions for {address}', {
										address: webhook.url,
									})
								">
								<NcActionButton
									:data-testid="'webhook-edit-' + webhook.id"
									@click="openEditor(webhook)">
									<template #icon>
										<Pencil :size="20" />
									</template>
									{{ t('stackiq', 'Edit') }}
								</NcActionButton>
								<NcActionButton
									:data-testid="'webhook-remove-' + webhook.id"
									@click="remove(webhook)">
									<template #icon>
										<Delete :size="20" />
									</template>
									{{ t('stackiq', 'Remove') }}
								</NcActionButton>
							</NcActions>
						</td>
					</tr>
				</tbody>
			</table>
		</div>

		<template v-if="!error && webhooks.length > 0" #bodyActions>
			<NcButton
				variant="secondary"
				:disabled="!target"
				data-testid="webhook-add"
				@click="openEditor(null)">
				<template #icon>
					<Plus :size="20" />
				</template>
				{{ t('stackiq', 'Add webhook') }}
			</NcButton>
		</template>

		<EditWebhookModal
			v-if="editing"
			:webhook="editing.webhook"
			:events="events"
			:saving="saving"
			@close="editing = null"
			@save="save" />
	</AlwaysVisibleSection>
</template>

<script>
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import {
	NcActionButton,
	NcActions,
	NcButton,
	NcEmptyContent,
	NcNoteCard,
} from '@nextcloud/vue'
import Delete from 'vue-material-design-icons/Delete.vue'
import Pencil from 'vue-material-design-icons/Pencil.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import Webhook from 'vue-material-design-icons/Webhook.vue'
import AlwaysVisibleSection from '../../../components/AlwaysVisibleSection.vue'
import EditWebhookModal from '../../../modals/webhook/EditWebhookModal.vue'
import {
	catalogueEvents,
	catalogueTarget,
	lastDelivery,
	listCatalogueWebhooks,
	removeWebhook,
	saveWebhook,
	webhookBody,
	webhookEvents,
} from '../../../utils/catalogueWebhooks.js'

export default {
	name: 'CatalogueWebhooks',
	components: {
		AlwaysVisibleSection,
		Delete,
		EditWebhookModal,
		NcActionButton,
		NcActions,
		NcButton,
		NcEmptyContent,
		NcNoteCard,
		Pencil,
		Plus,
		Webhook,
	},

	data() {
		return {
			loading: true,
			saving: false,
			error: '',
			target: null,
			webhooks: [],
			editing: null,
			events: catalogueEvents(),
		}
	},

	async mounted() {
		await this.load()
	},

	methods: {
		t,

		/**
		 * Read the catalogue register and its webhooks.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/platform-properties/spec.md#requirement-another-system-is-notified-when-a-catalogue-entry-changes-req-plat-005
		 */
		async load() {
			this.loading = true
			this.error = ''
			try {
				const { data } = await axios.get(
					generateUrl('/apps/stackiq/api/voorzieningen/config'),
				)
				this.target = catalogueTarget(data?.config)
				if (!this.target) {
					this.error = t(
						'stackiq',
						'The catalogue register is not configured, so there are no webhooks to show.',
					)
					return
				}
				this.webhooks = await listCatalogueWebhooks(this.target)
			} catch (error) {
				this.error = t('stackiq', 'Could not load the webhooks: {message}', {
					message: error.message,
				})
			} finally {
				this.loading = false
			}
		},

		/**
		 * @param {object} webhook A catalogue webhook.
		 * @return {string} The catalogue events it sends, in words.
		 * @spec openspec/specs/platform-properties/spec.md#requirement-another-system-is-notified-when-a-catalogue-entry-changes-req-plat-005
		 */
		eventLabels(webhook) {
			const ids = webhookEvents(webhook, this.target)
			return this.events
				.filter((event) => ids.includes(event.id))
				.map((event) => event.label)
				.join(', ')
		},

		/**
		 * @param {object} webhook A catalogue webhook.
		 * @return {string} Its last delivery, in words.
		 * @spec openspec/specs/platform-properties/spec.md#requirement-another-system-is-notified-when-a-catalogue-entry-changes-req-plat-005
		 */
		deliveryText(webhook) {
			const last = lastDelivery(webhook)
			if (!last) {
				return t('stackiq', 'Not delivered yet')
			}
			const at = new Date(last.at).toLocaleString()
			return last.ok
				? t('stackiq', 'Last delivered {date}', { date: at })
				: t('stackiq', 'Last delivery failed {date}', { date: at })
		},

		/**
		 * The last delivery's chip colour: none yet, delivered or failed.
		 *
		 * @param {object} webhook A catalogue webhook.
		 * @return {string} The chip's modifier class.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		deliveryClass(webhook) {
			const last = lastDelivery(webhook)
			if (!last) {
				return 'webhook-delivery--none'
			}
			return last.ok ? 'webhook-delivery--ok' : 'webhook-delivery--failed'
		},

		/**
		 * Open the editor for a webhook, or for a new one.
		 *
		 * @param {object|null} webhook The webhook, or null.
		 * @return {void}
		 * @spec openspec/specs/platform-properties/spec.md#requirement-another-system-is-notified-when-a-catalogue-entry-changes-req-plat-005
		 */
		openEditor(webhook) {
			this.editing = {
				id: webhook ? webhook.id : null,
				webhook: webhook
					? { ...webhook, eventIds: webhookEvents(webhook, this.target) }
					: null,
			}
		},

		/**
		 * Store what the editor emitted, then reload the list.
		 *
		 * @param {{name: string, url: string, events: string[]}} form The entered webhook.
		 * @return {Promise<void>}
		 * @spec openspec/specs/platform-properties/spec.md#requirement-another-system-is-notified-when-a-catalogue-entry-changes-req-plat-005
		 */
		async save(form) {
			this.saving = true
			try {
				await saveWebhook(webhookBody(form, this.target), this.editing.id)
				showSuccess(t('stackiq', 'Webhook saved'))
				this.editing = null
				await this.load()
			} catch (error) {
				showError(
					t('stackiq', 'Could not save the webhook: {message}', {
						message: error.message,
					}),
				)
			} finally {
				this.saving = false
			}
		},

		/**
		 * Remove a webhook, then reload the list.
		 *
		 * @param {object} webhook The webhook.
		 * @return {Promise<void>}
		 * @spec openspec/specs/platform-properties/spec.md#requirement-another-system-is-notified-when-a-catalogue-entry-changes-req-plat-005
		 */
		async remove(webhook) {
			try {
				await removeWebhook(webhook.id)
				showSuccess(t('stackiq', 'Webhook removed'))
				await this.load()
			} catch (error) {
				showError(
					t('stackiq', 'Could not remove the webhook: {message}', {
						message: error.message,
					}),
				)
			}
		},
	},
}
</script>

<style scoped>
.webhook-table {
	overflow-x: auto;
}

.webhook-table table {
	width: 100%;
	border-collapse: collapse;
}

.webhook-table th,
.webhook-table td {
	padding: 8px 12px;
	text-align: start;
	border-bottom: 1px solid var(--color-border);
	vertical-align: middle;
}

.webhook-table th {
	font-weight: 600;
	color: var(--color-text-maxcontrast);
}

.webhook-url {
	word-break: break-all;
}

.webhook-actions-cell {
	width: 1%;
	text-align: end;
}

.webhook-delivery {
	display: inline-block;
	padding: 2px 8px;
	border-radius: var(--border-radius-pill, 999px);
	font-size: 12px;
	white-space: nowrap;
	background: var(--color-background-dark);
	color: var(--color-text-maxcontrast);
}

.webhook-delivery--ok {
	background: var(--color-success, #2d7b41);
	color: var(--color-primary-element-text, #fff);
}

.webhook-delivery--failed {
	background: var(--color-error, #c9302c);
	color: var(--color-primary-element-text, #fff);
}
</style>
