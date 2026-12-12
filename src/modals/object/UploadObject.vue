<!--
  - SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<script setup>
import { catalogStore, navigationStore, objectStore } from '../../store/store.js'
</script>

<template>
	<CnDialog :name="t('stackiq', 'Upload Object')" size="normal" :canClose="false">
		<NcNoteCard v-if="success" type="success">
			<p>{{ t('stackiq', 'Object successfully uploaded') }}</p>
		</NcNoteCard>
		<NcNoteCard v-if="error" type="error">
			<p>{{ error }}</p>
		</NcNoteCard>

		<template #actions>
			<NcButton
				v-if="registers?.value?.id && !schemas?.value?.id"
				:disabled="loading"
				@click="registers.value = null">
				<template #icon>
					<ArrowLeft :size="20" />
				</template>
				{{ t('stackiq', 'Back to Register') }}
			</NcButton>
			<NcButton
				v-if="registers.value?.id && schemas.value?.id"
				:disabled="loading"
				@click="schemas.value = null">
				<template #icon>
					<ArrowLeft :size="20" />
				</template>
				{{ t('stackiq', 'Back to Schema') }}
			</NcButton>
			<NcButton @click="closeModal">
				<template #icon>
					<Cancel :size="20" />
				</template>
				{{ success ? t('stackiq', 'Close') : t('stackiq', 'Cancel') }}
			</NcButton>
			<NcButton
				v-if="success === null"
				:disabled="
					!registers.value?.id
					|| !schemas.value?.id
					|| loading
					|| !validateJson(object)
				"
				variant="primary"
				@click="uploadObject()">
				<template #icon>
					<NcLoadingIcon v-if="loading" :size="20" />
					<Upload v-if="!loading" :size="20" />
				</template>
				{{ t('stackiq', 'Upload') }}
			</NcButton>
		</template>

		<div v-if="!success" class="formContainer">
			<div v-if="registers?.value?.id && success === null">
				<b>{{ t('stackiq', 'Register:') }}</b> {{ registers.value.label }}
				<NcButton @click="registers.value = null">
					{{ t('stackiq', 'Edit Register') }}
				</NcButton>
			</div>
			<div v-if="schemas.value?.id && success === null">
				<b>{{ t('stackiq', 'Schema:') }}</b> {{ schemas.value.label }}
				<NcButton @click="schemas.value = null">
					{{ t('stackiq', 'Edit Schema') }}
				</NcButton>
			</div>

			<!-- STAGE 1 -->
			<div v-if="!registers?.value?.id">
				<NcSelect
					v-bind="registers"
					v-model="registers.value"
					:inputLabel="t('stackiq', 'Register')"
					:loading="registersLoading"
					:disabled="loading" />
			</div>

			<!-- STAGE 2 -->
			<div v-if="registers?.value?.id && !schemas?.value?.id">
				<NcSelect
					v-bind="schemas"
					v-model="schemas.value"
					:inputLabel="t('stackiq', 'Schemas')"
					:loading="schemasLoading"
					:disabled="loading" />
			</div>

			<!-- STAGE 3 -->
			<div v-if="registers.value?.id && schemas.value?.id">
				<NcSelect
					v-bind="mappings"
					v-model="mappings.value"
					:inputLabel="t('stackiq', 'Mappings')"
					:loading="mappingsLoading"
					:disabled="loading || !mappings.options?.length" />

				<div :class="`codeMirrorContainer ${getTheme()}`">
					<p>{{ t('stackiq', 'Object') }}</p>
					<CodeMirror
						v-model="object"
						:basic="true"
						:dark="getTheme() === 'dark'"
						:lang="json()"
						:linter="jsonParseLinter()"
						:placeholder="t('stackiq', 'Enter your object here…')" />

					<NcButton class="prettifyButton" @click="prettifyJson">
						<template #icon>
							<AutoFix :size="20" />
						</template>
						{{ t('stackiq', 'Prettify') }}
					</NcButton>
				</div>
			</div>
		</div>
	</CnDialog>
</template>

<script>
import { json, jsonParseLinter } from '@codemirror/lang-json'
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import {
	NcButton,
	NcLoadingIcon,
	NcNoteCard,
	NcSelect,
} from '@nextcloud/vue'
import CodeMirror from 'vue-codemirror6'
import ArrowLeft from 'vue-material-design-icons/ArrowLeft.vue'
import AutoFix from 'vue-material-design-icons/AutoFix.vue'
import Cancel from 'vue-material-design-icons/Cancel.vue'
import Upload from 'vue-material-design-icons/Upload.vue'
import { getTheme } from '../../services/getTheme.js'

