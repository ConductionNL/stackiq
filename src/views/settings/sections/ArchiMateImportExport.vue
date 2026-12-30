<!--
  - SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<!--
 - @copyright Copyright (c) 2023 Ruben Linde <info@conduction.nl>
 - @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 -
 - Licensed under the EUPL, Version 1.2 or – as soon they will be approved by
 - the European Commission – subsequent versions of the EUPL (the "Licence");
 - You may not use this work except in compliance with the Licence.
 - You may obtain a copy of the Licence at:
 -
 - https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 -
 - Unless required by applicable law or agreed to in writing, software
 - distributed under the Licence is distributed on an "AS IS" basis,
 - WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 - See the Licence for the specific language governing permissions and
 - limitations under the Licence.
-->

<template>
	<AlwaysVisibleSection
		:name="t('stackiq', 'ArchiMate import and export')"
		:description="
			t(
				'stackiq',
				'Open Group exchange format, opens in Archi and other modelling tools',
			)
		"
		:loading="store.loading"
		:loadingText="t('stackiq', 'Preparing ArchiMate tools…')"
		:hasInfoContent="true">
		<!-- ArchiMate Operations Section -->
		<div class="operations-section">
			<!-- Import Section -->
			<div class="import-section">
				<!-- The exchange file: board SkSettingsData has no drop zone, the
				     "Import file" button opens this picker and the import starts on the pick. -->
				<div
					v-if="!importResult && !importError"
					class="file-upload-container">
					<input
						id="archimate-file-input"
						ref="fileInput"
						type="file"
						accept=".xml,.archimate"
						class="file-input"
						data-testid="archimate-file-input"
						:aria-label="t('stackiq', 'ArchiMate exchange file')"
						:disabled="importing"
						@change="importPickedFile" />
				</div>

				<!-- Import Results (shown instead of upload when there are results) -->
				<div
					v-else-if="importResult || importError"
					class="import-results-section">
					<!-- Success Results -->
					<div
						v-if="importResult && importResult.success"
						class="success-results">
						<!-- File Information -->
						<div class="result-card">
							<h5>{{ t('stackiq', 'File Information') }}</h5>
							<div class="info-grid">
								<div class="info-item">
									<span class="label">{{
										t('stackiq', 'File Name:')
									}}</span>
									<span class="value">{{
										importResult.file_info.name
									}}</span>
								</div>
								<div class="info-item">
									<span class="label">{{
										t('stackiq', 'File Size:')
									}}</span>
									<span class="value">{{
										formatFileSize(importResult.file_info.size)
									}}</span>
								</div>
							</div>
						</div>

						<!-- Performance Metrics -->
						<div class="result-card">
							<h5>{{ t('stackiq', 'Performance Metrics') }}</h5>
							<div class="metrics-grid">
								<div class="metric-item">
									<div class="metric-value">
										{{
											formatTime(
												importResult.performance_metrics
													.total_time_seconds,
											)
										}}
									</div>
									<div class="metric-label">
										{{ t('stackiq', 'Total Time') }}
									</div>
								</div>
								<div class="metric-item">
									<div class="metric-value">
										{{
											importResult.performance_metrics.objects_processed.toLocaleString()
										}}
									</div>
									<div class="metric-label">
										{{ t('stackiq', 'Objects Processed') }}
									</div>
								</div>
								<div class="metric-item">
									<div class="metric-value">
										{{
											Math.round(
												importResult.performance_metrics
													.items_per_second,
											)
										}}/s
									</div>
									<div class="metric-label">
										{{ t('stackiq', 'Items per Second') }}
									</div>
								</div>
								<div class="metric-item">
									<div class="metric-value">
										{{
											formatMemory(
												importResult.performance_metrics
													.memory_usage.peak_memory_mb,
											)
										}}
									</div>
									<div class="metric-label">
										{{ t('stackiq', 'Peak Memory') }}
									</div>
								</div>
							</div>
						</div>

						<!-- Processing Breakdown -->
						<div class="result-card">
							<h5>{{ t('stackiq', 'Processing Breakdown') }}</h5>
							<div class="breakdown-list">
								<div class="breakdown-item">
									<span class="breakdown-label">{{
										t('stackiq', 'XML Parsing')
									}}</span>
									<span class="breakdown-value">{{
										formatTime(
											importResult.performance_metrics
												.timing_breakdown
												.xml_parsing_seconds,
										)
									}}</span>
									<span class="breakdown-rate"
										>({{
											Math.round(
												importResult.performance_metrics
													.processing_rates
													.xml_parse_objects_per_second,
											)
										}}/s)</span
									>
								</div>
								<div class="breakdown-item">
									<span class="breakdown-label">{{
										t('stackiq', 'Data Transformation')
									}}</span>
									<span class="breakdown-value">{{
										formatTime(
											importResult.performance_metrics
												.timing_breakdown
												.data_transformation_seconds,
										)
									}}</span>
									<span class="breakdown-rate"
										>({{
											Math.round(
												importResult.performance_metrics
													.processing_rates
													.transform_objects_per_second,
											).toLocaleString()
										}}/s)</span
									>
								</div>
								<div class="breakdown-item">
									<span class="breakdown-label">{{
										t('stackiq', 'Database Save')
									}}</span>
									<span class="breakdown-value">{{
										formatTime(
											importResult.performance_metrics
												.timing_breakdown
												.database_save_seconds,
										)
									}}</span>
									<span class="breakdown-rate"
										>({{
											Math.round(
												importResult.performance_metrics
													.processing_rates
													.save_objects_per_second,
											)
										}}/s)</span
									>
								</div>
							</div>
						</div>

						<!-- Statistics Summary -->
						<div
							v-if="
								importResult.statistics
								&& importResult.statistics.omschrijving
							"
							class="result-card">
							<h5>{{ t('stackiq', 'Import Summary') }}</h5>
							<div class="summary-grid">
								<div class="summary-item created">
									<div class="summary-number">
										{{
											importResult.statistics.omschrijving
												.total_objects_created
										}}
									</div>
									<div class="summary-label">
										{{ t('stackiq', 'Created') }}
									</div>
								</div>
								<div class="summary-item updated">
									<div class="summary-number">
										{{
											importResult.statistics.omschrijving
												.total_objects_updated
										}}
									</div>
									<div class="summary-label">
										{{ t('stackiq', 'Updated') }}
									</div>
								</div>
								<div class="summary-item unchanged">
									<div class="summary-number">
										{{
											importResult.statistics.omschrijving
												.total_objects_unchanged
										}}
									</div>
									<div class="summary-label">
										{{ t('stackiq', 'Unchanged') }}
									</div>
								</div>
								<button
									type="button"
									class="summary-item errors"
									:class="{
										clickable:
											importResult.statistics.omschrijving
												.total_errors > 0,
									}"
									:disabled="
										importResult.statistics.omschrijving
											.total_errors === 0
									"
									:aria-label="
										n(
											'stackiq',
											'Show details for {count} import error',
											'Show details for {count} import errors',
											importResult.statistics.omschrijving
												.total_errors,
											{
												count: importResult.statistics
													.omschrijving.total_errors,
											},
										)
									"
									@click="showErrorDetails">
									<div class="summary-number">
										{{
											importResult.statistics.omschrijving
												.total_errors
										}}
									</div>
									<div class="summary-label">
										{{ t('stackiq', 'Errors') }}
									</div>
									<div
										v-if="
											importResult.statistics.omschrijving
												.total_errors > 0
										"
										class="click-hint">
										{{ t('stackiq', 'Click to view details') }}
									</div>
								</button>
							</div>
						</div>

						<!-- Detailed Errors Modal -->
						<div
							v-if="
								showErrors
								&& importResult?.detailed_errors?.total_count > 0
							"
							class="error-details-modal">
							<div class="error-details-content">
								<div class="error-details-header">
									<h5>
										{{ t('stackiq', 'Import Errors Details') }}
									</h5>
									<NcButton
										variant="tertiary-no-background"
										:aria-label="
											t(
												'stackiq',
												'Close import error details',
											)
										"
										@click="hideErrorDetails">
										<template #icon>
											<Close :size="20" />
										</template>
									</NcButton>
								</div>

								<!-- Error Summary -->
								<div class="error-summary">
									<div class="error-stats">
										<div class="stat-item">
											<span class="stat-number">{{
												importResult.detailed_errors
													.total_count
											}}</span>
											<span class="stat-label">{{
												t('stackiq', 'Total Errors')
											}}</span>
										</div>
										<div class="stat-item">
											<span class="stat-number">{{
												Object.keys(
													importResult.detailed_errors
														.by_section,
												).length
											}}</span>
											<span class="stat-label">{{
												t('stackiq', 'Affected Sections')
											}}</span>
										</div>
									</div>
								</div>

								<!-- Most Common Errors -->
								<div
									v-if="
										importResult.detailed_errors.omschrijving
										&& importResult.detailed_errors.omschrijving
											.length > 0
									"
									class="common-errors-section">
									<h6>{{ t('stackiq', 'Most Common Issues') }}</h6>
									<div class="common-errors-list">
										<div
											v-for="error in importResult.detailed_errors.omschrijving.slice(
												0,
												5,
											)"
											:key="error.type"
											class="common-error-item">
											<div
												class="error-type-badge"
												:class="error.type">
												{{ formatErrorType(error.type) }}
											</div>
											<div class="error-details">
												<div class="error-message">
													{{ error.message }}
												</div>
												<div class="error-meta">
													<span class="error-count">{{
														n(
															'stackiq',
															'{count} occurrence',
															'{count} occurrences',
															error.total_count,
															{
																count: error.total_count,
															},
														)
													}}</span>
													<span
														v-if="
															error.affected_sections
															&& error
																.affected_sections
																.length > 0
														"
														class="affected-sections">
														{{
															t(
																'stackiq',
																'in {sections}',
																{
																	sections:
																		error.affected_sections.join(
																			', ',
																		),
																},
															)
														}}
													</span>
												</div>
											</div>
										</div>
									</div>
								</div>

								<!-- Errors by Section -->
								<div class="errors-by-section">
									<h6>{{ t('stackiq', 'Errors by Section') }}</h6>
									<div class="section-errors-list">
										<div
											v-for="(
												sectionData, sectionName
											) in importResult.detailed_errors
												.by_section"
											:key="sectionName"
											class="section-error-group">
											<div class="section-header">
												<h6>
													{{ sectionData.section_name }}
												</h6>
												<span class="section-error-count">{{
													n(
														'stackiq',
														'{count} error',
														'{count} errors',
														sectionData.total_errors,
														{
															count: sectionData.total_errors,
														},
													)
												}}</span>
											</div>
											<div class="section-error-details">
												<div
													v-for="errorGroup in sectionData.error_groups"
													:key="errorGroup.type"
													class="error-group">
													<div class="error-group-header">
														<div
															class="error-type-badge small"
															:class="errorGroup.type">
															{{
																formatErrorType(
																	errorGroup.type,
																)
															}}
														</div>
														<span
															class="error-group-count"
															>{{
																errorGroup.count
															}}</span
														>
													</div>
													<div class="error-group-message">
														{{ errorGroup.message }}
													</div>
													<div
														v-if="
															errorGroup.examples
															&& errorGroup.examples
																.length > 0
														"
														class="error-examples">
														<span
															class="examples-label"
															>{{
																t(
																	'stackiq',
																	'Examples:',
																)
															}}</span
														>
														<span
															class="examples-list"
															>{{
																errorGroup.examples.join(
																	', ',
																)
															}}</span
														>
													</div>
												</div>
											</div>
										</div>
									</div>
								</div>
							</div>
						</div>
					</div>

					<!-- Error Results -->
					<div v-else-if="importError" class="error-results">
						<NcNoteCard type="error">
							<div class="error-header">
								<AlertCircle :size="24" />
								<h4>{{ t('stackiq', 'Import Failed') }}</h4>
							</div>
							<div class="error-details">
								<!-- Configuration Error -->
								<div
									v-if="isConfigurationError(importError.message)"
									class="configuration-error">
									<p>
										<strong>{{
											t('stackiq', 'Configuration Missing:')
										}}</strong>
									</p>
									<div class="configuration-issues">
										<p>
											{{
												getConfigurationErrorDescription(
													importError.message,
												)
											}}
										</p>
										<div class="missing-items">
											<ul>
												<li
													v-for="item in getMissingConfigItems(
														importError.message,
													)"
													:key="item">
													{{ item }}
												</li>
											</ul>
										</div>
									</div>
									<div class="configuration-help">
										<h5>{{ t('stackiq', 'How to Fix:') }}</h5>
										<ol>
											<li>
												{{
													t(
														'stackiq',
														'Go to the Registers section in these settings',
													)
												}}
											</li>
											<li>
												{{
													t(
														'stackiq',
														'Use the Auto-Configure button to automatically set up AMEF schemas',
													)
												}}
											</li>
											<li>
												{{
													t(
														'stackiq',
														'Or manually configure each schema ID in the register settings',
													)
												}}
											</li>
											<li>
												{{
													t(
														'stackiq',
														'Return here to try the import again',
													)
												}}
											</li>
										</ol>
									</div>
								</div>

								<!-- General Error -->
								<div v-else>
									<p>
										<strong>{{ t('stackiq', 'Error:') }}</strong>
										{{
											importError.message
											|| t(
												'stackiq',
												'Unknown error occurred during import',
											)
										}}
									</p>
									<div
										v-if="importError.details"
										class="error-additional">
										<h5>
											{{ t('stackiq', 'Additional Details:') }}
										</h5>
										<pre>{{
											JSON.stringify(
												importError.details,
												null,
												2,
											)
										}}</pre>
									</div>
								</div>
							</div>
						</NcNoteCard>
					</div>
				</div>

				<!-- Progress of a running import -->
				<div
					v-if="importing && importProgressView"
					class="import-progress"
					aria-live="polite">
					<p v-if="selectedFile" class="import-progress__title">
						{{
							t('stackiq', '{file} is being imported', {
								file: selectedFile.name,
							})
						}}
					</p>
					<p>{{ importProgressView.label }}</p>
					<NcProgressBar
						:value="importProgressView.percentage"
						size="medium" />
					<p v-if="importProgressView.detail">
						{{ importProgressView.detail }}
					</p>
				</div>

				<NcNoteCard v-if="importCancelled" type="warning">
					{{
						t(
							'stackiq',
							'Import cancelled. {count} objects were saved before it stopped.',
							{ count: importCancelled.objects_saved || 0 },
						)
					}}
				</NcNoteCard>

				<!-- The board's action row: Import file and Export base side by side. -->
				<div class="import-button-section">
					<NcButton
						v-if="!importResult && !importError && !importing"
						variant="primary"
						data-testid="archimate-import-file"
						@click="openFilePicker">
						<template #icon>
							<CloudUpload :size="20" />
						</template>
						{{ t('stackiq', 'Import file') }}
					</NcButton>

					<NcButton
						v-if="importing"
						variant="secondary"
						:disabled="cancelling || !operationId"
						@click="cancelRunningImport">
						<template #icon>
							<Close :size="20" />
						</template>
						{{ t('stackiq', 'Cancel import') }}
					</NcButton>

					<NcButton
						v-else-if="importResult || importError"
						variant="primary"
						@click="resetImport">
						<template #icon>
							<Refresh :size="20" />
						</template>
						{{ t('stackiq', 'Reset Import') }}
					</NcButton>

					<NcButton
						variant="secondary"
						:disabled="exporting"
						@click="exportArchiMateFile">
						<template #icon>
							<NcLoadingIcon v-if="exporting" :size="20" />
							<Download v-else :size="20" />
						</template>
						{{
							exporting
								? t('stackiq', 'Exporting…')
								: t('stackiq', 'Export Base')
						}}
					</NcButton>
				</div>
			</div>

			<!-- The board's organisation row: the organisation and its export. -->
			<div class="export-section">
				<div class="export-controls">
					<div class="control-group control-group--row">
						<label for="organization-select">{{
							t('stackiq', 'Organization:')
						}}</label>
						<NcSelect
							id="organization-select"
							v-model="selectedOrganization"
							:options="organizationOptions"
							:inputLabel="t('stackiq', 'Select Organization')"
							:placeholder="t('stackiq', 'Generic')"
							:disabled="exporting" />
						<NcButton
							variant="secondary"
							:disabled="exportingOrg || !selectedOrganization"
							@click="exportOrgArchiMateFile">
							<template #icon>
								<NcLoadingIcon v-if="exportingOrg" :size="20" />
								<Download v-else :size="20" />
							</template>
							{{
								exportingOrg
									? t('stackiq', 'Exporting…')
									: t('stackiq', 'Organization Export')
							}}
						</NcButton>
					</div>

					<div v-if="selectedOrganization" class="control-group">
						<label>{{
							t('stackiq', 'Include in organization export:')
						}}</label>
						<div class="checkbox-group">
							<NcCheckboxRadioSwitch
								v-model="includeModules"
								:disabled="exportingOrg">
								{{ t('stackiq', 'Modules') }}
							</NcCheckboxRadioSwitch>
							<NcCheckboxRadioSwitch
								v-model="includeDeelnames"
								:disabled="exportingOrg">
								{{ t('stackiq', 'Deelnames') }}
							</NcCheckboxRadioSwitch>
							<NcCheckboxRadioSwitch
								v-model="includeGebruik"
								:disabled="exportingOrg">
								{{ t('stackiq', 'Gebruik') }}
							</NcCheckboxRadioSwitch>
							<NcCheckboxRadioSwitch
								v-model="includeConnections"
								:disabled="exportingOrg">
								{{ t('stackiq', 'Connections') }}
							</NcCheckboxRadioSwitch>
						</div>
					</div>
				</div>
			</div>

			<ArchiMateRoundTripCheck />
		</div>

		<!-- Info Content Slot -->
		<template #info-content>
			<div class="archimate-info">
				<h3>{{ t('stackiq', 'ArchiMate Operations') }}</h3>
				<p>
					{{
						t(
							'stackiq',
							'Import and export ArchiMate models with organization filtering support.',
						)
					}}
				</p>

				<h4>{{ t('stackiq', 'Supported Formats') }}</h4>
				<ul>
					<li>ArchiMate XML (.xml)</li>
					<li>{{ t('stackiq', 'ArchiMate model files (.archimate)') }}</li>
				</ul>
			</div>
		</template>
	</AlwaysVisibleSection>
