<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Stackiq app shell. Mounts CnAppRoot with the bundled manifest
 and the customComponents registry; provides the `objectSidebarState`
 channel so detail pages (CnDetailPage) can drive a single
 host-rendered CnObjectSidebar through the #sidebar slot.

 Global modals/dialogs (`<Modals />`, `<Dialogs />`) stay mounted at
 the app root so legacy custom components (OrganisatieIndexView,
 StackiqSettingsPage) can still trigger them through the
 navigationStore.modal channel.

 @spec openspec/changes/softwarecatalog-manifest-v1/tasks.md#task-4.3
-->
<template>
	<div class="stackiq-app-root">
		<CnAppRoot
			:aiCompanion="true"
			:manifest="manifest"
			:customComponents="customComponents"
			:formatters="formatters"
			:cellWidgets="cellWidgets"
			:registry="registry"
			:pageTypes="pageTypes"
			appId="stackiq"
			:translate="translateForApp"
			:permissions="permissions"
			:initialOrganisationUuid="activeOrganisationUuid"
			:initialOrganisation="activeOrganisation">
			<template #sidebar="{ pageSidebarComponent }">
				<CnObjectSidebar
					v-if="objectSidebarState.active"
					:title="objectSidebarState.title"
					:subtitle="objectSidebarState.subtitle"
					:objectType="objectSidebarState.objectType"
					:objectId="objectSidebarState.objectId"
					:register="objectSidebarState.register"
					:schema="objectSidebarState.schema"
					:hiddenTabs="objectSidebarState.hiddenTabs"
					:tabs="objectSidebarState.tabs"
					:open="objectSidebarState.open"
					@update:open="objectSidebarState.open = $event" />
				<!-- The manifest page's own sidebar (pages[].sidebarComponent). Passed in
				     as a slot prop because filling this slot suppresses CnAppRoot's
				     fallback, which is what hid the flow sidebar. -->
				<component :is="pageSidebarComponent" v-if="pageSidebarComponent" />
			</template>
			<!-- Suppress the default read-only CnTenantBadge — OrganisationSwitcher
			     below renders a combined active-organisation label + switcher
			     instead, self-contained (see design.md's "no slot-inject
			     dependency" decision), so there is exactly one on-screen
			     indicator. -->
			<template #tenant-badge />
			<template #header-actions>
				<OrganisationSwitcher
					v-if="organisations.length > 0"
					:organisations="organisations"
					:activeOrganisationUuid="activeOrganisationUuid"
					:isBeheerder="isBeheerder" />
			</template>
		</CnAppRoot>

		<!-- Legacy global modals + dialogs (keep until every consumer migrates to CnFormDialog / CnDeleteDialog). -->
		<Modals />
		<Dialogs />
	</div>
</template>

<script>
import { CnAppRoot } from '@conduction/nextcloud-vue'
import { loadState } from '@nextcloud/initial-state'
import { translate as ncT } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { defineAsyncComponent, reactive } from 'vue'
import OrganisationSwitcher from './components/organisations/OrganisationSwitcher.vue'
import Dialogs from './dialogs/Dialogs.vue'
import Modals from './modals/Modals.vue'
import appCellWidgets from './cellWidgets.js'
import { setActiveOrganisationUuid } from './composables/orClient.js'
import appFormatters from './formatters.js'

/**
 * The object sidebar (files tab with webdav, notes tab with its rich editor
 * and emoji data, audit trail) renders only while objectSidebarState.active,
 * so it is loaded on first use instead of shipping in the first bundle. It is
 * the same module CnAppRoot lazy-loads, so both share one chunk.
 *
 * @spec openspec/specs/frontend-bundle-hygiene/spec.md
 */
const CnObjectSidebar = defineAsyncComponent(() =>
	import('@conduction/nextcloud-vue/dist/esm/components/CnObjectSidebar/CnObjectSidebar.vue.js').then(
		(m) => m.default,
	),
)

export default {
	name: 'App',

	components: {
		CnAppRoot,
		CnObjectSidebar,
		Modals,
		Dialogs,
		OrganisationSwitcher,
	},

	/**
	 * @spec exclude Vue dependency-injection provider — framework plumbing
	 */
	provide() {
		return {
			// Channel for CnDetailPage → host-rendered CnObjectSidebar.
			// `reactive()` (Vue 3) makes the plain object reactive; injecting
			// the object itself — not a value read off it — is what keeps the
			// channel live for every injecting descendant.
			objectSidebarState: this.objectSidebarState,
		}
	},

	props: {
		/**
		 * Manifest object — passed from main.js bootstrap. CnAppRoot reads
		 * `manifest.dependencies` for the dependency-check phase and
		 * `manifest.menu` for the default CnAppNav.
		 */
		manifest: {
			type: Object,
			required: true,
		},

		/**
		 * Registry of consumer-injected components used by:
		 *   - `type: "custom"` pages (`page.component`)
		 *   - `headerComponent` / `actionsComponent` slot overrides
		 *   - `pages[].config.sidebar.tabs[].component` (detail tab tabs)
		 *   - `pages[].config.sections[].component` (settings rich sections)
		 */
		customComponents: {
			type: Object,
			default: () => ({}),
		},

		/**
		 * 5-kind component registry (v2 manifest pattern per hydra ADR-036).
		 * Each entry: { kind, component, ...kindMetadata }. Replaces
		 * customComponents for v2 manifests; both coexist during the
		 * transition window.
		 */
		registry: {
			type: Object,
			default: () => ({}),
		},

		/**
		 * Page-type registry — `{ index, detail, dashboard, settings, ... }`.
		 * Wired through to descendant `CnPageRenderer` instances via
		 * provide/inject.
		 */
		pageTypes: {
			type: Object,
			default: null,
		},
	},

	data() {
		return {
			// App cell formatters for manifest columns (`columns[].formatter`).
			formatters: appFormatters,
			// App cell widgets for manifest columns (`columns[].widget`).
			cellWidgets: appCellWidgets,
			objectSidebarState: reactive({
				active: false,
				open: true,
				objectType: '',
				objectId: '',
				title: '',
				subtitle: '',
				register: '',
				schema: '',
				hiddenTabs: [],
				tabs: undefined,
			}),

			/**
			 * The authenticated user's organisations, and which one is
			 * currently active — fetched once at boot from `/api/me`
			 * (multi-org-membership). Empty/null until that fetch resolves;
			 * `OrganisationSwitcher` only renders once populated.
			 */
			organisations: [],
			activeOrganisationUuid: null,
			activeOrganisation: null,
			isBeheerder: false,
		}
	},

	computed: {
		/**
		 * The signed-in user's permission list, which the menu filters entries
		 * against, from the initial state the page provides (ShellPermissions on
		 * the server: `user`, `admin`, `access.review`, `sync.view`). Nextcloud
		 * does not set `OC.currentUser.permissions`, so that is only a fallback.
		 *
		 * @return {string[]} The permission names.
		 * @spec openspec/specs/sync-status-and-progress/spec.md#requirement-req-ssp-004-the-synchronisation-page-shall-show-the-schedule-the-last-run-and-a-running-sync-to-nextcloud-admins-and-functional-administrators
		 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-003-a-functional-administrator-shall-review-the-access-of-their-organisations-people
		 */
		permissions() {
			const provided = loadState('stackiq', 'permissions', null)
			return Array.isArray(provided)
				? provided
				: (window.OC?.currentUser?.permissions ?? [])
		},
	},

	/**
	 * @spec exclude Vue lifecycle hook — SPA shell bootstrap
	 */
	async created() {
		// The shell reads no settings at boot: the settings page loads its
		// own, and the one other reader (OrganisationMergePanel's admin
		// gate) takes it from the `permissions` initial state. The
		// organisations come with the page as initial state, so a page
		// load sends no request of the shell's own; `/api/me` is only the
		// fallback for a page that did not provide them.
		await this.loadOrganisations()
	},

	methods: {
		/**
		 * Take the authenticated user's organisations and active
		 * organisation (multi-org-membership) from the page's initial
		 * state, or, when the page did not provide them, from the
		 * `/api/me` aggregate endpoint. Seeds `CnAppRoot`'s tenant
		 * context for first paint and the `orClient.js` write-header
		 * getter; a failure leaves the app in its pre-existing
		 * single-tenant behaviour (no switcher rendered, no header
		 * stamped) rather than blocking boot.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/multi-org-membership/spec.md#requirement-the-organisation-switcher-must-list-only-the-authenticated-user-s-own-organisations-req-003
		 */
		async loadOrganisations() {
			const provided = loadState('stackiq', 'organisations', null)
			if (provided !== null && typeof provided === 'object') {
				this.applyOrganisations({
					organisations: provided,
					isBeheerder: provided.isBeheerder,
				})
				return
			}

			try {
				const response = await fetch(generateUrl('/apps/stackiq/api/me'), {
					headers: { requesttoken: OC.requestToken },
				})
				if (!response.ok) return

				this.applyOrganisations(await response.json())
			} catch (e) {
				// eslint-disable-next-line no-console
				console.warn(
					'[stackiq] Failed to load organisations; continuing single-tenant',
					e,
				)
			}
		},

		/**
		 * Record the organisations, the active one and `isBeheerder` from
		 * an `/api/me`-shaped answer.
		 *
		 * @param {object} data `{ organisations: { all, active }, isBeheerder }`.
		 * @return {void}
		 * @spec openspec/specs/multi-org-membership/spec.md#requirement-the-organisation-switcher-must-list-only-the-authenticated-user-s-own-organisations-req-003
		 */
		applyOrganisations(data) {
			const orgs = data?.organisations?.all ?? []
			const active = data?.organisations?.active ?? null

			this.organisations = Array.isArray(orgs) ? orgs : []
			this.activeOrganisation = active
			this.activeOrganisationUuid = active?.uuid ?? null
			this.isBeheerder = data?.isBeheerder === true
			setActiveOrganisationUuid(this.activeOrganisationUuid)
		},

		/**
		 * Translate function passed down to CnAppRoot / CnAppNav /
		 * CnPageRenderer. Closes over the Nextcloud `translate` import so
		 * the lib never has to know our app id.
		 *
		 * @param {string} key Translation key.
		 * @return {string} Translated string (or the key on miss).
		 * @spec exclude i18n wrapper around @nextcloud/l10n translate
		 */
		translateForApp(key) {
			return ncT('stackiq', key)
		},
	},
}
</script>
