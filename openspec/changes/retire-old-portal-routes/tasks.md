# Tasks: retire the old portal routes

- [x] 1. List the exact routes and actions behind K1, K2 and S6 and check that no fleet app or page still calls them.
  Done in stackiq#2604 (727773a3): K1 `PUT /api/aanbod/{uuid}/accept`, `DELETE /api/aanbod/{uuid}/deny`; K2 `GET /api/aangeboden-gebruik/afnemer`, `/deelnemers`, `PUT /api/aangeboden-gebruik/{gebruikId}/set-self`, `DELETE /api/aangeboden-gebruik/{gebruikId}/deny`; S6 `GET /api/aanbod`, `GET /api/koppelingen-gebruik/{uuid}`, `GET /api/aangeboden-gebruik/docs`, bare `GET /api/gebruik`. Its fleet code search found no caller (portaliq, frontend, other apps).
- [x] 2. Remove K1 and S6 with their tests; update `openapi.json`.
  Done in stackiq#2604. Checked on development 29953b4 (12 Dec): none of the routes is in `appinfo/routes.php` or `openapi.json`, `AanbodController` and `AangebodenGebruikController` are gone, `RetiredSpaLeftoversTest` 16/16 green.
- [ ] 3. Remove K2 once Ruben confirms the participant direction is no longer a flow (see the proposal).
  K2 was already removed in stackiq#2604, before the coordinator's 12 Dec 11:11Z decision to keep it. No fleet code calls it (the SPA that did is retired), so it is left removed; if Ruben wants the participant direction kept, revert the K2 part of #2604 (routes, `AangebodenGebruikController` actions, openapi paths). RUBEN: tick when he confirms, or revert.