</template>

<script>
/**
 * ArchiMate Import Component
 *
 * This component provides a streamlined ArchiMate file import interface
 * with real-time processing and detailed results display.
 *
 * @author Ruben Linde <info@conduction.nl>
 * @copyright 2023 Conduction B.V.
 * @license EUPL-1.2
 * @version 2.0.0
 */

import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
// Nextcloud Vue components
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcLoadingIcon,
	NcNoteCard,
	NcProgressBar,
	NcSelect,
} from '@nextcloud/vue'
import AlertCircle from 'vue-material-design-icons/AlertCircle.vue'
import Close from 'vue-material-design-icons/Close.vue'
// Icons
import CloudUpload from 'vue-material-design-icons/CloudUpload.vue'
import Download from 'vue-material-design-icons/Download.vue'
import Refresh from 'vue-material-design-icons/Refresh.vue'
// Components
import AlwaysVisibleSection from '../../../components/AlwaysVisibleSection.vue'
import ArchiMateRoundTripCheck from './ArchiMateRoundTripCheck.vue'
import { settingsStore } from '../../../store/store.js'
import {
	cancelImport,
	makeOperationId,
	progressView,
	startProgressPolling,
} from '../../../utils/archiMateImportProgress.js'
import { withHeartbeat } from '../../../utils/heartbeat.js'
import {
	fetchOrganizationOptions,
	missingConfigItems,
	organisationSource,
} from './archiMateConfig.js'

