<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<!-- Tab Toegang (board SkBeheerToegang): who may do what, and what waits for a moderator. -->
	<div class="stackiq-settings-tab" data-testid="stackiq-settings-tab-access">
		<UserGroupsConfiguration />

		<!-- Registration moderation queue -->
		<ModerationQueue />

		<!-- Review moderation queue (stackiq#375): the same ModerationQueue.vue
		     component, parameterised for the review type, per the catalog-ratings
		     spec's "reuse the pattern, don't invent a second mechanism". -->
		<ModerationQueue
			type="software-review"
			entityLabel="review"
			:name="t('stackiq', 'Review moderation')"
			:description="
				t(
					'stackiq',
					'Review pending ratings and testimonials. Approving a review publishes it; rejecting leaves it hidden.',
				)
			"
			:loadingText="t('stackiq', 'Loading pending reviews…')"
			:emptyDescription="
				t('stackiq', 'There are no pending reviews right now.')
			" />

		<EmailConfiguration />
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { defineComponent } from 'vue'
import EmailConfiguration from '../sections/EmailConfiguration.vue'
import ModerationQueue from '../sections/ModerationQueue.vue'
import UserGroupsConfiguration from '../sections/UserGroupsConfiguration.vue'

/**
 * The admin page's Access tab: roles and groups, registration and review
 * moderation, and the mail templates, in the board's order.
 *
 * @spec openspec/changes/admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */
export default defineComponent({
	name: 'AccessTab',
	/**
	 * The number of sections this tab holds, shown beside its label in the strip.
	 *
	 * @spec openspec/changes/admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
	 */
	sectionCount: 4,
	components: {
		EmailConfiguration,
		ModerationQueue,
		UserGroupsConfiguration,
	},

	methods: {
		t,
	},
})
</script>
