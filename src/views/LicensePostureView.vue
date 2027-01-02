<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<div class="postureView">
		<div class="pv-header">
			<h2 class="pv-title">
				{{ t('stackiq', 'License posture') }}
			</h2>
			<p class="pv-intro">
				{{
					t(
						'stackiq',
						'Open-source vs closed-source posture of the applications you actually run, weighted by in-production deployment, with per-vendor and per-organisation breakdowns.',
					)
				}}
			</p>
			<NcButton
				variant="tertiary"
				:aria-label="t('stackiq', 'Refresh data')"
				@click="loadData">
				<template #icon>
					<NcLoadingIcon v-if="loading" :size="20" />
					<Refresh v-else :size="20" />
				</template>
				{{ t('stackiq', 'Refresh') }}
			</NcButton>
		</div>

		<NcLoadingIcon v-if="loading" :size="40" class="pv-loading" />

		<template v-else>
			<!-- Portfolio posture -->
			<section class="pv-section" data-testid="posture-portfolio">
				<h3 class="pv-sectionTitle">
					{{ t('stackiq', 'Portfolio posture') }}
				</h3>
				<div class="pv-kpis">
					<div class="pv-kpi">
						<span class="pv-kpiValue">{{ openSharePct }}</span>
						<span class="pv-kpiLabel">{{
							t('stackiq', 'Open-source share (in production)')
						}}</span>
					</div>
					<div class="pv-kpi">
						<span class="pv-kpiValue">{{ portfolio.open }}</span>
						<span class="pv-kpiLabel">{{
							t('stackiq', 'Open source')
						}}</span>
					</div>
					<div class="pv-kpi">
						<span class="pv-kpiValue">{{ portfolio.closed }}</span>
						<span class="pv-kpiLabel">{{
							t('stackiq', 'Closed source')
						}}</span>
					</div>
					<div class="pv-kpi">
						<span class="pv-kpiValue">{{ portfolio.unknown }}</span>
						<span class="pv-kpiLabel">{{
							t('stackiq', 'Unknown')
						}}</span>
					</div>
				</div>
			</section>

			<!-- Per-vendor rollup -->
			<section class="pv-section" data-testid="posture-vendor">
				<h3 class="pv-sectionTitle">
					{{ t('stackiq', 'Per-vendor rollup') }}
				</h3>
				<NcEmptyContent
					v-if="vendorRows.length === 0"
					:name="t('stackiq', 'No in-production deployments')" />
				<table v-else class="pv-table">
					<thead>
						<tr>
							<th scope="col">{{ t('stackiq', 'Vendor') }}</th>
							<th scope="col">
								{{ t('stackiq', 'Deployments') }}
							</th>
							<th scope="col">{{ t('stackiq', 'Open') }}</th>
							<th scope="col">{{ t('stackiq', 'Closed') }}</th>
							<th scope="col">
								{{ t('stackiq', 'Unknown') }}
							</th>
							<th scope="col">
								{{ t('stackiq', 'Annual cost') }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="row in vendorRows"
							:key="row.vendorId"
							data-testid="posture-vendor-row">
							<td>{{ row.vendorName }}</td>
							<td>{{ row.deployments }}</td>
							<td>{{ row.mix.openCount }}</td>
							<td>{{ row.mix.closedCount }}</td>
							<td>{{ row.mix.unknownCount }}</td>
							<td>{{ row.costLabel }}</td>
						</tr>
					</tbody>
				</table>
			</section>

			<!-- SaaS subscriptions, including the ones bought outside IT -->
			<section class="pv-section" data-testid="posture-saas">
				<h3 class="pv-sectionTitle">
					{{ t('stackiq', 'SaaS subscriptions') }}
				</h3>
				<div
					class="pv-filter"
					role="group"
					:aria-label="t('stackiq', 'Filter the subscriptions')">
					<NcButton
						:variant="saasOutsideItOnly ? 'tertiary' : 'secondary'"
						:aria-pressed="saasOutsideItOnly ? 'false' : 'true'"
						data-testid="posture-saas-all"
						@click="saasOutsideItOnly = false">
						{{ t('stackiq', 'All subscriptions') }}
					</NcButton>
					<NcButton
						:variant="saasOutsideItOnly ? 'secondary' : 'tertiary'"
						:aria-pressed="saasOutsideItOnly ? 'true' : 'false'"
						data-testid="posture-saas-outside-it"
						@click="saasOutsideItOnly = true">
						{{ t('stackiq', 'Bought outside IT') }}
					</NcButton>
				</div>
				<NcEmptyContent
					v-if="saasRows.length === 0"
					:name="
						saasOutsideItOnly
							? t('stackiq', 'No subscriptions bought outside IT')
							: t('stackiq', 'No SaaS subscriptions')
					" />
				<table v-else class="pv-table">
					<thead>
						<tr>
							<th scope="col">{{ t('stackiq', 'Application') }}</th>
							<th scope="col">{{ t('stackiq', 'Supplier') }}</th>
							<th scope="col">{{ t('stackiq', 'Organisation') }}</th>
							<th scope="col">
								{{ t('stackiq', 'Buying department') }}
							</th>
							<th scope="col">
								{{ t('stackiq', 'Bought outside IT') }}
							</th>
							<th scope="col">{{ t('stackiq', 'Annual cost') }}</th>
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="row in saasRows"
							:key="row.usageId"
							data-testid="posture-saas-row">
							<td>{{ row.applicationName }}</td>
							<td>{{ row.supplierName }}</td>
							<td>{{ row.organisationName }}</td>
							<td>{{ row.department }}</td>
							<td>{{ row.boughtOutsideItLabel }}</td>
							<td>{{ row.costLabel }}</td>
						</tr>
					</tbody>
				</table>
			</section>

			<!-- Per-organisation report -->
			<section class="pv-section" data-testid="posture-org">
				<h3 class="pv-sectionTitle">
					{{ t('stackiq', 'Per-organisation open-source-first report') }}
				</h3>
				<div class="pv-orgSelect">
					<NcSelect
						v-model="selectedOrg"
						:options="organisationOptions"
						:inputLabel="t('stackiq', 'Organisation')"
						:placeholder="t('stackiq', 'Select an organisation')"
						trackBy="uuid"
						label="label" />
				</div>
				<div
					v-if="selectedOrg"
					class="pv-orgReport"
					data-testid="posture-org-report">
					<div class="pv-kpis">
						<div class="pv-kpi">
							<span class="pv-kpiValue">{{ orgSharePct }}</span>
							<span class="pv-kpiLabel">{{
								t('stackiq', 'Open-source share')
							}}</span>
						</div>
						<div class="pv-kpi">
							<span class="pv-kpiValue">{{ orgPosture.open }}</span>
							<span class="pv-kpiLabel">{{
								t('stackiq', 'Open source')
							}}</span>
						</div>
						<div class="pv-kpi">
							<span class="pv-kpiValue">{{ orgPosture.closed }}</span>
							<span class="pv-kpiLabel">{{
								t('stackiq', 'Closed source')
							}}</span>
						</div>
					</div>
					<div v-if="orgClosedContributors.length" class="pv-contributors">
						<span class="pv-contribLabel"
							>{{ t('stackiq', 'Closed-source applications') }}:</span
						>
						<ul>
							<li v-for="c in orgClosedContributors" :key="c.id">
								{{ c.name }}
							</li>
						</ul>
					</div>
				</div>
			</section>

			<!-- Seats: licences in use against licences bought -->
			<section class="pv-section" data-testid="posture-seats">
				<h3 class="pv-sectionTitle">
					{{ t('stackiq', 'Seats') }}
				</h3>
				<NcEmptyContent
					v-if="seatTableRows.length === 0"
					:name="t('stackiq', 'No licence contracts with counts')" />
				<table v-else class="pv-table">
					<thead>
						<tr>
							<th scope="col">{{ t('stackiq', 'Application') }}</th>
							<th scope="col">{{ t('stackiq', 'Organisation') }}</th>
							<th scope="col">{{ t('stackiq', 'Licence metric') }}</th>
							<th scope="col">
								{{ t('stackiq', 'Licences bought') }}
							</th>
							<th scope="col">
								{{ t('stackiq', 'Licences in use') }}
							</th>
							<th scope="col">{{ t('stackiq', 'Status') }}</th>
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="row in seatTableRows"
							:key="row.contractId"
							:class="{ 'pv-row--over': row.isOver }"
							data-testid="posture-seat-row">
							<td>
								<router-link
									v-if="row.contractId"
									:to="{
										name: 'ContractDetail',
										params: { id: row.contractId },
									}">
									{{ row.applicationName }}
								</router-link>
								<template v-else>
									{{ row.applicationName }}
								</template>
							</td>
							<td>{{ row.organisationName }}</td>
							<td>{{ row.metricLabel }}</td>
							<td>{{ row.boughtLabel }}</td>
							<td>{{ row.inUseLabel }}</td>
							<td>{{ row.stateLabel }}</td>
						</tr>
					</tbody>
				</table>
			</section>
		</template>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcEmptyContent, NcLoadingIcon, NcSelect } from '@nextcloud/vue'