// The file name in a Content-Disposition header, quoted or not. The double
// quote is written as \x22 because lizard reads a lone one as a string start.
const FILENAME_PATTERN = /filename=\x22?([^\x22]*)\x22?/

/**
 * The download file name from a Content-Disposition header, or the fallback.
 *
 * @param {string|null} contentDisposition The header value.
 * @param {string} fallbackName The name used when the header names no file.
 * @return {string} The file name.
 * @spec openspec/specs/fe-settings-ui/spec.md
 */
function downloadFileName(contentDisposition, fallbackName) {
	const match = contentDisposition
		? contentDisposition.match(FILENAME_PATTERN)
		: null
	return match ? match[1] : fallbackName
}

/**
 * Save a fetch answer as a file download in the browser.
 *
 * @param {Response} response The answer.
 * @param {string} fallbackName The file name when the answer names none.
 * @return {Promise<void>}
 * @spec openspec/specs/fe-settings-ui/spec.md
 */
async function downloadResponse(response, fallbackName) {
	const blob = await response.blob()
	const url = window.URL.createObjectURL(blob)
	const fileName = downloadFileName(
		response.headers.get('content-disposition'),
		fallbackName,
	)
	const a = document.createElement('a')
	a.href = url
	a.download = fileName
	document.body.appendChild(a)
	a.click()
	window.URL.revokeObjectURL(url)
	document.body.removeChild(a)
}

/**
 * Throw the error of a failed export answer.
 *
 * @param {Response} response The answer.
 * @param {string} fallbackMessage The message when the answer carries none.
 * @return {Promise<never>}
 * @throws {Error} Always.
 * @spec openspec/specs/fe-settings-ui/spec.md
 */
async function throwExportError(response, fallbackMessage) {
	const errorData = await response.json()
	throw new Error(errorData.message || fallbackMessage)
}

/**
 * The import answer, unless it reports a failure.
 *
 * @param {object} result The parsed import answer.
 * @return {object} The answer, also when the import was cancelled.
 * @throws {Error} When the import did not succeed.
 * @spec openspec/specs/fe-settings-ui/spec.md
 */