export default {
	name: 'UploadObject',
	components: {
		CnDialog,
		NcButton,
		NcLoadingIcon,
		NcNoteCard,
		NcSelect,
		// Icons
		Cancel,
		Upload,
	},

	data() {
		return {
			object: '{}',
			schemasLoading: false,
			schemas: {},
			registersLoading: false,
			registers: {},
			mappingsLoading: false,
			mappings: {},
			success: null,
			loading: false,
			error: false,
			hasUpdated: false,
		}
	},

	/**
	 * @spec openspec/specs/fe-object-modals/spec.md
	 */
	mounted() {
		this.initializeMappings()
		this.initializeSchemas()
		this.initializeRegisters()
	},

	methods: {
		/**
		 * @spec openspec/specs/fe-object-modals/spec.md
		 */
		initializeMappings() {
			this.mappingsLoading = true

			objectStore
				.getMappings()
				.then(({ data }) => {
					this.mappings = {
						multiple: false,
						closeOnSelect: true,
						options: data.map((mapping) => ({
							id: mapping.id,
							label: mapping.name,
						})),
						value: null,
					}
				})
				.finally(() => {
					this.mappingsLoading = false
				})
		},

		/**
		 * @spec openspec/specs/fe-object-modals/spec.md
		 */
		initializeSchemas() {
			this.schemasLoading = true

			catalogStore
				.refreshSchemaList()
				.then(() => {
					this.schemas = {
						multiple: false,
						closeOnSelect: true,
						options: catalogStore.schemaList.map((schema) => ({
							id: schema.id,
							label: schema.title,
						})),
						value: null,
					}
				})
				.finally(() => {
					this.schemasLoading = false
				})
		},

		/**
		 * @spec openspec/specs/fe-object-modals/spec.md
		 */
		initializeRegisters() {
			this.registersLoading = true

			catalogStore
				.refreshCatalogiList()
				.then(() => {
					this.registers = {
						multiple: false,
						closeOnSelect: true,
						options: catalogStore.catalogiList.map((catalogi) => ({
							id: catalogi.id,
							label: catalogi.title,
						})),
						value: null,
					}
				})
				.finally(() => {
					this.registersLoading = false
				})
		},

		/**
		 * @spec openspec/specs/fe-object-modals/spec.md
		 */
		closeModal() {
			navigationStore.setModal(false)
			this.success = null
			this.loading = false
			this.error = false
			this.hasUpdated = false
			this.object = {
				json: '{}',
				url: '',
			}
		},

		/**
		 * @spec openspec/specs/fe-object-modals/spec.md
		 */
		async uploadObject() {
			this.loading = true

			const newObject = {
				object: JSON.parse(this.object) || '',
				register: this.registers.value.id || '',
				schema: this.schemas.value.id || '',
				mapping: this.mappings?.value?.id || null,
				schemas: '',
			}

			objectStore
				.saveObject(newObject)
				.then(({ response }) => {
					this.success = response.ok
					this.error = false
					response.ok && setTimeout(this.closeModal, 2000)
				})
				.catch((error) => {
					this.success = false
					this.error =
						error.message
						|| t(
							'stackiq',
							'An error occurred while uploading the object',
						)
				})
				.finally(() => {
					this.loading = false
				})
		},

		/**
		 * @spec openspec/specs/fe-object-modals/spec.md
		 */
		prettifyJson() {
			this.object = JSON.stringify(JSON.parse(this.object), null, 2)
		},

		/**
		 * @param json
		 * @spec openspec/specs/fe-object-modals/spec.md
		 */
		validateJson(json) {
			try {
				JSON.parse(json)
				return true
			} catch (error) {
				return false
			}
		},
	},
}
</script>

<style scoped>
/*
    The classes to recognize dark and light mode from the :dark attribute on CodeMirror is:
    - dark: cm-editor ͼ1 ͼ3 ͼ4 ͼr
    - light: cm-editor ͼ1 ͼ2 ͼ4 ͼq
    specifically ͼr and ͼq are the ones that change

    String color is .ͼe
    Boolean color is .ͼc
    Null color is .ͼb
    Number color is .ͼd
*/

.codeMirrorContainer {
	margin-block-start: 6px;
}

.prettifyButton {
	margin-block-start: 10px;
}

.codeMirrorContainer :deep(.cm-content) {
	border-radius: 0 !important;
	border: none !important;
}

.codeMirrorContainer :deep(.cm-editor) {
	outline: none !important;
}
</style>

<style scoped src="./codeMirrorJsonTheme.css"></style>
