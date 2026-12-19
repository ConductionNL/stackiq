<?php

/**
 * Concept Organisaties Dashboard Widget.
 *
 * @category  Dashboard
 * @package   OCA\Stackiq\Dashboard
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Stackiq\Dashboard;

use OCA\Stackiq\Kernel\AppIdentity;
use OCP\Dashboard\IWidget;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Util;
use Override;

class ConceptOrganisatiesWidget implements IWidget {
	/**
	 * Constructor for ConceptOrganisatiesWidget.
	 *
	 * @param IL10N $l10n The localization service
	 * @param IURLGenerator $url The URL generator service
	 */
	public function __construct(
		private IL10N $l10n,
		private IURLGenerator $url,
	) {
	}//end __construct()

	/**
	 * Returns the unique widget identifier.
	 *
	 * @return string The widget ID
	 *
	 * @spec openspec/specs/app-id-rename/spec.md#requirement-externally-owned-identifiers-stay-frozen
	 */
	#[Override]
	public function getId(): string {
		// FROZEN across the softwarecatalog -> stackiq rename. The Dashboard app
		// stores each user's chosen widgets BY WIDGET ID, in its own `dashboard`
		// appid namespace in `oc_preferences`. Renaming this id therefore does
		// not error: the widget simply stops matching the stored selection and
		// silently vanishes from every dashboard that had it. Stable 0.1.148 to
		// 0.2.0 shipped the renamed id anyway, so the repair step
		// `RepointDashboardWidgetId` rewrites that id back to this one in every
		// user's `dashboard`/`layout` row — the Dashboard rows are ordinary user
		// preferences, which `IConfig` reaches like this app's own.
		return 'softwarecatalog_concept_organisaties_widget';
	}//end getId()

	/**
	 * Returns the widget title.
	 *
	 * @return string The translated widget title
	 *
	 * @spec openspec/specs/concept-organizations-widget/spec.md
	 */
	#[Override]
	public function getTitle(): string {
		return $this->l10n->t('Draft organisations');
	}//end getTitle()

	/**
	 * Returns the display order for this widget.
	 *
	 * @return int The widget order value
	 */
	#[Override]
	public function getOrder(): int {
		return 10;
	}//end getOrder()

	/**
	 * Returns the CSS icon class for this widget.
	 *
	 * @return string The icon CSS class name
	 */
	#[Override]
	public function getIconClass(): string {
		return 'icon-stackiq-widget';
	}//end getIconClass()

	/**
	 * Returns the URL for the full widget page.
	 *
	 * @return string|null The URL or null if no dedicated page
	 */
	#[Override]
	public function getUrl(): ?string {
		return null;
	}//end getUrl()

	/**
	 * Loads the required scripts and styles for this widget.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)
	 *
	 * @spec openspec/specs/concept-organizations-widget/spec.md
	 * @spec openspec/changes/dashboard-widgets-on-demand/specs/dashboard-widgets-on-demand/spec.md
	 */
	#[Override]
	public function load(): void {
		$appId = AppIdentity::APP_ID;
		// The widget's own small webpack runtime and registrar only: Nextcloud runs load()
		// for every enabled widget on every Dashboard, shown or not. Vue, pinia, the
		// component and nextcloud-vue load when the Dashboard draws the widget
		// (src/conceptOrganisatiesWidget.js).
		Util::addScript(application: $appId, file: $appId . '-widget-runtime');
		Util::addScript(application: $appId, file: $appId . '-conceptOrganisatiesWidget');
		Util::addStyle(application: $appId, file: 'dashboardWidgets');
	}//end load()
}//end class