function importResultOrThrow(result) {
	if (result.cancelled) {
		return result
	}
	if (!result.success) {
		throw new Error(
			result.error || result.message || t('stackiq', 'Import failed'),
		)
	}
	return result
}

export default {
	name: 'ArchiMateImportExport',

	components: {
		AlwaysVisibleSection,
		ArchiMateRoundTripCheck,
		NcButton,
		NcNoteCard,
		NcLoadingIcon,
		NcProgressBar,
		NcSelect,
		NcCheckboxRadioSwitch,
		CloudUpload,
		AlertCircle,
		Download,
		Refresh,
		Close,
	},

	/**
	 * @spec openspec/specs/fe-settings-ui/spec.md
	 */
	setup() {
		return {
			store: settingsStore,
		}
	},

	data() {
		return {
			importing: false,
			operationId: null,
			importProgress: null,
			importCancelled: null,
			cancelling: false,
			stopProgressPolling: null,
			exporting: false,
			exportingOrg: false,
			selectedFile: null,
			selectedOrganization: null,
			importResult: null,
			importError: null,
			showErrors: false,
			includeModules: true,
			includeDeelnames: false,
			includeGebruik: false,
			includeConnections: false,
			organizationOptions: [{ label: t('stackiq', 'Generic'), value: null }],
		}
	},

	computed: {
		/**
		 * What the page shows for the running import's progress.
		 *
		 * @return {object|null} The view, or null before any progress
		 * @spec openspec/specs/archimate-import-progress/spec.md#requirement-req-aip-003-the-settings-page-shall-show-the-progress-and-offer-a-cancel
		 */
		importProgressView() {
			return progressView(this.importProgress)
		},
	},

	/**
	 * Load organizations when component is created
	 */
	async created() {
		await this.loadOrganizations()
	},

	/**
	 * Stop polling when the page is left mid-import.
	 *
	 * @spec openspec/specs/archimate-import-progress/spec.md#requirement-req-aip-003-the-settings-page-shall-show-the-progress-and-offer-a-cancel
	 */
	beforeUnmount() {
		if (this.stopProgressPolling) {
			this.stopProgressPolling()
			this.stopProgressPolling = null
		}
	},

	methods: {
		/**
		 * The template's translate, imported rather than taken from the
		 * app-wide mixin so the section translates wherever it is mounted.
		 *
		 * @param {...*} args - as `translate()` takes them.
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-25-i18n-wrap-hardcoded-object-modal-strings/specs/fe-object-modals/spec.md#requirement-object-action-modal-text-must-be-translatable
		 */
		t(...args) {
			return t(...args)
		},

		/**
		 * The template's plural translate; see `t`.
		 *
		 * @param {...*} args - as `translatePlural()` takes them.
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-25-i18n-wrap-hardcoded-object-modal-strings/specs/fe-object-modals/spec.md#requirement-object-action-modal-text-must-be-translatable
		 */
		n(...args) {
			return n(...args)
		},

		/**
		 * Open the exchange-file picker: the board's "Import file" button.
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		openFilePicker() {
			if (this.$refs.fileInput) {
				this.$refs.fileInput.click()
			}
		},

		/**
		 * Take the picked exchange file and start its import at once: the board
		 * has no separate Import step after choosing the file.
		 *
		 * @param {Event} event - File input change event
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
		 */
		async importPickedFile(event) {
			this.handleFileSelect(event)
			if (this.selectedFile) {
				await this.importArchiMateFile()
			}
		},

		/**
		 * Handle file selection from file input
		 *
		 * @param {Event} event - File input change event
		 * @return {void}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		handleFileSelect(event) {
			const file = event.target.files[0]
			if (file) {
				this.selectedFile = file
				// Clear previous results when new file is selected
				this.importResult = null
				this.importError = null
			}
		},

		/**
		 * Format file size for display
		 *
		 * @param {number} bytes - File size in bytes
		 * @return {string} Formatted file size string
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		formatFileSize(bytes) {
			if (bytes === 0) return '0 Bytes'
			const k = 1024
			const sizes = ['Bytes', 'KB', 'MB', 'GB']
			const i = Math.floor(Math.log(bytes) / Math.log(k))
			return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i]
		},

		/**
		 * Format time duration for display
		 *
		 * @param {number} seconds - Time in seconds
		 * @return {string} Formatted time string
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		formatTime(seconds) {
			if (seconds < 1) {
				return `${Math.round(seconds * 1000)}ms`
			} else if (seconds < 60) {
				return `${seconds.toFixed(1)}s`
			} else {
				const minutes = Math.floor(seconds / 60)
				const remainingSeconds = Math.round(seconds % 60)
				return `${minutes}m ${remainingSeconds}s`
			}
		},

		/**
		 * Format memory size for display
		 *
		 * @param {number} megabytes - Memory size in megabytes
		 * @return {string} Formatted memory string
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		formatMemory(megabytes) {
			if (megabytes < 1024) {
				return `${Math.round(megabytes)} MB`
			} else {
				return `${(megabytes / 1024).toFixed(1)} GB`
			}
		},

		/**
		 * Import ArchiMate file with simplified processing
		 *
		 * @async
		 * @return {Promise<void>}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		async importArchiMateFile() {
			if (!this.selectedFile) {
				return
			}
			this.beginImport()
			try {
				this.finishImport(await this.uploadArchiMateFile())
			} catch (error) {
				this.failImport(error)
			} finally {
				this.endImport()
			}
		},

		/**
		 * Reset the import state and start polling the import progress.
		 *
		 * @return {void}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		beginImport() {
			this.importing = true
			this.importResult = null
			this.importError = null
			this.importCancelled = null
			this.importProgress = null
			this.operationId = makeOperationId()
			this.stopProgressPolling = startProgressPolling({
				operationId: this.operationId,
				http: axios,
				onProgress: (progress) => {
					this.importProgress = progress
				},
			})
		},

		/**
		 * Upload the selected file, kept alive by a heartbeat.
		 *
		 * @return {Promise<object>} The import answer.
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		async uploadArchiMateFile() {
			const formData = new FormData()
			formData.append('archiMateFile', this.selectedFile)
			formData.append('operationId', this.operationId)

			// Wrap the import operation with heartbeat to prevent 504 timeouts
			return withHeartbeat(async () => {
				// Note: Do not set Content-Type header for FormData - let browser set it with boundary
				// Also remove OCS-APIREQUEST for file uploads as it interferes with multipart form data
				const response = await fetch(
					'/index.php/apps/stackiq/api/archimate/import',
					{
						method: 'POST',
						headers: {
							requesttoken: OC.requestToken,
							'X-Requested-With': 'XMLHttpRequest',
						},
						body: formData,
					},
				)
				return importResultOrThrow(await response.json())
			}, 30000) // 30-second heartbeat interval
		},

		/**
		 * Keep the import answer: a cancellation, or a result with a notification.
		 *
		 * @param {object} result The import answer.
		 * @return {void}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		finishImport(result) {
			if (result.cancelled) {
				this.importCancelled = result
				return
			}
			this.importResult = result
			showSuccess(
				n(
					'stackiq',
					'Successfully imported {count} object in {time}',
					'Successfully imported {count} objects in {time}',
					result.performance_metrics.objects_processed,
					{
						count: result.performance_metrics.objects_processed,
						time: this.formatTime(
							result.performance_metrics.total_time_seconds,
						),
					},
				),
			)
		},

		/**
		 * Keep and show the error of a failed import.
		 *
		 * @param {Error} error The error.
		 * @return {void}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		failImport(error) {
			console.error('Error importing ArchiMate file:', error)
			this.importError = {
				message:
					error.message || t('stackiq', 'Failed to import ArchiMate file'),

				details: error.details || null,
			}
			showError(
				t('stackiq', 'Import failed: {message}', {
					message: this.importError.message,
				}),
			)
		},

		/**
		 * Stop the progress polling and clear the running-import state.
		 *
		 * @return {void}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		endImport() {
			if (this.stopProgressPolling) {
				this.stopProgressPolling()
				this.stopProgressPolling = null
			}
			this.importing = false
			this.cancelling = false
			this.operationId = null
		},

		/**
		 * Ask the server to stop the running import before its next save batch.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/archimate-import-progress/spec.md#requirement-req-aip-002-an-admin-shall-be-able-to-cancel-a-running-import
		 */
		async cancelRunningImport() {
			if (!this.operationId) {
				return
			}
			this.cancelling = true
			try {
				await cancelImport({ operationId: this.operationId, http: axios })
			} catch {
				// The import keeps running; the admin can press cancel again.
				this.cancelling = false
			}
		},

		/**
		 * Export ArchiMate file with organization filter
		 *
		 * @async
		 * @return {Promise<void>}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		async exportArchiMateFile() {
			this.exporting = true

			try {
				// Prepare export data with organization filter
				const exportData = {
					organization: this.selectedOrganization?.value ?? null,
				}

				// Wrap the export operation with heartbeat to prevent 504 timeouts
				await withHeartbeat(async () => {
					// Make the API call
					const response = await fetch(
						'/index.php/apps/stackiq/api/archimate/export',
						{
							method: 'POST',
							headers: {
								'Content-Type': 'application/json',
								'OCS-APIREQUEST': 'true',
								requesttoken: OC.requestToken,
							},
							body: JSON.stringify(exportData),
						},
					)

					if (!response.ok) {
						await throwExportError(
							response,
							t('stackiq', 'Export failed'),
						)
					}
					await downloadResponse(response, 'archimate_export.xml')

					// Show success notification
					const orgName = this.selectedOrganization
						? this.organizationOptions.find(
								(opt) => opt.value === this.selectedOrganization,
							)?.label
						: t('stackiq', 'Generic')
					showSuccess(
						t(
							'stackiq',
							'ArchiMate file exported successfully for {organization}',
							{ organization: orgName },
						),
					)
				}, 30000) // 30-second heartbeat interval
			} catch (error) {
				console.error('Error exporting ArchiMate file:', error)

				// Show error notification
				showError(
					t('stackiq', 'Export failed: {message}', {
						message: error.message,
					}),
				)
			} finally {
				this.exporting = false
			}
		},

		/**
		 * Export organization-specific ArchiMate file with enriched views
		 *
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		async exportOrgArchiMateFile() {
			if (!this.selectedOrganization) return
			this.exportingOrg = true

			try {
				const orgUuid =
					this.selectedOrganization?.value ?? this.selectedOrganization

				// Build query string from checkbox states
				const params = new URLSearchParams()
				params.set('modules', String(this.includeModules))
				params.set('deelnames', String(this.includeDeelnames))
				params.set('usage', String(this.includeGebruik))
				params.set('connections', String(this.includeConnections))

				const url = `/index.php/apps/stackiq/api/archimate/export/organization/${encodeURIComponent(orgUuid)}?${params.toString()}`

				await withHeartbeat(async () => {
					const response = await fetch(url, {
						method: 'GET',
						headers: {
							'OCS-APIREQUEST': 'true',
							requesttoken: OC.requestToken,
						},
					})

					if (!response.ok) {
						await throwExportError(
							response,
							t('stackiq', 'Organization export failed'),
						)
					}
					await downloadResponse(response, 'archimate_org_export.xml')

					const orgLabel =
						this.organizationOptions.find((opt) => opt.value === orgUuid)
							?.label ?? t('stackiq', 'Organization')
					showSuccess(
						t(
							'stackiq',
							'Organization ArchiMate file exported for {organization}',
							{ organization: orgLabel },
						),
					)
				}, 30000)
			} catch (error) {
				console.error('Error exporting organization ArchiMate file:', error)
				showError(
					t('stackiq', 'Organization export failed: {message}', {
						message: error.message,
					}),
				)
			} finally {
				this.exportingOrg = false
			}
		},

		/**
		 * Clear import results and errors
		 *
		 * @return {void}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		clearResults() {
			this.importResult = null
			this.importError = null
		},

		/**
		 * Reset import state and show upload interface again
		 *
		 * @return {void}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		resetImport() {
			// Clear all import state
			this.importResult = null
			this.importError = null
			this.selectedFile = null
			this.importing = false
			this.showErrors = false

			// Reset the file input
			if (this.$refs.fileInput) {
				this.$refs.fileInput.value = ''
			}
		},

		/**
		 * Show detailed error information
		 *
		 * @return {void}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		showErrorDetails() {
			if (this.importResult?.statistics?.omschrijving?.total_errors > 0) {
				this.showErrors = true
			}
		},

		/**
		 * Hide detailed error information
		 *
		 * @return {void}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		hideErrorDetails() {
			this.showErrors = false
		},

		/**
		 * Format error type for display
		 *
		 * @param {string} errorType - The error type to format
		 * @return {string} Formatted error type
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		formatErrorType(errorType) {
			const typeMap = {
				validation: t('stackiq', 'Validation'),
				schema: t('stackiq', 'Schema'),
				reference: t('stackiq', 'Reference'),
				property: t('stackiq', 'Property'),
				constraint: t('stackiq', 'Constraint'),
				relationship: t('stackiq', 'Relationship'),
				data_type: t('stackiq', 'Data Type'),
				encoding: t('stackiq', 'Encoding'),
				general: t('stackiq', 'General'),
			}
			return (
				typeMap[errorType]
				|| errorType.charAt(0).toUpperCase() + errorType.slice(1)
			)
		},

		/**
		 * Check if error is a configuration error
		 *
		 * @param {string} errorMessage - Error message to check
		 * @return {boolean} True if it's a configuration error
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		isConfigurationError(errorMessage) {
			return (
				errorMessage
				&& (errorMessage.includes('missing configuration')
					|| errorMessage.includes('is not configured')
					|| errorMessage.includes('Please configure all AMEF schema IDs'))
			)
		},

		/**
		 * Get configuration error description
		 *
		 * @param {string} errorMessage - Full error message
		 * @return {string} Clean description of the error
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		getConfigurationErrorDescription(errorMessage) {
			if (!errorMessage) return ''

			// Handle new error format from updated validation
			if (errorMessage.includes('is not configured')) {
				// Extract schema type from error message
				const schemaMatch = errorMessage.match(
					/Schema ID for (\w+) '([^']+)' is not configured/,
				)
				if (schemaMatch) {
					return t(
						'stackiq',
						'Missing configuration for {type} schema ({name})',
						{ type: schemaMatch[1], name: schemaMatch[2] },
					)
				}
				return t('stackiq', 'Required AMEF schema configuration is missing.')
			}

			// Extract the main description before the missing items list (legacy format)
			const lines = errorMessage.split('\n')
			const mainLine = lines.find((line) => line.includes('cannot proceed'))
			if (mainLine) {
				return mainLine.replace('ArchiMate import ', 'Import ').trim()
			}
			return t(
				'stackiq',
				'Required configuration is missing for ArchiMate import.',
			)
		},

		/**
		 * Extract missing configuration items from error message
		 *
		 * @param {string} errorMessage - Full error message
		 * @return {Array} Array of missing configuration items
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		getMissingConfigItems(errorMessage) {
			return missingConfigItems(errorMessage)
		},

		/**
		 * Load organization options from the API
		 *
		 * @async
		 * @return {Promise<void>}
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		async loadOrganizations() {
			try {
				await this.loadOrganizationOptions()
			} catch (error) {
				console.warn('Could not load organizations:', error.message)
			}
		},

		/**
		 * Replace the organization options with the organisations of the
		 * voorzieningen register, when it is configured and lists any.
		 *
		 * @async
		 * @return {Promise<void>}
		 * @throws {Error} When the config or the organisations cannot be loaded.
		 * @spec openspec/specs/fe-settings-ui/spec.md
		 */
		async loadOrganizationOptions() {
			const source = await organisationSource()
			if (!source) {
				console.debug(
					'Voorzieningen config not available, using default Generic option',
				)
				return
			}

			// Load organizations from OpenRegister.
			//
			// ⚠️ This used to request `_fields=id,naam` and then
			// `.filter(org => org.name || org.name)`. `naam` was DROPPED from the
			// organisatie schema when contact/organisation identity moved to the
			// Nextcloud addressbook — the schema is now a relationship record
			// (contactsUid / type / status / …) and its `objectNameField` is
			// `contactsUid`. So every row came back without a `naam`, the filter
			// discarded all of them, and `organizationOptions` stayed empty: the
			// Organization select offered nothing but the built-in "Generic"
			// placeholder and the whole per-organisation export was unreachable.
			//
			// Nothing errored — the fetch succeeded, the array was simply empty —
			// which is why this survived unnoticed. Found by the e2e suite the
			// first time it ran against a FRESH install carrying the current
			// register (an older instance still had the pre-migration table).
			//
			// Fixed by asking for whole objects and labelling by the object's own
			// name (`@self.name`, which OpenRegister derives from the schema's
			// configured objectNameField), with the legacy identity fields kept as
			// fallbacks so an instance that has not yet been re-imported still
			// renders its organisations.
			const options = await fetchOrganizationOptions(source)
			if (options) {
				this.organizationOptions = options
			}
		},
	},
}
</script>

