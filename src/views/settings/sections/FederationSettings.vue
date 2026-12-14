<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<!--
 - @copyright Copyright (c) 2026 Conduction B.V. <info@conduction.nl>
 - @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 -
 - Federation settings admin section: view federation availability + the
 - configured peers, add/remove a peer (subject to the server-side SSRF
 - allowlist), trigger a manual pull, and show per-peer status (catalogue
 - name, address, last pull, mirrored objects, last error, failure streak
 - + stale flag). Rendered inside the admin settings panel — admin-gated by the
 - IDelegatedSettings framework and by the AuthorizedAdminSetting attribute on
 - every FederationController method; NOT registered in the in-app router.
 -->

<template>
	<AlwaysVisibleSection
		id="section-federation"
		:name="t('stackiq', 'Catalog federation')"
		:description="
			t(
				'stackiq',
				'Subscribe to peer catalogs and pull their published entries into this instance.',
			)
		"
		:loading="loading"
		:loadingText="t('stackiq', 'Loading federation status…')"
		:showRefreshButton="true"
		:refreshing="loading"
		:refreshButtonText="t('stackiq', 'Refresh status')"
		@refresh="loadStatus">
		<!-- Availability banner. -->
		<NcNoteCard v-if="!status.available" type="warning">
			{{
				t(
					'stackiq',
					'Federation is unavailable. It requires the OpenCatalogi app to be installed and enabled.',
				)
			}}
		</NcNoteCard>
		<NcNoteCard v-else-if="!status.enabled" type="warning">
			{{
				t(
					'stackiq',
					'Federation is available but disabled. Switch it on below to announce this catalog and pull peer catalogs.',
				)
			}}
		</NcNoteCard>

		<!-- The switch, and whether this catalog is registered with the directory. -->
		<div class="federation-switch">
			<NcCheckboxRadioSwitch
				type="switch"
				data-testid="federation-switch"
				:modelValue="status.enabled"
				:disabled="switching"
				@update:modelValue="setEnabled">
				{{ t('stackiq', 'Federation is on') }}
			</NcCheckboxRadioSwitch>
		</div>

		<!-- Board SkSettingsExchange: the Aangekondigd line (whether this
		     catalogue is registered with the directory, and if not why) and the
		     Herkomst line (fetched objects carry the name of their catalogue). -->
		<dl class="federation-facts">
			<dt>{{ t('stackiq', 'Announced') }}</dt>
			<dd>
				<!-- The live region is a span: a dd with a role is no longer a dd
				     for assistive technology (axe definition-list). -->
				<span
					class="federation-registration"
					:class="{
						'federation-registration--failed':
							status.registration.state === 'failed',
					}"
					data-testid="federation-registration"
					role="status">
					{{ registrationText }}
				</span>
			</dd>
			<dt>{{ t('stackiq', 'Directory') }}</dt>
			<dd class="federation-directory">
				{{ status.directoryUrl || t('stackiq', 'No directory configured') }}
			</dd>
			<dt>{{ t('stackiq', 'Origin') }}</dt>
			<dd data-testid="federation-origin">
				{{ originText }}
			</dd>
		</dl>

		<!-- Add-peer control: open from Add peer under the table (board
		     SkSettingsExchange), and always open while no peer is subscribed. -->
		<div
			v-if="addFormShown"
			class="federation-add-peer"
			data-testid="federation-add-peer">
			<h3>{{ t('stackiq', 'Add a federation peer') }}</h3>
			<p class="help-text">
				{{
					t(
						'stackiq',
						'Private and loopback hosts are blocked unless explicitly allowlisted via the local_federation_hosts setting.',
					)
				}}
			</p>
			<div class="federation-add-row">
				<NcTextField
					v-model="newPeerUrl"
					:label="t('stackiq', 'Peer catalog URL')"
					placeholder="https://catalog.example.org"
					:disabled="adding"
					@keydown.enter="addPeer" />
				<NcButton
					variant="secondary"
					:disabled="adding || newPeerUrl.trim() === ''"
					@click="addPeer">
					<template #icon>
						<NcLoadingIcon v-if="adding" :size="20" />
						<Plus v-else :size="20" />
					</template>
					{{ t('stackiq', 'Add peer') }}
				</NcButton>
			</div>
		</div>

		<!-- Peer list. -->
		<div class="federation-peers">
			<h3>{{ t('stackiq', 'Subscribed peers') }}</h3>

			<NcEmptyContent
				v-if="status.peers.length === 0"
				:name="t('stackiq', 'No peers subscribed')"
				:description="
					t('stackiq', 'Add a peer catalog URL above to start federating.')
				">
				<template #icon>
					<LanDisconnect :size="40" />
				</template>
			</NcEmptyContent>

			<!-- Board SkSettingsExchange: the peers as a table (catalogue,
			     address, last pulled, objects, actions). -->
			<div v-else class="peer-table">
				<table>
					<thead>
						<tr>
							<th scope="col">
								{{ t('stackiq', 'Catalogue') }}
							</th>
							<th scope="col">
								{{ t('stackiq', 'Address') }}
							</th>
							<th scope="col">
								{{ t('stackiq', 'Last pulled') }}
							</th>
							<th scope="col">
								{{ t('stackiq', 'Objects') }}
							</th>
							<th scope="col" class="peer-actions-cell">
								{{ t('stackiq', 'Actions') }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="peer in status.peers"
							:key="peer.url"
							class="peer-item">
							<td>
								<span class="peer-name">{{ peer.name }}</span>
								<span class="peer-badges">
									<span
										v-if="peer.stale"
										class="peer-badge peer-badge--stale">
										{{ t('stackiq', 'Stale') }}
									</span>
									<span
										v-else-if="!peer.allowed"
										class="peer-badge peer-badge--blocked">
										{{ t('stackiq', 'Blocked by SSRF guard') }}
									</span>
									<span v-else class="peer-badge peer-badge--ok">
										{{ t('stackiq', 'Healthy') }}
									</span>
								</span>
							</td>
							<td class="peer-url">
								{{ peer.url }}
							</td>
							<td>
								<span
									v-if="peer.lastError"
									class="peer-error"
									role="status">
									{{
										t('stackiq', 'Error: {reason}', {
											reason: errorReason(peer.lastError),
										})
									}}
								</span>
								<span
									class="peer-last-pulled"
									:class="{ 'help-text': peer.lastError }">
									{{
										peer.lastPulledAt
											? t('stackiq', 'Last pulled {date}', {
													date: pulledAt(
														peer.lastPulledAt,
													),
												})
											: t('stackiq', 'Never pulled')
									}}
								</span>
								<span class="peer-failures help-text">
									{{
										n(
											'stackiq',
											'{count} consecutive failure (stale after {threshold})',
											'{count} consecutive failures (stale after {threshold})',
											peer.failures,
											{
												count: peer.failures,
												threshold: status.staleAfter,
											},
										)
									}}
								</span>
							</td>
							<td class="peer-objects">
								{{
									n(
										'stackiq',
										'{count} object',
										'{count} objects',
										peer.objectCount,
										{ count: peer.objectCount },
									)
								}}
							</td>
							<td class="peer-actions-cell">
								<!-- Board SkSettingsExchange: the peer's action menu;
								     Pull now fetches this peer alone, Remove peer asks first. -->
								<NcActions
									:aria-label="
										t('stackiq', 'Actions for {address}', {
											address: peer.name || peer.url,
										})
									">
									<NcActionButton
										class="peer-pull"
										:disabled="
											!status.enabled
											|| pulling
											|| pullingUrl === peer.url
										"
										@click="pullOne(peer)">
										<template #icon>
											<NcLoadingIcon
												v-if="pullingUrl === peer.url"
												:size="20" />
											<Sync v-else :size="20" />
										</template>
										{{ t('stackiq', 'Pull now') }}
									</NcActionButton>
									<NcActionButton
										class="peer-remove"
										:disabled="removingUrl === peer.url"
										@click="confirmRemove(peer)">
										<template #icon>
											<NcLoadingIcon
												v-if="removingUrl === peer.url"
												:size="20" />
											<Delete v-else :size="20" />
										</template>
										{{ t('stackiq', 'Remove peer') }}
									</NcActionButton>
								</NcActions>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
		</div>

		<!-- Board SkSettingsExchange: Add peer and Pull now under the table. -->
		<template v-if="status.available" #bodyActions>
			<NcButton
				variant="secondary"
				data-testid="federation-open-add"
				:disabled="addFormShown"
				@click="openAddPeer">
				<template #icon>
					<Plus :size="20" />
				</template>
				{{ t('stackiq', 'Add peer') }}
			</NcButton>
			<NcButton
				variant="secondary"
				data-testid="federation-pull"
				:disabled="!status.enabled || pulling || status.peers.length === 0"
				@click="triggerPull">
				<template #icon>
					<NcLoadingIcon v-if="pulling" :size="20" />
					<Sync v-else :size="20" />
				</template>
				{{ t('stackiq', 'Pull now') }}
			</NcButton>
		</template>

		<!-- Board SkSettingsExchange: the confirmation before a peer goes. -->
		<RemovePeerDialog
			v-if="confirmPeer"
			:peer="confirmPeer"
			@close="confirmPeer = null"
			@confirm="removeConfirmed" />

		<!-- Last manual-pull result. -->
		<NcNoteCard v-if="pullSummary" type="success">
			{{ pullSummary }}
		</NcNoteCard>
	</AlwaysVisibleSection>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import {
	NcActionButton,
	NcActions,
	NcButton,
	NcCheckboxRadioSwitch,
	NcEmptyContent,
	NcLoadingIcon,
	NcNoteCard,
	NcTextField,
} from '@nextcloud/vue'
import { defineComponent } from 'vue'
import Delete from 'vue-material-design-icons/Delete.vue'
import LanDisconnect from 'vue-material-design-icons/LanDisconnect.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import Sync from 'vue-material-design-icons/Sync.vue'
import AlwaysVisibleSection from '../../../components/AlwaysVisibleSection.vue'
import RemovePeerDialog from '../../../modals/federation/RemovePeerDialog.vue'
import {
	apiRequest,
	federationRegistrationText,
	normaliseFederationStatus,
} from '../../../utils/adminApi.js'

/**
 * Federation settings admin section.
 *
 * @spec openspec/specs/federated-catalog-sync/spec.md
 */
export default defineComponent({
	name: 'FederationSettings',
	components: {
		AlwaysVisibleSection,
		NcActionButton,
		NcActions,
		NcButton,
		NcCheckboxRadioSwitch,
		NcEmptyContent,
		NcLoadingIcon,
		NcNoteCard,
		NcTextField,
		RemovePeerDialog,
		Sync,
		Plus,
		Delete,
		LanDisconnect,
	},

	/**
	 * @return {object} Component data.
	 */
	data() {
		return {
			loading: false,
			adding: false,
			pulling: false,
			switching: false,
			removingUrl: null,
			pullingUrl: null,
			confirmPeer: null,
			newPeerUrl: '',
			addOpen: false,
			pullSummary: '',
			status: {
				available: false,
				enabled: false,
				directoryUrl: '',
				registration: { state: 'none', reason: '', at: null },
				staleAfter: 3,
				message: '',
				peers: [],
			},
		}
	},

	computed: {
		/**
		 * Whether the add-peer field shows: opened from Add peer, or while no
		 * peer is subscribed yet.
		 *
		 * @return {boolean} True when the field shows.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/tasks.md#2-1
		 */
		addFormShown() {
			return this.addOpen || this.status.peers.length === 0
		},

		/**
		 * The board's Herkomst line: fetched objects show their source, named
		 * after the first subscribed peer when there is one.
		 *
		 * @return {string} The line.
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/tasks.md#2-1
		 */
		originText() {
			const peer = this.status.peers.find((p) => p && p.name)
			if (!peer) {
				return t(
					'stackiq',
					'Fetched objects show the catalogue they came from',
				)
			}
			return t(
				'stackiq',
				'Fetched objects show their source, for example "From: {name}"',
				{ name: peer.name },
			)
		},

		/**
		 * Whether this catalog is registered with the directory, and if not why.
		 *
		 * @return {string} The line under the switch.
		 * @spec openspec/specs/federated-catalog-sync/spec.md#requirement-instance-registers-with-an-opencatalogi-directory
		 */
		registrationText() {
			return federationRegistrationText(
				this.status.registration,
				(text, vars) => t('stackiq', text, vars),
			)
		},
	},

	/**
	 * Load the federation status on mount.
	 *
	 * @spec openspec/specs/federated-catalog-sync/spec.md
	 */
	async created() {
		await this.loadStatus()
	},

	methods: {
		t,
		n,

		/**
		 * A pull moment as date and time in UTC, the zone the server records.
		 *
		 * @param {string} iso - The ISO-8601 moment.
		 * @return {string} For example "2026-11-20 08:00 UTC".
		 * @spec openspec/specs/federated-catalog-sync/spec.md#requirement-mirrored-entries-show-where-they-came-from-req-fed-011
		 */
		pulledAt(iso) {
			const match = /^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})/.exec(iso)
			return match ? match[1] + ' ' + match[2] + ' UTC' : iso
		},

		/**
		 * The words for a peer's last error: the known codes translated, any
		 * other reason as the server gave it.
		 *
		 * @param {string} reason - The recorded error.
		 * @return {string} The words.
		 * @spec openspec/specs/federated-catalog-sync/spec.md#requirement-mirrored-entries-show-where-they-came-from-req-fed-011
		 */
		errorReason(reason) {
			const known = {
				'not reachable': t('stackiq', 'not reachable'),
				blocked: t('stackiq', 'blocked by the SSRF guard'),
			}
			return known[reason] || reason
		},

		/**
		 * Load federation status from the admin endpoint.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/federated-catalog-sync/spec.md
		 */
		async loadStatus() {
			this.loading = true
			try {
				const data = await apiRequest('federation/status')
				this.status = normaliseFederationStatus(data)
			} catch (error) {
				showError(
					t('stackiq', 'Could not load federation status')
						+ ': '
						+ error.message,
				)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Switch federation on or off. Switching it on announces this catalog to
		 * the directory; the answer is the status with the registration.
		 *
		 * @param {boolean} enabled - Whether federation is on.
		 * @return {Promise<void>}
		 * @spec openspec/specs/federated-catalog-sync/spec.md#requirement-instance-registers-with-an-opencatalogi-directory
		 */
		async setEnabled(enabled) {
			this.switching = true
			try {
				const data = await apiRequest('federation/enabled', {
					method: 'PUT',
					body: { enabled: enabled === true },
				})
				this.status = normaliseFederationStatus(data)
				if (
					enabled === true
					&& this.status.registration.state === 'registered'
				) {
					showSuccess(
						t(
							'stackiq',
							'Federation is on and this catalog is registered',
						),
					)
				} else if (enabled !== true) {
					showSuccess(t('stackiq', 'Federation is off'))
				}
			} catch (error) {
				showError(
					t('stackiq', 'Could not switch federation')
						+ ': '
						+ error.message,
				)
			} finally {
				this.switching = false
			}
		},

		/**
		 * Open the add-peer field from the Add peer button under the table.
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/tasks.md#2-1
		 */
		openAddPeer() {
			this.addOpen = true
		},

		/**
		 * Add the entered peer URL to the federation allowlist.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/federated-catalog-sync/spec.md
		 */
		async addPeer() {
			const url = this.newPeerUrl.trim()
			if (url === '') {
				return
			}
			this.adding = true
			try {
				await apiRequest('federation/peers', {
					method: 'POST',
					body: { peerUrl: url },
				})
				showSuccess(t('stackiq', 'Peer added'))
				this.newPeerUrl = ''
				this.addOpen = false
				await this.loadStatus()
			} catch (error) {
				showError(t('stackiq', 'Could not add peer') + ': ' + error.message)
			} finally {
				this.adding = false
			}
		},

		/**
		 * Ask before a peer goes: Remove peer in its action menu opens the
		 * confirmation (board SkSettingsExchange).
		 *
		 * @param {object} peer - The peer row.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/tasks.md#2-1
		 */
		confirmRemove(peer) {
			this.confirmPeer = peer
		},

		/**
		 * Remove the peer the confirmation names, and close it.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/tasks.md#2-1
		 */
		async removeConfirmed() {
			const peer = this.confirmPeer
			this.confirmPeer = null
			if (peer) {
				await this.removePeer(peer.url)
			}
		},

		/**
		 * Remove a peer from the federation allowlist.
		 *
		 * @param {string} url - The peer base URL to remove.
		 * @return {Promise<void>}
		 * @spec openspec/specs/federated-catalog-sync/spec.md
		 */
		async removePeer(url) {
			this.removingUrl = url
			try {
				await apiRequest('federation/peers', {
					method: 'DELETE',
					body: { peerUrl: url },
				})
				showSuccess(t('stackiq', 'Peer removed'))
				await this.loadStatus()
			} catch (error) {
				showError(
					t('stackiq', 'Could not remove peer') + ': ' + error.message,
				)
			} finally {
				this.removingUrl = null
			}
		},

		/**
		 * Pull one peer from its action menu, then reload the table so its
		 * last pull, objects and error show the outcome.
		 *
		 * @param {object} peer - The peer row.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/tasks.md#2-1
		 */
		async pullOne(peer) {
			this.pullingUrl = peer.url
			try {
				const result = await apiRequest('federation/peers/pull', {
					method: 'POST',
					body: { peerUrl: peer.url },
				})
				const answer =
					Array.isArray(result.peers) && result.peers.length > 0
						? result.peers[0]
						: {}
				if (answer.ok === false) {
					showError(
						t('stackiq', 'Could not pull {address}', {
							address: peer.name || peer.url,
						})
							+ ': '
							+ (answer.reason || ''),
					)
				} else {
					showSuccess(
						t('stackiq', 'Pulled {address}', {
							address: peer.name || peer.url,
						}),
					)
				}
				await this.loadStatus()
			} catch (error) {
				showError(
					t('stackiq', 'Could not pull {address}', {
						address: peer.name || peer.url,
					})
						+ ': '
						+ error.message,
				)
			} finally {
				this.pullingUrl = null
			}
		},

		/**
		 * Trigger a manual pull of all configured peers.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/federated-catalog-sync/spec.md
		 */
		async triggerPull() {
			this.pulling = true
			this.pullSummary = ''
			try {
				const result = await apiRequest('federation/pull', {
					method: 'POST',
				})
				const peers = Array.isArray(result.peers) ? result.peers : []
				this.pullSummary = n(
					'stackiq',
					'Pulled {count} peer.',
					'Pulled {count} peers.',
					peers.length,
					{
						count: peers.length,
					},
				)
				showSuccess(t('stackiq', 'Federation pull completed'))
				await this.loadStatus()
			} catch (error) {
				showError(
					t('stackiq', 'Federation pull failed') + ': ' + error.message,
				)
			} finally {
				this.pulling = false
			}
		},
	},
})
</script>

<style scoped>
.help-text {
	font-size: 12px;
	color: var(--color-text-lighter);
	margin: 0;
}

.federation-switch {
	margin-bottom: calc(var(--default-grid-baseline) * 4);
}

/* Board SkSettingsExchange: a compact fact list, labels left and muted. */
.federation-facts {
	display: grid;
	grid-template-columns: max-content 1fr;
	gap: 4px 16px;
	margin: 0 0 calc(var(--default-grid-baseline) * 4);
	font-size: 14px;
}

.federation-facts dt,
.federation-facts dd {
	margin: 0;
	padding: 0;
	text-align: start;
}

.federation-facts dt {
	color: var(--color-text-maxcontrast);
}

.federation-directory {
	word-break: break-all;
}

/* The sub-headings stay for screen readers and the e2e, at the card's text size. */
.federation-add-peer h3,
.federation-peers h3 {
	margin: 0 0 4px;
	font-size: 15px;
	font-weight: 600;
}

.federation-registration--failed {
	color: var(--color-error-text);
}

.federation-add-peer {
	margin-bottom: 1.5rem;
	max-width: 640px;
}

.federation-peers {
	margin-bottom: 1.5rem;
}

.federation-add-row {
	display: flex;
	align-items: flex-end;
	gap: 0.5rem;
	margin-top: 0.5rem;
}

.federation-add-row > :first-child {
	flex: 1;
}

.peer-table {
	overflow-x: auto;
	margin-top: 0.5rem;
}

.peer-table table {
	width: 100%;
	border-collapse: collapse;
}

.peer-table th,
.peer-table td {
	padding: 8px 12px;
	text-align: start;
	vertical-align: top;
	border-bottom: 1px solid var(--color-border);
}

.peer-table th {
	font-weight: 600;
	color: var(--color-text-maxcontrast);
}

.peer-table td > span {
	display: block;
}

.peer-table td > .peer-badges {
	margin-top: 2px;
}

.peer-actions-cell {
	width: 1%;
	text-align: end;
}

.peer-name {
	font-weight: 600;
}

.peer-url {
	word-break: break-all;
}

.peer-error {
	color: var(--color-error-text);
	font-size: 12px;
}

.peer-badge {
	display: inline-block;
	border-radius: var(--border-radius-pill, 16px);
	padding: 0 0.5rem;
	font-size: 11px;
	line-height: 1.6;
}

.peer-badge--ok {
	background-color: var(--color-success, var(--color-primary-element));
	color: var(--color-primary-element-text, #fff);
}

.peer-badge--stale {
	background-color: var(--color-warning, var(--color-warning-text));
	color: var(--color-main-background);
}

.peer-badge--blocked {
	background-color: var(--color-error, var(--color-error-text));
	color: var(--color-main-background);
}
</style>
