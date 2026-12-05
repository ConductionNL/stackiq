<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<NcButton
		variant="primary"
		:disabled="disabled"
		@click="$emit('click')">
		<template #icon>
			<NcLoadingIcon v-if="saving" :size="20" />
			<Save v-else :size="20" />
		</template>
		{{ text }}
	</NcButton>
</template>

<script>
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import { defineComponent } from 'vue'
import Save from 'vue-material-design-icons/ContentSave.vue'

/**
 * A settings section's Save button: primary, with a spinner while it saves.
 * One component, so a section can place it in its title row or its footer.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */
export default defineComponent({
	name: 'SectionSaveButton',

	components: {
		NcButton,
		NcLoadingIcon,
		Save,
	},

	props: {
		/** The button's label */
		text: {
			type: String,
			default: 'Save',
		},

		/** Shows the spinner instead of the save icon */
		saving: {
			type: Boolean,
			default: false,
		},

		/** Disables the button */
		disabled: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['click'],
})
</script>