<style scoped>
/* Operations Section Styles */
.operations-section {
	padding: 0;
}

/* File Upload Container */
.file-upload-container {
	margin-bottom: 2rem;
}

.file-input {
	position: absolute;
	width: 1px;
	height: 1px;
	padding: 0;
	margin: -1px;
	overflow: hidden;
	clip-path: inset(50%);
	white-space: nowrap;
	border: 0;
}

/* Import Section */
.import-section {
	margin-bottom: 0;
}

.import-button-section {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	margin-top: 1rem;
}

.import-progress__title {
	font-weight: 600;
}

.import-progress {
	margin-block: 1rem;
	max-width: 480px;
}

.import-results-section {
	margin-bottom: 1rem;
}

/* Export Section: the board's organisation row, under a rule. */
.export-section {
	padding-block: 1rem;
	border-top: 1px solid var(--color-border);
}

.export-controls {
	display: flex;
	flex-direction: column;
	gap: 1.5rem;
}

.control-group {
	display: flex;
	flex-direction: column;
	gap: 0.5rem;
}

.control-group--row {
	flex-direction: row;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px 12px;
}

.control-group label {
	font-weight: 500;
	font-size: 0.9rem;
	color: var(--color-main-text);
}

.checkbox-group {
	display: flex;
	flex-wrap: wrap;
	gap: 0.5rem 1.5rem;
}

