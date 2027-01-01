<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<!--
 The coverage map as a dashboard widget: it reads the organisation the page
 chose (`@workspace.organisation`) and hands that organisation's coverage rows
 to the map, which draws them on one GEMMA view.

 @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-003-the-coverage-shall-be-drawn-on-a-gemma-view-as-a-map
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
		 */
		organisation() {
			const bag = this.workspace?.value ?? this.workspace
			return String(bag?.organisation ?? '')
		},
	},

	watch: {
		organisation: {
			immediate: true,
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
		 */
		async load() {
			if (!this.organisation) {
				this.components = []
				return
			}
			try {
				const { data } = await axios.get(
					generateUrl('/apps/stackiq/api/reference-component-coverage'),
					{ params: { organisation: this.organisation } },
				)
				this.components = Array.isArray(data?.components)
					? data.components
					: []
			} catch {
				this.components = []
			}
		},
	},
}
</script>
