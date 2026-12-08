<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
  -
  - Submit-a-review modal (stackiq#375). Own file per ADR-012
  - (modals live in their own component). Collects a title, a 1-10 rating,
  - and a testimonial, then POSTs to /api/reviews. The author is NEVER sent
  - by this form — ReviewController/ReviewService always derive it from the
  - authenticated session server-side, so there is deliberately no "your
  - name" field here.
  -
  - @spec openspec/specs/catalog-ratings/spec.md#requirement-the-submitting-users-identity-must-be-bound-server-side-and-must-not-be-accepted-from-client-input
  -->

<template>
	<CnDialog
		v-if="show"
		:name="t('stackiq', 'Write a review')"
		size="small"
		@closing="closeModal">
		<div class="submit-review-modal">
			<p class="modal-description">
				{{
					t(
						'stackiq',
						'Your review will be visible to other municipalities once an administrator approves it.',
					)
				}}
			</p>

			<form class="review-form" @submit.prevent="submitReview">
				<div class="form-row">
					<NcTextField
						v-model="formData.name"
						:label="t('stackiq', 'Title')"
						:placeholder="
							t('stackiq', 'Summarise your experience in a few words')
						"
						required />
				</div>

				<div class="form-row">
					<NcSelect
						v-model="selectedRating"
						:options="ratingOptions"
						:inputLabel="t('stackiq', 'Rating (1-10)')"
						:placeholder="t('stackiq', 'Select a rating')"
						label="label"
						trackBy="value"
						:reduce="(option) => option.value"
						:clearable="false" />
				</div>

				<div class="form-row">
					<NcTextArea
						v-model="formData.longDescription"
						:label="t('stackiq', 'Testimonial')"
						:placeholder="
							t(
								'stackiq',
								'What was your experience with this software?',
							)
						" />
				</div>

				<NcNoteCard v-if="error" type="error">
					{{ error }}
				</NcNoteCard>

				<div class="dialog-actions">
					<NcButton variant="secondary" @click="closeModal">
						{{ t('stackiq', 'Cancel') }}
					</NcButton>
					<NcButton
						variant="primary"
						:disabled="loading || !isFormValid"
						type="submit">
						<template #icon>
							<NcLoadingIcon v-if="loading" :size="20" />
						</template>
						{{ t('stackiq', 'Submit review') }}
					</NcButton>
				</div>
			</form>
		</div>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import {
	NcButton,
	NcLoadingIcon,
	NcNoteCard,
	NcSelect,
	NcTextArea,
	NcTextField,
} from '@nextcloud/vue'
import { apiRequest } from '../utils/adminApi.js'
import {
	buildReviewSubmission,
	isReviewFormValid,
	ratingOptions,
} from '../utils/reviewForm.js'

/**
 * Submit-a-review modal for a module or dienst detail page.
 *
 * @spec openspec/specs/catalog-ratings/spec.md
 */
export default {
	name: 'SubmitReviewModal',

	components: {
		CnDialog,
		NcButton,
		NcTextField,
		NcTextArea,
		NcSelect,
		NcLoadingIcon,
		NcNoteCard,
	},

	props: {
		show: {
			type: Boolean,
			default: false,
		},

		/** 'module' or 'catalogService' — the type of the object being reviewed. */
		subjectType: {
			type: String,
			required: true,
		},

		/** The uuid of the module/dienst being reviewed. */
		subjectId: {
			type: String,
			required: true,
		},
	},

	emits: ['close', 'review-submitted'],

	data() {
		return {
			loading: false,
			error: '',
			selectedRating: 8,
			formData: {
				name: '',
				longDescription: '',
			},
		}
	},

	computed: {
		/**
		 * @return {Array<{label:string, value:number}>} 1-10 rating options.
		 * @spec openspec/specs/catalog-ratings/spec.md
		 */
		ratingOptions() {
			return ratingOptions()
		},

		/**
		 * @return {boolean} Whether the form is ready to submit.
		 * @spec openspec/specs/catalog-ratings/spec.md
		 */
		isFormValid() {
			return isReviewFormValid(this.formData.name, this.selectedRating)
		},
	},

	methods: {
		t,

		/**
		 * Close the modal and reset its state.
		 *
		 * @return {void}
		 * @spec openspec/specs/catalog-ratings/spec.md
		 */
		closeModal() {
			this.resetForm()
			this.$emit('close')
		},

		/**
		 * Reset the form back to its initial state.
		 *
		 * @return {void}
		 * @spec openspec/specs/catalog-ratings/spec.md
		 */
		resetForm() {
			this.formData = { name: '', longDescription: '' }
			this.selectedRating = 8
			this.error = ''
		},

		/**
		 * Submit the review. Note: `auteur` is intentionally never included
		 * in this payload — the server always derives it from the
		 * authenticated session and ignores any client-supplied value.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/catalog-ratings/spec.md#requirement-the-submitting-users-identity-must-be-bound-server-side-and-must-not-be-accepted-from-client-input
		 */
		async submitReview() {
			if (!this.isFormValid) {
				return
			}
			await this.sendReview()
		},

		/**
		 * Send the review in the form, with the loading flag up meanwhile.
		 *
		 * @return {Promise<void>}
		 */
		async sendReview() {
			this.loading = true
			this.error = ''
			try {
				const body = this.reviewSubmission()
				await apiRequest('reviews', { method: 'POST', body })
				this.confirmSubmitted()
			} catch (submitError) {
				this.failSubmit(submitError)
			} finally {
				this.loading = false
			}
		},

		/**
		 * The request body for the review in the form.
		 *
		 * @return {object} The review submission.
		 */
		reviewSubmission() {
			return buildReviewSubmission(
				this.formData.name,
				this.selectedRating,
				this.formData.longDescription,
				this.subjectType,
				this.subjectId,
			)
		},

		/**
		 * Thank the reviewer, tell the parent and close.
		 *
		 * @return {void}
		 * @spec openspec/specs/catalog-ratings/spec.md
		 */
		confirmSubmitted() {
			showSuccess(
				t('stackiq', 'Thank you. Your review was submitted for moderation'),
			)
			this.$emit('review-submitted')
			this.closeModal()
		},

		/**
		 * Show why the review could not be submitted.
		 *
		 * @param {Error} submitError What went wrong.
		 * @return {void}
		 */
		failSubmit(submitError) {
			this.error = submitError.message
			showError(
				t('stackiq', 'Could not submit your review')
					+ ': '
					+ submitError.message,
			)
		},
	},
}
</script>

<style scoped>
.submit-review-modal {
	padding: 0 20px 20px;
}

.modal-description {
	color: var(--color-text-maxcontrast);
	margin-bottom: 16px;
}

.form-row {
	margin-bottom: 16px;
}

.dialog-actions {
	display: flex;
	justify-content: flex-end;
	gap: 8px;
	margin-top: 16px;
}
</style>