/* Result Cards */
.result-card {
	margin: 1rem 0;
	padding: 1.5rem;
	background: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
}

.result-card h5 {
	margin: 0 0 1rem 0;
	font-size: 1rem;
	font-weight: 600;
	color: var(--color-main-text);
	border-bottom: 2px solid var(--color-primary);
	padding-bottom: 0.5rem;
}

/* Info Grid */
.info-grid {
	display: flex;
	flex-direction: column;
	gap: 0.75rem;
}

.info-item {
	display: flex;
	justify-content: space-between;
	align-items: center;
	padding: 0.5rem 0;
	border-bottom: 1px solid var(--color-border-dark);
}

.info-item:last-child {
	border-bottom: none;
}

.info-item .label {
	font-weight: 500;
	color: var(--color-text-maxcontrast);
	flex: 0 0 40%;
}

.info-item .value {
	font-weight: 600;
	color: var(--color-main-text);
	text-align: right;
}

/* Metrics Grid */
.metrics-grid {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
	gap: 1.5rem;
}

.metric-item {
	text-align: center;
	padding: 1rem;
	background: var(--color-background-hover);
	border-radius: var(--border-radius);
	border: 1px solid var(--color-border);
}

.metric-value {
	font-size: 1.5rem;
	font-weight: 700;
	color: var(--color-primary);
	margin-bottom: 0.5rem;
}

.metric-label {
	font-size: 0.875rem;
	font-weight: 500;
	color: var(--color-text-maxcontrast);
	text-transform: uppercase;
	letter-spacing: 0.5px;
}

/* Processing Breakdown */
.breakdown-list {
	display: flex;
	flex-direction: column;
	gap: 0.75rem;
}

.breakdown-item {
	display: flex;
	justify-content: space-between;
	align-items: center;
	padding: 1rem;
	background: var(--color-background-hover);
	border-radius: var(--border-radius);
	position: relative;
}

/* The edge stops where the corner curve starts: a straight bar, never one that bends into the radius. */
.breakdown-item::before {
	content: '';
	position: absolute;
	inset-inline-start: 0;
	inset-block: var(--border-radius);
	border-inline-start: 4px solid var(--color-primary);
	pointer-events: none;
}

.breakdown-label {
	font-weight: 500;
	color: var(--color-main-text);
	flex: 1;
}

.breakdown-value {
	font-weight: 600;
	color: var(--color-primary);
	margin-right: 1rem;
}

.breakdown-rate {
	font-size: 0.875rem;
	color: var(--color-text-maxcontrast);
	background: var(--color-background-dark);
	padding: 0.25rem 0.5rem;
	border-radius: 12px;
}

/* Summary Grid */
.omschrijving-grid {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
	gap: 1rem;
}

.omschrijving-item {
	display: flex;
	flex-direction: column;
	align-items: center;
	padding: 1.5rem 1rem;
	background: var(--color-main-background);
	border-radius: var(--border-radius);
	border: 2px solid transparent;
	transition: all 0.2s ease;
	/* The errors tile is a real <button>; neutralise the UA button chrome so
	   it renders identically to the sibling <div> tiles. */
	font: inherit;
	color: inherit;
	text-align: center;
	width: 100%;
}

button.omschrijving-item:disabled {
	cursor: default;
}

.omschrijving-item.created {
	border-color: var(--color-success);
	background: var(--color-success-light);
}

.omschrijving-item.updated {
	border-color: var(--color-warning);
	background: var(--color-warning-light);
}

.omschrijving-item.unchanged {
	border-color: var(--color-text-lighter);
	background: var(--color-background-hover);
}

.omschrijving-item.errors {
	border-color: var(--color-error);
	background: var(--color-error-light);
}

