<!--
  - SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<CnDialog v-if="show" :name="modalTitle" size="normal" @closing="closeModal">
		<div class="organisation-modal">
			<form @submit.prevent="saveOrganisation">
				<div class="form-grid">
					<div class="form-row">
						<NcTextField
							v-model="formData.name"
							:label="t('stackiq', 'Name')"
							:placeholder="t('stackiq', 'Organisation name')"
							required />
					</div>

					<div class="form-row">
						<NcTextField
							v-model="formData.website"
							:label="t('stackiq', 'Website')"
							:placeholder="t('stackiq', 'https://example.com')" />
					</div>

					<div class="form-row">
						<NcSelect
							v-model="selectedType"
							:options="organisationTypes"
							:inputLabel="t('stackiq', 'Type')"
							:placeholder="t('stackiq', 'Select organisation type')"
							label="label"
							trackBy="value"
							:clearable="false"
							required
							@update:modelValue="handleTypeChange" />
						<p v-if="typeMissing" class="form-row__error" role="alert">
							{{ t('stackiq', 'Select an organisation type') }}
						</p>
					</div>

					<div class="form-row">
						<NcTextField
							v-model="formData.shortDescription"
							:label="t('stackiq', 'Short Description')"
							:placeholder="
								t('stackiq', 'Brief description of the organisation')
							" />
					</div>

					<div class="form-row">
						<NcTextField
							v-model="formData['e-mailadres']"
							:label="t('stackiq', 'Email')"
							:placeholder="t('stackiq', 'contact@example.com')"
							type="email" />
					</div>

					<div class="form-row">
						<NcTextField
							v-model="formData.telefoonnummer"
							:label="t('stackiq', 'Phone')"
							:placeholder="t('stackiq', '+31 20 123 4567')" />
					</div>

					<div class="form-row">
						<NcTextField
							v-model="formData.oin"
							:label="t('stackiq', 'OIN')"
							:placeholder="
								t('stackiq', 'Organisation Identification Number')
							" />
					</div>

					<div class="form-row">
						<NcTextField
							v-model="formData.cbs"
							:label="t('stackiq', 'CBS')"
							:placeholder="t('stackiq', 'CBS number')" />
					</div>
				</div>

				<!-- Success Message -->
				<div v-if="success" class="success-message">
					<CheckCircle :size="24" class="success-icon" />
					<p>{{ successMessage }}</p>
					<p class="auto-close-message">
						{{
							t(
								'stackiq',
								'This dialog will close automatically in {seconds} seconds...',
								{ seconds: countdown },
							)
						}}
					</p>
				</div>

				<div class="form-actions">
					<NcButton variant="secondary" @click="closeModal">
						{{ t('stackiq', 'Cancel') }}
					</NcButton>
					<NcButton
						v-if="!success"
						variant="primary"
						:disabled="loading || !isFormValid"
						type="submit">
						<template #icon>
							<NcLoadingIcon v-if="loading" :size="20" />
						</template>
						{{
							isEditMode
								? t('stackiq', 'Update Organisation')
								: t('stackiq', 'Create Organisation')
						}}
					</NcButton>
				</div>
			</form>
		</div>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { showError } from '@nextcloud/dialogs'
import { NcButton, NcLoadingIcon, NcSelect, NcTextField } from '@nextcloud/vue'
import CheckCircle from 'vue-material-design-icons/CheckCircle.vue'
import { navigationStore, objectStore } from '../store/store.js'
import {
	emptyOrganisationForm,
	organisationFormData,
	organisationTypeOptions,
} from './organisationForm.js'

