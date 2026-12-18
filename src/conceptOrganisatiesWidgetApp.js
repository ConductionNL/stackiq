/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The async half of the concept-organisaties Dashboard widget (see
 * conceptOrganisatiesWidget.js): Vue, pinia, the widget component, nextcloud-vue
 * and its CSS, loaded only when the Dashboard draws the widget.
 *
 * @spec openspec/changes/dashboard-widgets-on-demand/specs/dashboard-widgets-on-demand/spec.md
 */

import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { createApp, h } from 'vue'
import ConceptOrganisatiesWidget from './views/widgets/ConceptOrganisatiesWidget.vue'
import pinia from './pinia.js'

// Library CSS (CnDataTable + cn-cell utilities). This standalone dashboard
// bundle never runs main.js, so it must import the lib CSS itself — and the
// import must be explicit (webpack tree-shakes side-effect imports from
// aliased packages).
import '@conduction/nextcloud-vue/css/index.css'

/**
 * Mount the widget into the element the Dashboard gave it.
 *
 * @param {HTMLElement} el The widget's content element.
 * @param {string} title The widget title.
 * @return {object} The mounted Vue app.
 * @spec openspec/changes/dashboard-widgets-on-demand/specs/dashboard-widgets-on-demand/spec.md
 */
export function mountWidget(el, title) {
	const app = createApp({
		render: () => h(ConceptOrganisatiesWidget, { title }),
	})

	// Previously `Vue.mixin({ methods: { t, n } })` referenced bare `t`/`n`,
	// which resolved to Nextcloud's globals rather than to the l10n module.
	// Import them explicitly so the widget bundle does not depend on globals.
	app.mixin({ methods: { t, n } })
	app.use(pinia)

	app.mount(el)
	return app
}
