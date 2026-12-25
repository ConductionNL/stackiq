# Design: environment maintenance windows

## Decisions

### D1. Extend `maintenanceWindow`, do not add a second schema

A window with `environment` set is an environment window; without it, it is a product window as today. `module` becomes optional when `environment` is set. New fields: `environment`, `client` (stamped from the environment), `release` (text, "2026.12"), `changes[]` (`{target: "nextcloud" | appId, fromVersion, toVersion}`), `downtimeMinutes`, `runbookUrl`, `testedOnTestEnvironmentAt`, `agreement` (`not-asked`, `awaiting`, `agreed`, `move-requested`), `agreedBy`, `agreedAt`, `ticket` (pipelinq ticket uuid). Status keeps `planned`, `in progress`, `completed`, `cancelled`.

### D2. Product-window notifications do not fire for environment windows

REQ-MSR-003 notifies the owners of every usage of a product. An environment window belongs to one client and is shown in that client's portal. The recipient resolver SHALL skip windows with `environment` set. Clients are told by the portal and by the ticket, staff by launchpad.

### D3. The client's answer is a ticket, the window records it

Portaliq opens or answers a pipelinq ticket (REQ-CES-007). The window stores the ticket reference and the agreement state. Moving the date stays a staff action. Rejected: a portal write to the window. It would give the client a write path into the operator's plan and a second audit trail.

### D4. A release plan is a count over windows

"12 van 31, release 2026.12" is the number of active non-self-hosted environments with a window of that release in `planned`, `in progress` or `completed`, against all active non-self-hosted environments. No separate release object. Staff can create the windows of a release for a selection of environments in one action.

### D5. Completion writes the version change into the log

Setting a window to `completed` writes a `maintenance-completed` event. The new versions themselves arrive with the next inventory report, which writes `app-updated` and `nextcloud-updated` events (`client-environment-installation` REQ-CEI-003). The window does not overwrite the inventory.

## Open questions

- **Q9.** Should stackiq listen to pipelinq ticket answers (agree, move) and set `agreement` itself, or does staff record it? A listener needs a pipelinq event with a stable ticket type for "update agreement".
  - Decided 13 Dec 2026 (coordinator, delegated): staff record it on the window; stackiq fills `agreedAt` when it is set to agreed without a date. No listener: pipelinq has no stable ticket type for it, and a listener would let a ticket answer write into the operator's plan (D3). Reversible once such an event exists.
- **Q10.** CES Q3 named planninq as a candidate planner. Ruben's decision puts the plan in stackiq. Should staff's installation slots ("Installatie Dossiq bij Zuiddrecht, 14:00 tot 16:00" on LpToday) also become a calendar event, or does launchpad read them from stackiq only?