export default {
	name: 'OrganisationModal',
	components: {
		CnDialog,
		NcTextField,
		NcSelect,
		NcButton,
		NcLoadingIcon,
		CheckCircle,
	},

	props: {
		show: {
			type: Boolean,
			default: false,
		},

		organisation: {
			type: Object,
			default: null,
		},

		mode: {
			type: String,
			default: 'create', // 'create', 'edit', 'copy'
		},
	},

	data() {
		return {
			formData: emptyOrganisationForm(),

			selectedType: null,
			loading: false,
			success: false,
			successMessage: '',
			countdown: 3,
			countdownInterval: null,
			organisationTypes: organisationTypeOptions(),
			typeChecked: false,
		}
	},

	computed: {
		isEditMode() {
			return this.mode === 'edit'
		},

		isCopyMode() {
			return this.mode === 'copy'
		},

		/**
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		modalTitle() {
			if (this.isEditMode) {
				return this.t('stackiq', 'Edit Organisation')
			} else if (this.isCopyMode) {
				return this.t('stackiq', 'Copy Organisation')
			}
			return this.t('stackiq', 'Create Organisation')
		},

		/**
		 * @return {boolean} Whether the form has a name and a type.
		 * @spec openspec/specs/fe-organizations/spec.md#requirement-an-organisation-is-registered-with-its-type
		 */
		isFormValid() {
			return this.formData.name.trim().length > 0 && Boolean(this.formData.type)
		},

		/**
		 * @return {boolean} Whether the type field shows its message.
		 * @spec openspec/specs/fe-organizations/spec.md#requirement-an-organisation-is-registered-with-its-type
		 */
		typeMissing() {
			// Shown once a save was tried, or once the name is filled in and the type is still empty
			return (this.typeChecked || this.formData.name.trim().length > 0) && !this.formData.type
		},
	},

	watch: {
		organisation: {
			/**
			 * @spec openspec/specs/fe-organizations/spec.md
			 */
			handler() {
				this.loadOrganisationData()
			},

			immediate: true,
		},

		show: {
			/**
			 * @param newVal
			 * @spec openspec/specs/fe-organizations/spec.md
			 */
			handler(newVal) {
				if (newVal) {
					this.resetForm()
					this.loadOrganisationData()
				}
			},

			immediate: true,
		},
	},

	/**
	 * @spec openspec/specs/fe-organizations/spec.md
	 */
	beforeUnmount() {
		// Clean up countdown interval
		if (this.countdownInterval) {
			clearInterval(this.countdownInterval)
		}
	},

	methods: {
		/**
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		resetForm() {
			this.typeChecked = false
			this.formData = emptyOrganisationForm()
			this.selectedType = null
			this.loading = false
			this.success = false
			this.successMessage = ''
			this.countdown = 3
			if (this.countdownInterval) {
				clearInterval(this.countdownInterval)
				this.countdownInterval = null
			}
		},

		/**
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		loadOrganisationData() {
			if (!this.organisation) return

			// Load organisation data into form
			this.formData = organisationFormData(this.organisation, this.isCopyMode)

			// Set selected type
			if (this.formData.type) {
				this.selectedType = this.organisationTypes.find(
					(type) => type.value === this.formData.type,
				)
			}
		},

		/**
		 * @param selectedOption
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		handleTypeChange(selectedOption) {
			console.info('Type changed:', selectedOption)
			this.formData.type = selectedOption ? selectedOption.value : ''
		},

		/**
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		closeModal() {
			this.$emit('close')
		},

		/**
		 * Get only the changed properties between original and current form data
		 *
		 * @return {object} Object containing only the changed properties
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		getChangedProperties() {
			if (!this.isEditMode) {
				// For create/copy mode, return all form data
				return this.formData
			}

			const changes = {}
			const originalData = this.organisation

			// Compare each form field with original data
			Object.keys(this.formData).forEach((key) => {
				const formValue = this.formData[key]
				const originalValue = originalData[key]

				// Handle different types of comparisons
				if (Array.isArray(formValue) && Array.isArray(originalValue)) {
					// Compare arrays (for deelnemers, contactpersonen, etc.)
					if (
						JSON.stringify(formValue) !== JSON.stringify(originalValue)
					) {
						changes[key] = formValue
					}
				} else if (formValue !== originalValue) {
					// Simple value comparison
					changes[key] = formValue
				}
			})

			console.info('Detected changes:', changes)
			return changes
		},

		/**
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		async saveOrganisation() {
			this.typeChecked = true
			if (!this.isFormValid) {
				showError(this.t('stackiq', 'Please fill in all required fields'))
				return
			}

			await this.runSave()
		},

		/**
		 * Save the organisation with the loading state on; show the outcome.
		 *
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		async runSave() {
			this.loading = true
			this.success = false

			try {
				if (await this.storeOrganisation()) {
					this.showSavedAndClose()
				}
			} catch (error) {
				this.reportSaveFailure(error)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Update the organisation in edit mode, otherwise create it.
		 *
		 * @return {Promise<boolean>} Whether anything was saved.
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		async storeOrganisation() {
			// Get schema configuration for organisatie
			const schemaConfig = objectStore.getSchemaConfig('organization')

			if (this.isEditMode) {
				return await this.updateOrganisation()
			}

			await this.createOrganisation(schemaConfig)
			return true
		},

		/**
		 * PATCH only the changed properties; with none, say so and close.
		 *
		 * @return {Promise<boolean>} Whether anything was saved.
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		async updateOrganisation() {
			// Get only the changed properties for PATCH request
			const changes = this.getChangedProperties()

			if (Object.keys(changes).length === 0) {
				this.confirmNothingToSave()
				return false
			}

			await this.patchOrganisation(changes)
			return true
		},

		/**
		 * PATCH the changed properties and signal the parent.
		 *
		 * @param {object} changes The changed properties.
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		async patchOrganisation(changes) {
			// Update existing organisation using PATCH - only send changed properties
			await objectStore.patchObject(
				{ type: 'organization', id: this.organisation.id },
				changes,
			)
			this.successMessage = this.t(
				'stackiq',
				'Organisation updated successfully',
			)

			// Signal that an organization was updated so parent can refresh with current filters.
			navigationStore.setTransferData({
				action: 'organisationUpdated',
				organisationId: this.organisation.id,
			})
		},

		/**
		 * Create a new organisation (both create and copy modes).
		 *
		 * @param {{register: string, schema: string}} schemaConfig The register and schema of organisations.
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		async createOrganisation(schemaConfig) {
			await objectStore.saveObject(this.formData, {
				register: schemaConfig.register,
				schema: schemaConfig.schema,
			})
			this.successMessage = this.t(
				'stackiq',
				'Organisation created successfully',
			)

			// Signal that a new organization was created so parent can refresh.
			navigationStore.setTransferData({
				action: 'organisationCreated',
			})
		},

		/**
		 * Show the success state, then count down from 3 seconds and close the modal.
		 *
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		showSavedAndClose() {
			// Show success state
			this.success = true

			// NOTE: We don't fetch here anymore. Instead, we use transferData to signal the parent component
			// (OrganisatieIndex) so it can refresh with the current search/filter parameters preserved.
			this.countdown = 3
			this.countdownInterval = setInterval(() => {
				this.countdown--
				if (this.countdown <= 0) {
					clearInterval(this.countdownInterval)
					this.closeModal()
				}
			}, 1000)
		},

		/**
		 * Log a failed save and show it.
		 *
		 * @param {Error} error The failure.
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		reportSaveFailure(error) {
			console.error('Error saving organisation:', error)
			showError(
				this.t('stackiq', 'Failed to save organisation: {error}', {
					error: error.message,
				}),
			)
		},

		/**
		 * Say there is nothing to save, then close the modal.
		 *
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		confirmNothingToSave() {
			// No changes detected
			this.successMessage = this.t('stackiq', 'No changes to save')
			this.success = true
			setTimeout(() => {
				this.closeModal()
			}, 1500)
		},
	},
}
</script>

<style scoped>
.organisation-modal {
	padding: 20px;
	max-width: 600px;
	margin: 0 auto;
}

.form-grid {
	display: grid;
	gap: 16px;
	margin-bottom: 20px;
}

.form-row {
	display: flex;
	flex-direction: column;
}

.form-actions {
	display: flex;
	justify-content: flex-end;
	gap: 8px;
	margin-top: 20px;
	padding-top: 16px;
	border-top: 1px solid var(--color-border);
}

.form-row :deep(.input-field__main-wrapper) {
	width: 100%;
}

.form-row :deep(.select__main-wrapper) {
	width: 100%;
}

.form-row__error {
	margin-top: 4px;
	color: var(--color-error);
}

/* Success Message Styles */
.success-message {
	display: flex;
	flex-direction: column;
	align-items: center;
	padding: 20px;
	margin: 20px 0;
	background: var(--color-success-light);
	border: 1px solid var(--color-success);
	border-radius: 8px;
	text-align: center;
}

.success-icon {
	color: var(--color-success);
	margin-bottom: 8px;
}

.success-message p {
	margin: 4px 0;
	color: var(--color-text-dark);
}

.auto-close-message {
	font-size: 12px;
	color: var(--color-text-lighter);
	font-style: italic;
}
</style>