.omschrijving-number {
	font-size: 2rem;
	font-weight: 700;
	color: var(--color-main-text);
	margin-bottom: 0.5rem;
}

.omschrijving-label {
	font-size: 0.875rem;
	font-weight: 500;
	color: var(--color-text-maxcontrast);
	text-transform: uppercase;
	letter-spacing: 0.5px;
}

/* Error Display */
.error-results {
	margin-top: 1rem;
}

.error-header {
	display: flex;
	align-items: center;
	gap: 0.5rem;
	margin-bottom: 1rem;
	padding: 1rem;
}

.error-header h4 {
	margin: 0;
	font-size: 1.1rem;
	font-weight: 600;
	color: var(--color-error-text);
}

.error-details {
	padding: 1rem;
	flex: 1;
	min-width: 0;
}

.error-details p {
	margin: 0 0 1rem 0;
	color: var(--color-error-text);
}

.error-additional {
	margin-top: 1rem;
	padding: 1rem;
	background: var(--color-background-dark);
	border-radius: var(--border-radius);
	border: 1px solid var(--color-border);
}

.error-additional h5 {
	margin: 0 0 0.5rem 0;
	font-size: 0.875rem;
	font-weight: 600;
}

.error-additional pre {
	margin: 0;
	padding: 0.5rem;
	background: var(--color-background-hover);
	border-radius: var(--border-radius);
	font-size: 0.8rem;
	line-height: 1.4;
	overflow-x: auto;
	color: var(--color-text-maxcontrast);
}

/* Configuration Error Styles */
.configuration-error {
	margin-top: 1rem;
}

.configuration-error p {
	margin: 0 0 1rem 0;
	color: var(--color-error-text);
	font-size: 1rem;
}

.configuration-issues {
	margin-bottom: 1.5rem;
	padding: 1rem;
	background: var(--color-background-hover);
	border-radius: var(--border-radius);
	position: relative;
}

/* The edge stops where the corner curve starts: a straight bar, never one that bends into the radius. */
.configuration-issues::before {
	content: '';
	position: absolute;
	inset-inline-start: 0;
	inset-block: var(--border-radius);
	border-inline-start: 4px solid var(--color-warning);
	pointer-events: none;
}

.configuration-issues p {
	margin: 0 0 1rem 0;
	color: var(--color-main-text);
	font-weight: 500;
}

.missing-items {
	margin-top: 0.5rem;
}

.missing-items ul {
	margin: 0;
	padding-left: 1.5rem;
	list-style-type: none;
}

.missing-items li {
	position: relative;
	margin: 0.5rem 0;
	padding: 0.5rem 0.75rem;
	background: var(--color-main-background);
	border-radius: var(--border-radius);
	color: var(--color-main-text);
	font-family: var(
		--font-face,
		-apple-system,
		BlinkMacSystemFont,
		'Segoe UI',
		Roboto,
		Oxygen-Sans,
		Ubuntu,
		Cantarell,
		'Helvetica Neue',
		Arial,
		sans-serif
	);
	font-size: 0.875rem;
}

/* The edge stops where the corner curve starts: a straight bar, never one that bends into the radius. */
.missing-items li::after {
	content: '';
	position: absolute;
	inset-inline-start: 0;
	inset-block: var(--border-radius);
	border-inline-start: 3px solid var(--color-error);
	pointer-events: none;
}

.missing-items li::before {
	content: '✗';
	position: absolute;
	left: -0.5rem;
	top: 0.5rem;
	color: var(--color-error);
	font-weight: bold;
	font-size: 0.75rem;
	background: var(--color-main-background);
	width: 1rem;
	height: 1rem;
	display: flex;
	align-items: center;
	justify-content: center;
	border-radius: 50%;
	border: 1px solid var(--color-error);
}

.configuration-help {
	padding: 1.5rem;
	background: var(--color-primary-light);
	border-radius: var(--border-radius);
	border: 1px solid var(--color-primary-element-lighter);
}

.configuration-help h5 {
	margin: 0 0 1rem 0;
	font-size: 1rem;
	font-weight: 600;
	color: var(--color-primary-element-text);
	display: flex;
	align-items: center;
	gap: 0.5rem;
}

.configuration-help h5::before {
	content: '💡';
	font-size: 1.2rem;
}

.configuration-help ol {
	margin: 0;
	padding-left: 1.5rem;
	color: var(--color-main-text);
}

.configuration-help li {
	margin: 0.75rem 0;
	line-height: 1.5;
	font-size: 0.9rem;
}

.configuration-help strong {
	color: var(--color-primary-element-text);
	font-weight: 600;
}

/* Responsive Design */
@media (max-width: 768px) {
	.metrics-grid {
		grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
	}

	.omschrijving-grid {
		grid-template-columns: repeat(2, 1fr);
	}

	.breakdown-item {
		flex-direction: column;
		align-items: flex-start;
		gap: 0.5rem;
	}

	.breakdown-value {
		margin-right: 0;
	}

	.info-item {
		flex-direction: column;
		align-items: flex-start;
		gap: 0.25rem;
	}

	.info-item .label {
		flex: none;
	}

	.info-item .value {
		text-align: left;
	}

	/* Configuration Error Mobile Styles */
	.configuration-error {
		margin-top: 0.5rem;
	}

	.configuration-issues {
		margin-bottom: 1rem;
		padding: 0.75rem;
	}

	.configuration-help {
		padding: 1rem;
	}

	.configuration-help h5 {
		font-size: 0.9rem;
	}

	.configuration-help li {
		margin: 0.5rem 0;
		font-size: 0.85rem;
	}

	.missing-items li {
		font-size: 0.8rem;
		padding: 0.4rem 0.6rem;
	}

	.missing-items li::before {
		font-size: 0.7rem;
		width: 0.85rem;
		height: 0.85rem;
		top: 0.4rem;
	}
}

/* Clickable Error Tile Styles */
.omschrijving-item.clickable {
	cursor: pointer;
	transition:
		transform 0.2s ease,
		box-shadow 0.2s ease;
}

.omschrijving-item.clickable:hover {
	transform: translateY(-2px);
	box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
}

.click-hint {
	font-size: 0.75rem !important;
	color: var(--color-text-maxcontrast) !important;
	margin-top: 0.25rem;
	font-style: italic;
}

/* Error Details Modal Styles */
.error-details-modal {
	position: fixed;
	top: 0;
	left: 0;
	width: 100vw;
	height: 100vh;
	background: rgba(0, 0, 0, 0.5);
	z-index: 10000;
	display: flex;
	justify-content: center;
	align-items: flex-start;
	padding: 2rem;
	overflow-y: auto;
}

.error-details-content {
	background: var(--color-main-background);
	border-radius: var(--border-radius-large);
	box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
	width: 100%;
	max-width: 900px;
	max-height: 90vh;
	overflow-y: auto;
	margin-top: 2rem;
}

.error-details-header {
	display: flex;
	justify-content: space-between;
	align-items: center;
	padding: 1.5rem 2rem;
	border-bottom: 2px solid var(--color-border);
	background: var(--color-background-hover);
	border-radius: var(--border-radius-large) var(--border-radius-large) 0 0;
}

.error-details-header h5 {
	margin: 0;
	font-size: 1.2rem;
	font-weight: 600;
	color: var(--color-main-text);
	display: flex;
	align-items: center;
	gap: 0.5rem;
}

