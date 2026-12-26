// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// App cell widgets, handed to CnAppRoot as `cellWidgets` and resolved by id
// from a manifest column's `widget`. The library's own widgets (badge,
// fkResolve, link, avatar, date) are handled before this registry, so an id
// here must not equal one of theirs.

import ContactNameCell from './components/cells/ContactNameCell.vue'
import ContractCostCell from './components/cells/ContractCostCell.vue'
import SharedUsageCell from './components/cells/SharedUsageCell.vue'
import SharedWithCell from './components/connections/SharedWithCell.vue'

export default {
	// The owner column of the usage list (landscape-usage-registration).
	contactName: ContactNameCell,
	// The annualised cost column of the Contracten list (contract-administration).
	contractCost: ContractCostCell,
	// The Shared column of the usage list (shared-usage-visible-to-participants).
	sharedUsage: SharedUsageCell,
	// The Shared with column of the connections list (shared-usage-visible-to-participants).
	sharedWith: SharedWithCell,
}
