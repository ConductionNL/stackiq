<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
  -
  - The confirmation before a federation peer is removed (board
  - SkSettingsExchange): the peer, and what happens. Own file per
  - ADR-012; the federation section removes the peer on `confirm`.
  -
  - @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/tasks.md#2-1
  -->
<template>
	<CnDialog
		:name="t('stackiq', 'Remove peer?')"
		size="small"
		data-testid="peer-remove-dialog"
		@closing="$emit('close')">
		<dl class="remove-peer-facts">
			<dt>{{ t('stackiq', 'Peer') }}</dt>
			<dd>{{ (peer.name ? peer.name + ' · ' : '') + peer.url }}</dd>
			<dt>{{ t('stackiq', 'Consequence') }}</dt>
			<dd>
				{{
					t(
						'stackiq',
						'Stackiq stops fetching from this peer. Objects already fetched from it stay in your catalogue, and your own announcement stays.',
					)
				}}
			</dd>
		</dl>
		<template #actions>
			<NcButton
				variant="secondary"
				data-testid="peer-remove-cancel"
				@click="$emit('close')">
				{{ t('stackiq', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="error"
				data-testid="peer-remove-confirm"
				@click="$emit('confirm')">
				{{ t('stackiq', 'Remove peer') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate } from '@nextcloud/l10n'
import { NcButton } from '@nextcloud/vue'
import { defineComponent } from 'vue'

/**
 * Confirmation before a federation peer is removed.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/tasks.md#2-1
 */
export default defineComponent({
	name: 'RemovePeerDialog',
	components: { NcButton, CnDialog },
	props: {
		/** The peer row: url, and name when the peer has one. */
		peer: {
			type: Object,
			required: true,
		},
	},

	emits: ['close', 'confirm'],
	methods: { t: translate },
})
</script>

<style scoped>
.remove-peer-facts {
	display: grid;
	grid-template-columns: max-content 1fr;
	gap: 8px 16px;
	margin: 0;
}

.remove-peer-facts dt {
	color: var(--color-text-maxcontrast);
}

.remove-peer-facts dd {
	margin: 0;
}
</style>
