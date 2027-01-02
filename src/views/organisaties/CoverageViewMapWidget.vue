<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<!--
 The coverage map as a dashboard widget: it reads the organisation the page
 chose (`@workspace.organisation`) and hands that organisation's coverage rows
 to the map, which draws them on one GEMMA view.

 @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-003-the-coverage-shall-be-drawn-on-a-gemma-view-as-a-map
 @visual exclude A screenshot baseline needs a live instance with GEMMA data seeded; tests/e2e/workflows/reference-component-coverage.spec.ts drives the widget on the GEMMA plate page and is not run yet.
-->
<template>
	<CoverageViewMap v-if="components.length" :components="components" />
</template>

<script>
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import CoverageViewMap from './CoverageViewMap.vue'

/**
 * @class CoverageViewMapWidget
 * @module Views
 * @copyright 2026 Conduction B.V.
 * @license EUPL-1.2
 *
 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-003-the-coverage-shall-be-drawn-on-a-gemma-view-as-a-map
 */
export default {
	name: 'CoverageViewMapWidget',
	components: { CoverageViewMap },

	inject: {
		workspace: { from: 'cnWorkspaceContext', default: null },
	},

	data() {
		return { components: [] }
	},

	computed: {
		/**
		 * The organisation the page picked.
		 *
		 * @return {string} Its uuid, empty when none is picked.
		 *
		 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-003-the-coverage-shall-be-drawn-on-a-gemma-view-as-a-map
		 */
		organisation() {
			const bag = this.workspace?.value ?? this.workspace
			return String(bag?.organisation ?? '')
		},
	},

	watch: {
		organisation: {
			immediate: true,
			/**
			 * Reload the rows when the page picks another organisation.
			 *
			 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-003-the-coverage-shall-be-drawn-on-a-gemma-view-as-a-map
			 */
			handler() {
				this.load()
			},
		},
	},

	methods: {
		/**
		 * Read the picked organisation's coverage rows.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-003-the-coverage-shall-be-drawn-on-a-gemma-view-as-a-map
		 */
		async load() {
			this.components = this.organisation
				? await this.fetchComponents(this.organisation)
				: []
		},

		/**
		 * Fetch one organisation's coverage rows.
		 *
		 * @param {string} organisation The organisation's uuid.
		 * @return {Promise<Array>} Its rows, empty when the request fails.
		 *
		 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-003-the-coverage-shall-be-drawn-on-a-gemma-view-as-a-map
		 */
		async fetchComponents(organisation) {
			try {
				const { data } = await axios.get(
					generateUrl('/apps/stackiq/api/reference-component-coverage'),
					{ params: { organisation } },
				)
				return Array.isArray(data?.components) ? data.components : []
			} catch {
				return []
			}
		},
	},
}
</script>
