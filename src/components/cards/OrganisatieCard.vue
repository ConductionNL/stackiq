<!--
  - SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
/** * OrganisatieCard.vue * Custom card component for displaying organisatie objects
* @category Components * @package stackiq * @author Ruben Linde * @copyright 2024 *
@license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12 *
@version 1.0.0 * @link https://github.com/ConductionNL/stackiq */

<template>
	<!-- role/tabindex/keydown rather than a click-only div: the whole card
	     navigates to the organisation detail page, so it is the primary control
	     in this component and a keyboard user could not activate it at all
	     (WCAG 2.1.1). The nested .cardHeaderActions already stops propagation,
	     so the NcActions menu is unaffected. -->
	<div
		class="organisatieCard"
		role="button"
		tabindex="0"
		:aria-label="`Open ${getOrganisatieTitle(item)}`"
		@click="handleCardClick"
		@keydown.enter.prevent="handleCardClick"
		@keydown.space.prevent="handleCardClick">
		<div class="cardHeader">
			<h2 v-tooltip.bottom="getOrganisatieSummary(item)">
				<component :is="cardIcon" :size="20" />
				{{ getOrganisatieTitle(item) }}
			</h2>
			<div class="cardHeaderActions" @click.stop>
				<!-- Object Actions -->
				<NcActions :primary="true" menuName="Actions">
					<template #icon>
						<DotsHorizontal :size="20" />
					</template>
					<NcActionButton
						v-for="action in availableActions"
						:key="action.id"
						closeAfterClick
						:disabled="action.condition && !action.condition(item)"
						@click="executeObjectAction(action, item)">
						<template #icon>
							<component :is="action.icon" :size="20" />
						</template>
						{{ action.label }}
					</NcActionButton>
				</NcActions>
			</div>
		</div>

		<!-- Custom Organisation Content -->
		<div class="organisatieContent">
			<!-- Organisation View -->
			<div v-if="currentView === 'organization'">
				<!-- Organisation Type Badge -->
				<div class="organisatieBadges">
					<span
						v-if="item.type"
						class="typeBadge"
						:class="`type-${item.type.toLowerCase()}`">
						{{ item.type }}
					</span>
					<span
						v-if="provenance"
						class="sourceBadge"
						data-testid="organisatie-source"
						:title="
							t(
								'stackiq',
								'Mirrored from {catalogue}; edit it there.',
								{ catalogue: provenance.name },
							)
						">
						{{
							t('stackiq', 'From: {catalogue}', {
								catalogue: provenance.name,
							})
						}}
					</span>
					<span
						v-if="item.status"
						class="statusBadge"
						:class="`status-${item.status.toLowerCase()}`">
						{{ item.status }}
					</span>
				</div>

				<!-- A cooperation's number of participants (shared-usage-visible-to-participants REQ-DLG-012) -->
				<p
					v-if="isCooperation"
					class="organisatieParticipants"
					data-testid="organisatie-participants">
					{{
						n(
							'stackiq',
							'Cooperation · %n participant',
							'Cooperation · %n participants',
							participantCount,
						)
					}}
				</p>

				<!-- Organisation Description -->
				<div class="organisatieDescription">
					<p v-if="item.shortDescription" class="shortDescription">
						{{ item.shortDescription }}
					</p>
					<p v-else-if="item.longDescription" class="longDescription">
						{{ truncateText(item.longDescription, 150) }}
					</p>
					<p v-else class="noDescription">
						{{ t('stackiq', 'No description available') }}
					</p>
				</div>

				<!-- Organisation Details -->
				<div class="organisatieDetails">
					<div v-if="item.website" class="detailItem">
						<Globe :size="16" />
						<a
							:href="formatWebsiteUrl(item.website)"
							target="_blank"
							rel="noopener">
							{{ item.website }}
						</a>
					</div>
					<div v-if="item['e-mailadres']" class="detailItem">
						<Email :size="16" />
						<a :href="`mailto:${item['e-mailadres']}`">
							{{ item['e-mailadres'] }}
						</a>
					</div>
					<div v-if="item.telefoonnummer" class="detailItem">
						<Phone :size="16" />
						<span>{{ item.telefoonnummer }}</span>
					</div>
					<div v-if="item.kvkNummer" class="detailItem">
						<Certificate :size="16" />
						<span>KvK: {{ item.kvkNummer }}</span>
					</div>
				</div>

				<!-- Contactpersonen Count and Toggle Button -->
				<div v-if="getContactpersonenCount() > 0" class="contactCountRow">
					<div class="contactCount">
						<AccountMultiple :size="16" />
						<span>{{ getContactpersonenCount() }} contactpersonen</span>
					</div>
					<div class="viewToggleContainer" @click.stop>
						<NcButton
							:variant="
								currentView === 'contactpersonen'
									? 'primary'
									: 'secondary'
							"
							size="small"
							@click="toggleView">
							<template #icon>
								<AccountMultiple :size="16" />
							</template>
							{{
								currentView === 'contactpersonen'
									? 'Bekijk organisatie'
									: 'Bekijk contactpersonen'
							}}
						</NcButton>
					</div>
				</div>
			</div>

			<!-- Contactpersonen View -->
			<div
				v-else-if="currentView === 'contactpersonen'"
				class="contactpersonenView"
				@click.stop>
				<ContactpersonenList
					ref="contactpersonenList"
					:organisationId="item.id || item.uuid"
					:organisationData="item" />

				<!-- Toggle Button Row in Contactpersonen View -->
				<div class="contactCountRow">
					<div class="contactCount">
						<component :is="cardIcon" :size="16" />
						<span>{{ getOrganisatieAdres() }}</span>
					</div>
					<div class="viewToggleContainer">
						<NcButton
							:variant="
								currentView === 'organization'
									? 'primary'
									: 'secondary'
							"
							size="small"
							@click="toggleView">
							<template #icon>
								<component :is="cardIcon" :size="16" />
							</template>
							{{
								currentView === 'contactpersonen'
									? 'Bekijk organisatie'
									: 'Bekijk contactpersonen'
							}}
						</NcButton>
					</div>
				</div>
			</div>
		</div>
	</div>
