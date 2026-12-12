<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
  -
  - Info modal for CollapsibleSection — the panel behind the (i) button in a
  - collapsible settings section header. Extracted from CollapsibleSection.vue
  - per ADR-004/ADR-012: a modal lives in its own file under src/modals/ and is
  - imported by its parent.
  -
  - Deliberately NOT shared with AlwaysVisibleSectionInfoModal. This variant
  - paints its own <h2> header and a Close button inside the modal body and
  - carries its own :deep() typography rules for slotted content; the
  - always-visible variant uses CnDialog's built-in title chrome and has no
  - footer. See the note in AlwaysVisibleSectionInfoModal.vue.
  -
  - Presentation only: the section owns the `info-content` / `info` slot API and
  - forwards the resolved content (including the empty-state fallback) into this
  - modal's default slot.
  -
  - @spec openspec/specs/fe-shell-navigation/spec.md
  -->

<template>
	<CnDialog :name="name + ' - Information'" @closing="$emit('close')">
		<div class="info-modal">
			<div class="modal-content">
				<slot />
			</div>
		</div>
		<template #actions>
			<NcButton @click="$emit('close')"> Close </NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { NcButton } from '@nextcloud/vue'

export default {
	name: 'CollapsibleSectionInfoModal',

	components: {
		NcButton,
		CnDialog,
	},

	props: {
		/**
		 * Section name — used to build the modal heading.
		 */
		name: {
			type: String,
			required: true,
		},
	},

	emits: ['close'],
}
</script>

<style scoped>
/* Info Modal Styles */
.info-modal {
	padding: 20px;
	max-width: 600px;
	max-height: 80vh;
	overflow-y: auto;
}

.modal-content {
	margin-bottom: 20px;
	line-height: 1.6;
}

.modal-content :deep(h3) {
	margin-top: 20px;
	margin-bottom: 12px;
	font-size: 16px;
	font-weight: 600;
}

.modal-content :deep(h4) {
	margin-top: 16px;
	margin-bottom: 8px;
	font-size: 14px;
	font-weight: 600;
}

.modal-content :deep(ul) {
	padding-left: 20px;
	margin-bottom: 16px;
}

.modal-content :deep(li) {
	margin-bottom: 4px;
}

.modal-content :deep(p) {
	margin-bottom: 12px;
}

.modal-content :deep(code) {
	background-color: var(--color-background-dark);
	padding: 2px 6px;
	border-radius: 4px;
	font-family: monospace;
	font-size: 13px;
}
</style>
