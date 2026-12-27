<!--
  - SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
/** * ChangeOrganisatieStatusDialog.vue * Dialog for changing organisatie status with
confirmation * @category Components * @package stackiq * @author Ruben Linde *
@copyright 2024 * @license EUPL-1.2
https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12 * @version 1.0.0 *
@link https://github.com/ConductionNL/stackiq */

<script setup>
import { navigationStore, objectStore } from '../../store/store.js'
</script>

<template>
	<CnDialog
		v-if="navigationStore.dialog === 'changeOrganisatieStatus'"
		:name="
			navigationStore.dialogProperties?.dialogTitle
			|| t('stackiq', 'Change status')
		"
		size="normal"
		:canClose="false">
		<p v-if="success === null">
			{{ t('stackiq', 'Are you sure you want to change the status of') }}
			<b>{{ getOrganisatieName() }}</b> {{ t('stackiq', 'to') }}
			<b>{{ navigationStore.dialogProperties?.newStatus }}</b>?
			<br />
			<span
				v-if="navigationStore.dialogProperties?.action === 'activeren'"
				class="status-change-info">
				{{
					t(
						'stackiq',
						'This organisation will be activated and will be visible to users.',
					)
				}}
			</span>
			<span
				v-else-if="
					navigationStore.dialogProperties?.action === 'deactiveren'
				"
				class="status-change-info">
				{{
					t(
						'stackiq',
						'This organisation will be deactivated and will no longer be visible to users.',
					)
				}}
			</span>
		</p>

		<NcNoteCard v-if="success" type="success">
			<p>
				{{
					t('stackiq', 'Status successfully changed to {status}', {
						status: navigationStore.dialogProperties?.newStatus,
					})
				}}
			</p>
		</NcNoteCard>
		<NcNoteCard v-if="error" type="error">
			<p>{{ error }}</p>
		</NcNoteCard>

		<template #actions>
			<NcButton @click="closeDialog">
				<template #icon>
					<Cancel :size="20" />
				</template>
				{{
					success === null ? t('stackiq', 'Cancel') : t('stackiq', 'Close')
				}}
			</NcButton>
			<NcButton
				v-if="success === null"
				:disabled="loading"
				variant="primary"
				@click="changeStatus()">
				<template #icon>
					<NcLoadingIcon v-if="loading" :size="20" />
					<CheckCircle
						v-if="
							!loading
							&& navigationStore.dialogProperties?.action
								=== 'activeren'
						"
						:size="20" />
					<CloseCircle
						v-if="
							!loading
							&& navigationStore.dialogProperties?.action
								=== 'deactiveren'
						"
						:size="20" />
				</template>
				{{
					navigationStore.dialogProperties?.action === 'activeren'
						? t('stackiq', 'Activate')
						: t('stackiq', 'Deactivate')
				}}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { NcButton, NcLoadingIcon, NcNoteCard } from '@nextcloud/vue'
import Cancel from 'vue-material-design-icons/Cancel.vue'
import CheckCircle from 'vue-material-design-icons/CheckCircle.vue'
import CloseCircle from 'vue-material-design-icons/CloseCircle.vue'

export default {
	name: 'ChangeOrganisatieStatusDialog',
	components: {
		NcButton,
		CnDialog,
		NcLoadingIcon,
		NcNoteCard,
		Cancel,
		CheckCircle,
		CloseCircle,
	},

	data() {
		return {
			loading: false,
			success: null,
			error: null,
		}
	},

	methods: {
		/**
		 * Get the organisation name for display
		 *
		 * @return {string} The organisation name
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		getOrganisatieName() {
			const organisatie = objectStore.getActiveObject('organization')
			return (
				organisatie?.name
				|| organisatie?.name
				|| organisatie?.['@self']?.name
				|| this.t('stackiq', 'Unknown organisation')
			)
		},

		/**
		 * Close the dialog
		 *
		 * @return {void}
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		closeDialog() {
			this.success = null
			this.error = null
			this.loading = false
			navigationStore.setDialog(false)
		},

		/**
		 * Change the organisation status.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		async changeStatus() {
			this.loading = true
			this.error = null

			try {
				const { organisatie, newStatus } = this.statusChangeTarget()

				console.info('Changing organisation status:', {
					organisatieId: organisatie.id,
					currentStatus: organisatie.status,
					newStatus,
				})

				// Update only the status using PATCH.
				await objectStore.patchObject(
					{ type: 'organization', id: organisatie.id },
					{
						status: newStatus,
					},
				)

				this.success = true

				// Deactivation stores nothing: the organisation leaves a filtered view by itself.
				if (newStatus === 'Active') {
					this.announceActivation(organisatie)
				}

				// Auto-close after 2 seconds on success.
				setTimeout(() => {
					this.closeDialog()
				}, 2000)
			} catch (error) {
				console.error('Error changing organisation status:', error)
				this.error = this.statusChangeError(error)
			} finally {
				this.loading = false
			}
		},

		/**
		 * The message shown when a status change fails.
		 *
		 * @param {Error} error The error the change raised.
		 * @return {string} The error's own message, or a generic one.
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		statusChangeError(error) {
			return (
				error.message
				|| this.t('stackiq', 'An error occurred while changing the status')
			)
		},

		/**
		 * The active organisation and the status chosen in the dialog.
		 *
		 * @return {{organisatie: object, newStatus: string}} The organisation and its new status
		 * @throws {Error} When the organisation, its id or the new status is missing
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		statusChangeTarget() {
			const organisatie = objectStore.getActiveObject('organization')
			const newStatus = navigationStore.dialogProperties?.newStatus

			if (!organisatie || !organisatie.id || !newStatus) {
				throw new Error(
					this.t('stackiq', 'Organisation or new status is missing'),
				)
			}

			return { organisatie, newStatus }
		},

		/**
		 * Store the activated organisation in the transfer data, for search filtering.
		 *
		 * @param {object} organisatie The activated organisation
		 * @return {void}
		 * @spec openspec/specs/fe-organizations/spec.md
		 */
		announceActivation(organisatie) {
			navigationStore.setTransferData({
				action: 'organisationActivated',
				organisationName: organisatie.name || organisatie['@self']?.name,
				status: 'Active',
			})
		},
	},
}
</script>

<style scoped>
.status-change-info {
	font-size: 14px;
	color: var(--color-text-lighter);
	margin-top: 8px;
	display: block;
}
</style>