</template>

<script>
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { NcActionButton, NcActions, NcButton } from '@nextcloud/vue'
import AccountMultiple from 'vue-material-design-icons/AccountMultiple.vue'
import Certificate from 'vue-material-design-icons/Certificate.vue'
import DotsHorizontal from 'vue-material-design-icons/DotsHorizontal.vue'
import Email from 'vue-material-design-icons/Email.vue'
import Phone from 'vue-material-design-icons/Phone.vue'
import Globe from 'vue-material-design-icons/Web.vue'
import ContactpersonenList from '../ContactpersonenList.vue'
import { provenanceOf } from '../../utils/provenance.js'
import { participantsOf } from '../../utils/sharedUsage.js'

/**
 * Whether a view change switches to the contact person view from another
 * view.
 *
 * @param {string} newView The new view.
 * @param {string} oldView The old view.
 * @return {*} Truthy when it does.
 */
function isSwitchToContactpersonen(newView, oldView) {
	return newView === 'contactpersonen' && oldView && oldView !== 'contactpersonen'
}

/**
 * The summary of an organisation from its type: "<type> organisatie" when it
 * also has a name, else the type, else ''.
 *
 * @param {object|null} item The organisation.
 * @return {string} The summary.
 */
function typeSummary(item) {
	if (item?.type && item?.name) return `${item.type} organisatie`
	return item?.type || ''
}