.error-details-header h5::before {
	content: '⚠️';
	font-size: 1.3rem;
}

/* Error Summary Styles */
.error-summary {
	padding: 1.5rem 2rem;
	background: var(--color-error-light);
	border-bottom: 1px solid var(--color-border);
}

.error-stats {
	display: flex;
	justify-content: center;
	gap: 3rem;
}

.stat-item {
	text-align: center;
}

.stat-number {
	display: block;
	font-size: 2rem;
	font-weight: 700;
	color: var(--color-error);
	margin-bottom: 0.25rem;
}

.stat-label {
	font-size: 0.875rem;
	font-weight: 500;
	color: var(--color-text-maxcontrast);
	text-transform: uppercase;
	letter-spacing: 0.5px;
}

/* Common Errors Section */
.common-errors-section {
	padding: 1.5rem 2rem;
	border-bottom: 1px solid var(--color-border);
}

.common-errors-section h6 {
	margin: 0 0 1rem 0;
	font-size: 1rem;
	font-weight: 600;
	color: var(--color-main-text);
	border-bottom: 2px solid var(--color-warning);
	padding-bottom: 0.5rem;
}

.common-errors-list {
	display: flex;
	flex-direction: column;
	gap: 1rem;
}

.common-error-item {
	display: flex;
	align-items: flex-start;
	gap: 1rem;
	padding: 1rem;
	background: var(--color-background-hover);
	border-radius: var(--border-radius);
	position: relative;
}

/* The edge stops where the corner curve starts: a straight bar, never one that bends into the radius. */
.common-error-item::before {
	content: '';
	position: absolute;
	inset-inline-start: 0;
	inset-block: var(--border-radius);
	border-inline-start: 4px solid var(--color-warning);
	pointer-events: none;
}

.error-type-badge {
	padding: 0.25rem 0.75rem;
	border-radius: 12px;
	font-size: 0.75rem;
	font-weight: 600;
	text-transform: uppercase;
	letter-spacing: 0.5px;
	white-space: nowrap;
	flex-shrink: 0;
}

.error-type-badge.small {
	padding: 0.2rem 0.5rem;
	font-size: 0.7rem;
}

/* Error type colors */
.error-type-badge.validation {
	background: var(--color-background-hover, #ffebee);
	color: var(--color-error-text, #c62828);
}

.error-type-badge.schema {
	background: var(--color-primary-element-light, #e3f2fd);
	color: var(--color-primary-element-light-text, #1565c0);
}

.error-type-badge.reference {
	background: var(--color-background-hover, #f3e5f5);
	color: var(--color-info-text, #7b1fa2);
}

.error-type-badge.property {
	background: var(--color-background-hover, #e8f5e8);
	color: var(--color-success-text, #2e7d32);
}

.error-type-badge.constraint {
	background: var(--color-background-hover, #fff3e0);
	color: var(--color-warning-text, #ef6c00);
}

.error-type-badge.relationship {
	background: var(--color-background-hover, #fce4ec);
	color: var(--color-error-text, #ad1457);
}

.error-type-badge.data_type {
	background: var(--color-background-hover, #e0f2f1);
	color: var(--color-success-text, #00695c);
}

.error-type-badge.encoding {
	background: var(--color-background-hover, #f1f8e9);
	color: var(--color-success-text, #558b2f);
}

.error-type-badge.general {
	background: var(--color-background-dark, #f5f5f5);
	color: var(--color-main-text, #424242);
}

.error-message {
	font-weight: 500;
	color: var(--color-main-text);
	margin-bottom: 0.5rem;
	overflow-wrap: break-word;
}

.error-meta {
	display: flex;
	flex-wrap: wrap;
	gap: 1rem;
	font-size: 0.875rem;
	color: var(--color-text-maxcontrast);
}

.error-count {
	font-weight: 600;
	color: var(--color-error);
}

.affected-sections {
	font-style: italic;
}

/* Errors by Section */
.errors-by-section {
	padding: 1.5rem 2rem;
}

.errors-by-section h6 {
	margin: 0 0 1rem 0;
	font-size: 1rem;
	font-weight: 600;
	color: var(--color-main-text);
	border-bottom: 2px solid var(--color-primary);
	padding-bottom: 0.5rem;
}

.section-errors-list {
	display: flex;
	flex-direction: column;
	gap: 1.5rem;
}

.section-error-group {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	overflow: hidden;
}

.section-header {
	display: flex;
	justify-content: space-between;
	align-items: center;
	padding: 1rem 1.5rem;
	background: var(--color-background-hover);
	border-bottom: 1px solid var(--color-border);
}

.section-header h6 {
	margin: 0;
	font-size: 0.9rem;
	font-weight: 600;
	color: var(--color-main-text);
}

.section-error-count {
	font-size: 0.875rem;
	font-weight: 500;
	color: var(--color-text-maxcontrast);
	padding: 0.25rem 0.5rem;
	background: var(--color-error-light);
	border-radius: 10px;
	border: 1px solid var(--color-error);
}

.section-error-details {
	padding: 1rem 1.5rem;
}

.error-group {
	margin-bottom: 1rem;
	padding: 1rem;
	background: var(--color-main-background);
	border-radius: var(--border-radius);
	border: 1px solid var(--color-border-dark);
}

.error-group:last-child {
	margin-bottom: 0;
}

.error-group-header {
	display: flex;
	justify-content: space-between;
	align-items: center;
	margin-bottom: 0.5rem;
}

.error-group-count {
	font-size: 0.875rem;
	font-weight: 600;
	color: var(--color-error);
	padding: 0.2rem 0.5rem;
	background: var(--color-error-light);
	border-radius: 8px;
}

.error-group-message {
	color: var(--color-main-text);
	margin-bottom: 0.5rem;
	font-size: 0.9rem;
	line-height: 1.4;
}

.error-examples {
	font-size: 0.8rem;
	color: var(--color-text-maxcontrast);
	margin-top: 0.5rem;
	padding: 0.5rem;
	background: var(--color-background-hover);
	border-radius: var(--border-radius);
}

.examples-label {
	font-weight: 600;
	margin-right: 0.5rem;
}

.examples-list {
	font-family: var(--font-face-monospace, monospace);
}

/* Responsive Design for Error Details */
@media (max-width: 768px) {
	.error-details-modal {
		padding: 1rem;
	}

	.error-details-header {
		padding: 1rem;
	}

	.error-summary,
	.common-errors-section,
	.errors-by-section {
		padding: 1rem;
	}

	.error-stats {
		gap: 2rem;
	}

	.stat-number {
		font-size: 1.5rem;
	}

	.common-error-item {
		flex-direction: column;
		align-items: flex-start;
		gap: 0.75rem;
	}

	.section-header {
		flex-direction: column;
		align-items: flex-start;
		gap: 0.5rem;
		padding: 0.75rem 1rem;
	}

	.error-group-header {
		flex-direction: column;
		align-items: flex-start;
		gap: 0.5rem;
	}

	.section-error-details {
		padding: 0.75rem 1rem;
	}

	.error-meta {
		flex-direction: column;
		gap: 0.25rem;
	}
}

/* WCAG 2.3.3 — the import summary tiles animate on
   hover purely for polish; a reduced-motion user gets the same end state
   without the movement. */
@media (prefers-reduced-motion: reduce) {
	.omschrijving-item,
	.omschrijving-item.clickable {
		transition: none;
	}
}
</style>
