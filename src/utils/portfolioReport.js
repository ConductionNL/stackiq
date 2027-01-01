// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

/**
 * Pure display-formatting helpers for the portfolio rationalization report
 * (the value/fit plot and the contract panels). Mirrors `lifecyclePhase.js` / `contractCost.js` /
 * `licensePosture.js`: no I/O, no `@nextcloud/*` imports, no translation
 * calls (labels that need `t()` stay in the Vue component, matching
 * `LifecycleRoadmapView.phaseLabel()`), so these functions are directly
 * unit-testable with plain vitest.
 *
 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md
 */

/**
 * NL Design System token for each quadrant's accent colour — one of the four
 * semantic status colours plus a neutral for Unclassified, never a
 * hardcoded hex (ADR-003).
 *
 * @type {Record<string, string>}
 */
export const QUADRANT_COLORS = {
	Tolerate: 'var(--color-text-maxcontrast, #767676)',
	Invest: 'var(--color-success, #46ba61)',
	Migrate: 'var(--color-warning, #e9a300)',
	Eliminate: 'var(--color-error, #e04224)',
	Unclassified: 'var(--color-border-dark, #949494)',
}

/**
 * The accent colour for a quadrant key, falling back to the primary element
 * colour for an unknown key (defensive — never throws on a bad key).
 *
 * @param {string} key A TIME quadrant (Tolerate, Invest, Migrate, Eliminate or Unclassified).
 * @return {string} A CSS custom-property reference.
 * @spec openspec/specs/portfolio-rationalization-time/spec.md#requirement-portfolio-rationalization-report-aggregates-per-organisation
 */
export function quadrantColor(key) {
	return QUADRANT_COLORS[key] || 'var(--color-primary-element)'
}

/**
 * Format a cost figure as a euro label, falling back to a plain rounded
 * figure if `Intl.NumberFormat` is unavailable. Zero/falsy amounts render
 * as an em dash (matches `LicensePostureView`'s "—" convention for absent
 * figures).
 *
 * @param {number} amount The amount.
 * @return {string} Currency label, or an em dash when zero/falsy.
 * @spec openspec/specs/portfolio-rationalization-time/spec.md#requirement-portfolio-rationalization-report-aggregates-per-organisation
 */
export function formatCurrency(amount) {
	if (!amount) {
		return '—'
	}
	try {
		return new Intl.NumberFormat('nl-NL', {
			style: 'currency',
			currency: 'EUR',
			maximumFractionDigits: 0,
		}).format(amount)
	} catch (error) {
		return `€ ${Math.round(amount)}`
	}
}
