---
kind: code
depends_on: []
---

# Retire the old portal routes

## Summary

`portal-actions-and-sign-in` brought the supplier's answer to claimed usage and the contact sign-in
to Portaliq, which replaces the old tilburg-woo-ui single-page app. The routes that app used are
left behind: the old claim routes (cleanup items K1 and K2) and the anonymous reads (cleanup item S6).
This change removes them once nothing calls them.

## What changes

- Remove the old single-page-app claim routes K1 and K2 and their controller actions.
- Remove the anonymous reads S6; Portaliq reads through the declared contribution instead.
- Update `openapi.json` and the route tests.

## Open decision

K2 is the participant taking over (`set-self`) or deleting (`deny`) a usage a supplier registered on
its behalf. No board draws that direction, so `portal-actions-and-sign-in` built no portal action for
it. Decision for Ruben: confirm that supplier-registered usage on behalf of a participant is no longer
a flow. Until then K2 stays.