export default {
	name: 'OrganisatieCard',
	components: {
		NcActions,
		NcActionButton,
		NcButton,
		DotsHorizontal,
		Globe,
		Email,
		Phone,
		Certificate,
		AccountMultiple,
		ContactpersonenList,
	},

	props: {
		/**
		 * The organisation item data
		 */
		item: {
			type: Object,
			required: true,
		},

		/**
		 * Available actions for this organisation
		 */
		objectActions: {
			type: Array,
			default: () => [],
		},

		/**
		 * Icon component for the card
		 */
		cardIcon: {
			type: [String, Object],
			required: true,
		},
	},

	data() {
		return {
			currentView: 'organization', // 'organization' or 'contactpersonen'
		}
	},

	computed: {
		/**
		 * @return {{name: string, url: string|null}|null} The peer catalogue a mirrored organisation came from, or null.
		 * @spec openspec/specs/federated-catalog-sync/spec.md#requirement-mirrored-entries-show-where-they-came-from-req-fed-011
		 */
		provenance() {
			return provenanceOf(this.item)
		},

		/**
		 * @return {Array<object>} The card's actions: a mirror, read only here, offers no edit or delete.
		 * @spec openspec/specs/federated-catalog-sync/spec.md#requirement-mirrored-entries-show-where-they-came-from-req-fed-011
		 */
		availableActions() {
			if (!this.provenance) {
				return this.objectActions
			}
			return this.objectActions.filter(
				(action) => !['edit', 'delete'].includes(action?.id),
			)
		},

		/**
		 * @return {boolean} Whether the organisation is a cooperation.
		 * @spec openspec/changes/archive/2026-11-24-shared-usage-visible-to-participants/specs/deelnames-gebruik/spec.md#requirement-a-cooperation-shows-its-participants-req-dlg-012
		 */
		isCooperation() {
			return ['Collaboration', 'Samenwerking'].includes(this.item?.type)
		},

		/**
		 * @return {number} How many participant organisations the cooperation lists, each once.
		 * @spec openspec/changes/archive/2026-11-24-shared-usage-visible-to-participants/specs/deelnames-gebruik/spec.md#requirement-a-cooperation-shows-its-participants-req-dlg-012
		 */
		participantCount() {
			return participantsOf({ participants: this.item?.participants }).length
		},
	},

	watch: {
		/**
		 * Watch for changes in currentView and refresh user data when switching to contactpersonen
		 */
		currentView: {
			/**
			 * @param newView
			 * @param oldView
			 * @spec openspec/specs/fe-organizations/spec.md
			 */
			async handler(newView, oldView) {
				// Only trigger when actually switching TO contactpersonen view from a different view
				if (!isSwitchToContactpersonen(newView, oldView)) {
					return
				}
				console.info(
					'Switched to contactpersonen view, loading user info and groups...',
				)
				// Use nextTick to ensure the component is fully rendered
				await this.$nextTick()
				if (!this.canLoadContactUserInfo()) {
					return
				}
				// Add a small delay to prevent rapid successive calls
				setTimeout(() => this.loadContactUserInfo(), 100)
			},

			immediate: false,
		},
	},

	methods: {
		n,
		t,

		/**
		 * Emit the `click` event CnCardGrid/CnIndexPage listen on for
		 * navigation (CnPageRenderer.onRowOpen resolves the matching
		 * type:"detail" page by register+schema and pushes to it). The
		 * default CnObjectCard wires this via CnCardGrid's cardListeners;
		 * a custom cardComponent like this one must emit it explicitly —
		 * without it, clicking an organisation card was a no-op.
		 *
		 * @return {void}
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		handleCardClick() {
			this.$emit('click', this.item)
		},

		/**
		 * Get the display title for the organisation
		 *
		 * @param {object} item - The organisation object
		 * @return {string} The title to display
		 */
		getOrganisatieTitle(item) {
			return (
				item?.name
				|| item?.name
				|| item?.['@self']?.name
				|| 'Unknown Organisation'
			)
		},

		/**
		 * Get the summary/tooltip text for the organisation
		 *
		 * @param {object} item - The organisation object
		 * @return {string} The summary text
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		getOrganisatieSummary(item) {
			if (item?.shortDescription) return item.shortDescription
			if (item?.longDescription) return item.longDescription
			return typeSummary(item)
		},

		/**
		 * Whether the contact person list is there and can load user info.
		 *
		 * @return {*} Truthy when it can.
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		canLoadContactUserInfo() {
			return (
				this.$refs.contactpersonenList
				&& this.$refs.contactpersonenList.loadUserInfoAndGroups
			)
		},

		/**
		 * Load the contact person list's user info and groups, if the list
		 * can still load them.
		 *
		 * @return {Promise<void>} Resolves once loaded.
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		async loadContactUserInfo() {
			if (this.canLoadContactUserInfo()) {
				await this.$refs.contactpersonenList.loadUserInfoAndGroups()
			}
		},

		/**
		 * Execute an object action
		 *
		 * @param {object} action - The action to execute
		 * @param {object} item - The item to execute the action on
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		executeObjectAction(action, item) {
			if (action.handler) {
				action.handler(item)
			}
		},

		/**
		 * Format website URL to ensure it has protocol
		 *
		 * @param {string} url - The website URL
		 * @return {string} Formatted URL with protocol
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		formatWebsiteUrl(url) {
			if (!url) return '#'
			if (url.startsWith('http://') || url.startsWith('https://')) {
				return url
			}
			return `https://${url}`
		},

		/**
		 * Truncate text to specified length
		 *
		 * @param {string} text - Text to truncate
		 * @param {number} maxLength - Maximum length
		 * @return {string} Truncated text
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		truncateText(text, maxLength = 150) {
			if (!text || text.length <= maxLength) return text
			return text.substring(0, maxLength).trim() + '...'
		},

		/**
		 * Toggle between organisation and contactpersonen views
		 *
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		async toggleView() {
			const newView =
				this.currentView === 'organization'
					? 'contactpersonen'
					: 'organization'
			this.currentView = newView

			// Note: The watch handler will handle refreshing user data when switching to contactpersonen view
			// No need to duplicate the logic here
		},

		/**
		 * Get the contactpersonen count
		 *
		 * @return {number} The number of contactpersons
		 */
		getContactpersonenCount() {
			return this.item.contactpersonen?.length || 0
		},

		/**
		 * Get the organisation address
		 *
		 * @return {string} The organisation's address
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		getOrganisatieAdres() {
			const adres = this.item?.adres
			const plaats = this.item?.plaats
			// The postcode only shows in a full street, postcode and place line.
			const postcode = adres && plaats ? this.item?.postcode : ''
			const place = [postcode, plaats].filter(Boolean).join(' ')
			return (
				[adres, place].filter(Boolean).join(', ') || 'Geen adres beschikbaar'
			)
		},
	},
}
</script>

<style scoped>
.organisatieCard {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	padding: 16px;
	background: var(--color-main-background);
	transition: box-shadow 0.2s ease;
}

.organisatieCard:hover {
	box-shadow: 0 2px 8px var(--color-box-shadow);
}

.cardHeader {
	display: flex;
	justify-content: space-between;
	align-items: flex-start;
	margin-bottom: 12px;
}

.cardHeader h2 {
	margin: 0;
	display: flex;
	align-items: center;
	gap: 8px;
	font-size: 16px;
	font-weight: 600;
	flex: 1;
	min-width: 0;
	color: var(--color-main-text);
}

.cardHeaderActions {
	display: flex;
	gap: 8px;
	align-items: center;
}

.organisatieContent {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.organisatieBadges {
	display: flex;
	gap: 8px;
	flex-wrap: wrap;
}

.typeBadge,
.sourceBadge {
	padding: 4px 8px;
	border-radius: var(--border-radius-pill);
	font-size: 12px;
	font-weight: 600;
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
}

.statusBadge {
	padding: 4px 8px;
	border-radius: var(--border-radius-pill);
	font-size: 12px;
	font-weight: 600;
	text-transform: capitalize;
}

.organisatieParticipants {
	margin: 0 0 var(--default-grid-baseline, 4px);
	color: var(--color-text-maxcontrast);
}

.typeBadge {
	background: var(--color-primary-light);
	color: var(--color-primary-element-text);
}

.typeBadge.type-gemeente {
	background: var(--color-primary-element-light, #e3f2fd);
	color: var(--color-primary-element-light-text, #1565c0);
}

.typeBadge.type-leverancier {
	background: var(--color-background-hover, #f3e5f5);
	color: var(--color-info-text, #7b1fa2);
}

.typeBadge.type-samenwerking {
	background: var(--color-background-hover, #e8f5e8);
	color: var(--color-success-text, #2e7d32);
}

.statusBadge {
	background: var(--color-background-dark);
	color: var(--color-text-lighter);
}

.statusBadge.status-actief {
	background: var(--color-background-hover, #e8f5e8);
	color: var(--color-success-text, #2e7d32);
}

.statusBadge.status-concept {
	background: var(--color-background-hover, #fff3e0);
	color: var(--color-warning-text, #f57c00);
}

.statusBadge.status-deactief {
	background: var(--color-background-hover, #ffebee);
	color: var(--color-error-text, #c62828);
}

.organisatieDescription {
	line-height: 1.4;
}

.shortDescription,
.longDescription {
	margin: 0;
	color: var(--color-main-text);
	font-size: 14px;
}

.noDescription {
	margin: 0;
	color: var(--color-text-lighter);
	font-style: italic;
	font-size: 14px;
}

.organisatieDetails {
	display: flex;
	flex-direction: column;
	gap: 6px;
}

.detailItem {
	display: flex;
	align-items: center;
	gap: 8px;
	font-size: 13px;
	color: var(--color-main-text);
}

.detailItem a {
	color: var(--color-primary);
	text-decoration: none;
}

.detailItem a:hover {
	text-decoration: underline;
}

.contactCountRow {
	display: flex;
	justify-content: space-between;
	align-items: center;
	padding-top: 8px;
	border-top: 1px solid var(--color-border-dark);
}

.contactCount {
	display: flex;
	align-items: center;
	gap: 6px;
	font-size: 13px;
	color: var(--color-text-lighter);
}

.viewToggleContainer {
	display: flex;
}

.contactpersonenView {
	padding-top: 12px;
	border-top: 1px solid var(--color-border-dark);
}

.contactpersonenHeader {
	display: flex;
	justify-content: space-between;
	align-items: center;
	margin-bottom: 12px;
}

.contactpersonenHeader h3 {
	margin: 0;
	font-size: 16px;
	font-weight: 600;
	color: var(--color-main-text);
}

/* WCAG 2.3.3 — the card's hover shadow transition is decorative; the shadow
   still appears, it just appears instantly. */
@media (prefers-reduced-motion: reduce) {
	.organisatieCard {
		transition: none;
	}
}
</style>
