/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The concept-organisaties Dashboard widget entry. Nextcloud runs every enabled
 * widget's load() on every Dashboard, shown or not, so this entry only registers
 * the widget; Vue, pinia, the component, nextcloud-vue and its CSS load
 * (conceptOrganisatiesWidgetApp.js) when the Dashboard draws it.
 *
 * @spec openspec/changes/dashboard-widgets-on-demand/specs/dashboard-widgets-on-demand/spec.md
 */

OCA.Dashboard.register(
	// FROZEN: must equal ConceptOrganisatiesWidget::getId(), which kept its pre-rename value.
	'softwarecatalog_concept_organisaties_widget',
	(el, { widget }) =>
		import(
			/* webpackChunkName: "concept-organisaties-widget-app" */ './conceptOrganisatiesWidgetApp.js'
		).then((module) => module.mountWidget(el, widget.title)),
)
