<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
  -->
<!--
 The value-against-fit plot of the portfolio report as a dashboard widget: it
 reads the report answer named by `content.endpointSource` for the organisation
 chosen in the page header, draws its rows with ValueFitPlot, and says when the
 answer was cut short. There is no shared scatter widget, so the plot stays
 app code (openspec/changes/declarative-pages-g3-1-portfolio-report).

 @spec openspec/changes/declarative-pages-g3-1-portfolio-report/specs/portfolio-rationalization-time/spec.md
-->
<template>
	<div class="portfolio-value-fit">
		<NcNoteCard v-if="error" type="error">
			{{ error }}
		</NcNoteCard>
		<template v-else-if="report">
			<NcNoteCard v-if="report.truncated" type="warning" data-testid="pr-truncated">
				{{ t('stackiq', 'Showing the first {shown} of {total} applications in use for this organisation. The report is bounded to protect performance.', { shown: report.includedGebruiken, total: report.totalGebruiken }) }}
			</NcNoteCard>
			<ValueFitPlot :rows="report.rows || []" />
		</template>
		<NcLoadingIcon v-else-if="loading" :size="32" />
		<p v-else class="portfolio-value-fit__empty">
			{{ t('stackiq', 'Pick an organisation above to render its portfolio rationalization report.') }}
		</p>
	</div>
</template>

<script>
import { useEndpointSource } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { NcLoadingIcon, NcNoteCard } from '@nextcloud/vue'
import { computed, inject } from 'vue'
import ValueFitPlot from './ValueFitPlot.vue'

export default {
	name: 'PortfolioValueFitWidget',

	components: { NcLoadingIcon, NcNoteCard, ValueFitPlot },

	props: {
		/**
		 * The widget's manifest content; `endpointSource` names the report endpoint and its params.
		 */
		content: {
			type: Object,
			default: () => ({}),
		},

		/**
		 * The widget id, for widget-scoped refresh.
		 */
		widgetId: {
			type: String,
			default: '',
		},
	},

	/**
	 * Reads the report named in the content, filling its tokens from the page's workspace.
	 *
	 * @param {object} props The component props.
	 * @return {object} The report answer, the loading flag, the error and the translate function.
	 * @spec openspec/changes/declarative-pages-g3-1-portfolio-report/specs/portfolio-rationalization-time/spec.md#requirement-the-portfolio-report-page-is-manifest-config
	 */
	setup(props) {
		const workspace = inject('cnWorkspaceContext', null)
		const source = computed(() => props.content?.endpointSource || null)
		const { body, loading, error } = useEndpointSource(source, {
			ctx: () => ({ workspace: workspace || {} }),
			widgetId: () => props.widgetId,
		})
		const report = computed(() => (body.value && typeof body.value === 'object' ? body.value : null))
		return { report, loading, error, t }
	},
}
</script>

<style scoped>
.portfolio-value-fit__empty {
	color: var(--color-text-maxcontrast);
}
</style>