import Refresh from 'vue-material-design-icons/Refresh.vue'
import { useLiveCollections } from '../composables/useLiveCollections.js'
import { objectStore } from '../store/store.js'
import {
	licenceMixCounts,
	perOrganisationPosture,
	perVendorRollup,
	portfolioPosture,
	SEAT_STATE,
	seatRows,
} from '../utils/licensePosture.js'
import { indexByUuid } from '../utils/lifecyclePhase.js'
import { fetchObjectTypeCollection } from '../utils/objectTypeCollection.js'
import { saasSubscriptionRows } from '../utils/saasSubscriptions.js'
import { licenceMetricLabel, seatStateLabel } from '../utils/seatLabels.js'

/**
 * A record's display name (of its object envelope when it has one), else
 * the given UUID.
 *
 * @param {object} record The record.
 * @param {string} id Its UUID.
 * @return {string} The name.
 * @spec openspec/specs/software-license-posture/spec.md
 */
function displayNameOr(record, id) {
	const data = record.object || record
	return data.name || data.title || id
}

/**
 * @class LicensePostureView
 * @module Views
 * @copyright 2026 Conduction B.V.
 * @license EUPL-1.2
 *
 * Portfolio software-license posture (SAM overview): the open-source vs
 * closed-source share of the in-production application portfolio, a per-vendor
 * rollup (deployments + licence mix + annualised cost CONSUMED from
 * contract-administration, never re-derived), and a per-organisation
 * open-source-first report. All derived at query time from existing schemas via
 * the licensePosture util; nothing stored. No app-local aggregation engine.
 *
 * @spec openspec/specs/software-license-posture/spec.md
 */
export default {
	name: 'LicensePostureView',
	components: {
		NcButton,
		NcLoadingIcon,
		NcSelect,
		NcEmptyContent,
		Refresh,
	},

	/**
	 * Live updates (nc-vue liveUpdatesPlugin, default-on since beta.212):
	 * subscribe to the collection scope of every type this view renders.
	 * Events are refetch hints — the plugin re-runs fetchCollection into
	 * the same getCollection() state the computeds read, so the view
	 * re-renders without extra bridging. Subscriptions are gated on the
	 * lazy type registration in loadData() and released on unmount.
	 *
	 * @return {object} Empty — the subscriptions are side-effect only
	 * @spec openspec/specs/realtime-updates-ui/spec.md
	 */
	setup() {
		useLiveCollections(objectStore, [
			'module',
			'usage',
			'organization',
			'catalogContract',
		])
		return {}
	},

	data() {
		return {
			loading: true,
			selectedOrg: null,
			saasOutsideItOnly: false,
		}
	},

	computed: {
		/**
		 * All module records.
		 *
		 * @return {Array} Module records.
		 * @spec openspec/specs/software-license-posture/spec.md
		 */
		modules() {
			return objectStore.getCollection('module')?.results || []
		},

		/**
		 * All gebruik records.
		 *
		 * @return {Array} Gebruik records.
		 * @spec openspec/specs/software-license-posture/spec.md
		 */
		usages() {
			return objectStore.getCollection('usage')?.results || []
		},

		/**
		 * All contract records (cost source; may be empty — cost degrades to empty).
		 *
		 * @return {Array} Contract records.
		 * @spec openspec/specs/software-license-posture/spec.md
		 */
		contracts() {
			return objectStore.getCollection('catalogContract')?.results || []
		},

		/**
		 * The Seats section rows, names resolved and labels translated.
		 *
		 * @return {Array<object>} One row per counted licence contract, over-licence first.
		 * @spec openspec/specs/licence-seats/spec.md#requirement-req-lsc-003-the-license-posture-page-shall-list-every-counted-licence-contract-with-its-seat-state-over-use-first
		 */
		seatTableRows() {
			return seatRows(this.contracts, this.usages).map((row) => ({
				...row,
				applicationName:
					this.moduleNameIndex[row.moduleId]
					|| row.contractNumber
					|| t('stackiq', 'Contract'),
				organisationName: this.organisatieIndex[row.consumerId] || '',
				metricLabel: licenceMetricLabel(row.metric),
				boughtLabel: row.bought.toLocaleString(),
				inUseLabel: row.inUse === null ? '' : row.inUse.toLocaleString(),
				stateLabel: seatStateLabel(row),
				isOver: row.state === SEAT_STATE.OVER,
			}))
		},

		/**
		 * Organisation UUID → display name.
		 *
		 * @return {object} Lookup map.
		 * @spec openspec/specs/software-license-posture/spec.md
		 */
		organisatieIndex() {
			return indexByUuid(
				objectStore.getCollection('organization')?.results || [],
				displayNameOr,
			)
		},

		/**
		 * Module UUID → display name.
		 *
		 * @return {object} Lookup map.
		 * @spec openspec/specs/software-license-posture/spec.md
		 */
		moduleNameIndex() {
			return indexByUuid(this.modules, displayNameOr)
		},

		/**
		 * Portfolio posture summary.
		 *
		 * @return {object} Posture summary.
		 * @spec openspec/specs/software-license-posture/spec.md
		 */
		portfolio() {
			return portfolioPosture(this.modules, this.usages)
		},

		/**
		 * Open-source share as a percentage label.
		 *
		 * @return {string} e.g. "67%" or "—".
		 * @spec openspec/specs/software-license-posture/spec.md
		 */
		openSharePct() {
			return this.portfolio.openShare === null
				? '—'
				: `${Math.round(this.portfolio.openShare * 100)}%`
		},

		/**
		 * Per-vendor rollup rows resolved to display names + cost labels.
		 *
		 * @return {Array} Vendor rows.
		 * @spec openspec/specs/software-license-posture/spec.md
		 */
		vendorRows() {
			return perVendorRollup(this.modules, this.usages, this.contracts)
				.map((row) => this.vendorRow(row))
				.sort((a, b) => b.deployments - a.deployments)
		},

		/**
		 * The SaaS subscriptions, all or only those bought outside IT, with
		 * their names, buying department and yearly cost resolved.
		 *
		 * @return {Array<object>} The subscription rows.
		 * @spec openspec/changes/archive/2026-11-30-capability-rows-the-code-does-not-yet-meet/specs/saas-subscriptions/spec.md#requirement-the-licences-page-lists-saas-subscriptions-with-their-yearly-cost-including-ones-bought-outside-it-req-clr-001
		 */
		saasRows() {
			return saasSubscriptionRows(
				{
					usages: this.usages,
					contracts: this.contracts,
					modules: this.modules,
				},
				this.saasOutsideItOnly,
			).map((row) => ({
				...row,
				applicationName:
					this.moduleNameIndex[row.moduleId]
					|| row.moduleId
					|| t('stackiq', 'Unknown application'),
				supplierName: row.supplierId ? this.vendorLabel(row.supplierId) : '',
				organisationName: this.organisatieIndex[row.consumerId] || '',
				boughtOutsideItLabel: row.boughtOutsideIt
					? t('stackiq', 'Yes')
					: t('stackiq', 'No'),
				costLabel: this.costText(row.annualCost),
			}))
		},

		/**
		 * Organisation options for the per-organisation report.
		 *
		 * @return {Array<{uuid: string, label: string}>} Options.
		 * @spec openspec/specs/software-license-posture/spec.md
		 */
		organisationOptions() {
			return Object.entries(this.organisatieIndex).map(([uuid, label]) => ({
				uuid,
				label,
			}))
		},

		/**
		 * The selected organisation's posture.
		 *
		 * @return {object} Org posture.
		 * @spec openspec/specs/software-license-posture/spec.md
		 */
		orgPosture() {
			if (!this.selectedOrg) {
				return {
					total: 0,
					open: 0,
					closed: 0,
					unknown: 0,
					openShare: null,
					closedContributors: [],
				}
			}
			return perOrganisationPosture(
				this.selectedOrg.uuid,
				this.modules,
				this.usages,
			)
		},

		/**
		 * The selected org's open-source share percentage label.
		 *
		 * @return {string} e.g. "50%" or "—".
		 * @spec openspec/specs/software-license-posture/spec.md
		 */
		orgSharePct() {
			return this.orgPosture.openShare === null
				? '—'
				: `${Math.round(this.orgPosture.openShare * 100)}%`
		},

		/**
		 * Closed-source contributors of the selected org, resolved to names.
		 *
		 * @return {Array<{id: string, name: string}>} Contributors.
		 * @spec openspec/specs/software-license-posture/spec.md
		 */
		orgClosedContributors() {
			return this.orgPosture.closedContributors.map((id) => ({
				id,
				name: this.moduleNameIndex[id] || id,
			}))
		},
	},

	async mounted() {
		await this.loadData()
	},

	methods: {
		t,

		/**
		 * Load the collections the posture depends on.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/software-license-posture/spec.md
		 */
		async loadData() {
			this.loading = true
			try {
				if (
					!objectStore.settings
					&& typeof objectStore.fetchSettings === 'function'
				) {
					await objectStore.fetchSettings()
				}
				await Promise.all([
					this.fetchType('module'),
					this.fetchType('usage'),
					this.fetchType('organization'),
					this.fetchType('catalogContract'),
				])
			} catch (error) {
				console.error('LicensePostureView: failed to load data', error)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Fetch one object type collection, registering the type if needed.
		 *
		 * @param {string} type Object type slug.
		 * @return {Promise<void>}
		 * @spec openspec/specs/software-license-posture/spec.md
		 */
		async fetchType(type) {
			await fetchObjectTypeCollection(objectStore, type)
		},

		/**
		 * The display name of a vendor, else its id, else a placeholder.
		 *
		 * @param {string} vendorId The vendor id.
		 * @return {string} The name.
		 * @spec openspec/specs/software-license-posture/spec.md
		 */
		vendorLabel(vendorId) {
			return (
				this.organisatieIndex[vendorId]
				|| vendorId
				|| t('stackiq', 'Unknown vendor')
			)
		},

		/**
		 * A yearly cost as a currency label, or a dash when unknown.
		 *
		 * @param {number|null} annualCost The cost.
		 * @return {string} The label.
		 * @spec openspec/specs/software-license-posture/spec.md
		 */
		costText(annualCost) {
			return annualCost === null ? '—' : this.formatCurrency(annualCost)
		},

		/**
		 * One vendor rollup row resolved to its display name, licence mix
		 * counts and cost label.
		 *
		 * @param {object} row The rollup row.
		 * @return {object} The vendor row.
		 * @spec openspec/specs/software-license-posture/spec.md
		 */
		vendorRow(row) {
			return {
				vendorId: row.vendorId,
				vendorName: this.vendorLabel(row.vendorId),
				deployments: row.deployments,
				mix: licenceMixCounts(row.mix),
				costLabel: this.costText(row.annualCost),
			}
		},

		/**
		 * Format an annual-cost number as a euro label.
		 *
		 * @param {number} amount The amount.
		 * @return {string} Currency label.
		 * @spec openspec/specs/software-license-posture/spec.md
		 */
		formatCurrency(amount) {
			try {
				return new Intl.NumberFormat('nl-NL', {
					style: 'currency',
					currency: 'EUR',
					maximumFractionDigits: 0,
				}).format(amount)
			} catch (error) {
				return `€ ${Math.round(amount)}`
			}
		},
	},
}
</script>

<style scoped>
.postureView {
	padding: 20px;
}

.pv-header {
	display: flex;
	flex-direction: column;
	gap: 8px;
	margin-bottom: 20px;
}

.pv-title {
	margin: 0;
	font-size: 20px;
	font-weight: 600;
}

.pv-intro {
	margin: 0;
	color: var(--color-text-maxcontrast);
	max-width: 72ch;
}

.pv-section {
	margin-bottom: 28px;
}

.pv-sectionTitle {
	margin: 0 0 12px;
	font-size: 16px;
	border-bottom: 1px solid var(--color-border);
	padding-bottom: 4px;
}

.pv-kpis {
	display: flex;
	gap: 24px;
	flex-wrap: wrap;
}

.pv-kpi {
	display: flex;
	flex-direction: column;
	min-width: 120px;
}

.pv-kpiValue {
	font-size: 28px;
	font-weight: 600;
}

.pv-kpiLabel {
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.pv-row--over td {
	color: var(--color-error-text);
}

.pv-filter {
	display: flex;
	gap: calc(var(--default-grid-baseline, 4px) * 2);
	margin-block-end: calc(var(--default-grid-baseline, 4px) * 2);
}

.pv-table {
	width: 100%;
	border-collapse: collapse;
}

.pv-table th,
.pv-table td {
	text-align: left;
	padding: 8px 10px;
	border-bottom: 1px solid var(--color-border);
}

.pv-orgSelect {
	max-width: 420px;
	margin-bottom: 16px;
}

.pv-contributors {
	margin-top: 12px;
}

.pv-contribLabel {
	font-weight: 600;
}

.pv-loading {
	margin: 40px auto;
	display: block;
}
</style>
