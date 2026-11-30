# Tasks: admin-settings-tabs

- [x] 1.1 `StackiqSettings.vue` passes `look="board"`, `:tabs`, `tabsVariant="underline"`, `tabInFragment` and `lazyTabs` to `CnAdminSettingsShell` (`@conduction/nextcloud-vue` ^2.259.0 for `tabInFragment`); the default slot is the General tab.
- [x] 1.2 One tab component per further tab: `tabs/DataTab.vue`, `tabs/ExchangeTab.vue`, `tabs/AccessTab.vue`, each with its board's sections in the board's order. Verify: `tests/vitest/adminSettingsTabs.spec.js`.
- [x] 1.3 Links into the page name their tab: `lib/Settings/connections.json` (`#access`, `#exchange`, `#data`, `#exchange`) and the CMDB page's settings button (`#exchange`). Verify: `ConnectionsDeclarationTest::testEverySettingsLinkPointsAtATabThatHoldsItsSection`, `cmdbOverviewAndConceptWidget.spec.js`.
- [x] 1.4 The tab labels in `l10n/en.json`, `l10n/nl.json` and `l10n/nl.js` (Exchange: Uitwisseling, Access: Toegang).
- [x] 1.5 The e2e specs that open the admin page open the tab of the section they test (`#data`, `#exchange`, `#access`); `settings.spec.ts` checks the moved sections on their tab.
- [ ] 2.1 Live: Playwright on `/settings/admin/stackiq#exchange` (the strip, the fragment, Back), axe on every tab, the settings-floor speed check (settings page <= the Sharing page + 150 ms) and the pixel pass against SkInstellingenGegevens, SkInstellingenUitwisseling and SkBeheerToegang.
  - Speed check GREEN (30 Nov 2026, sandbox reference stack: nginx, php-fpm 8.3 + opcache, MariaDB, APCu, Redis; NC 34.0.6, OpenRegister main, nextcloud-vue 2.267.0; nextcloud-vue perf harness, 7 warm loads): `/settings/admin/stackiq` 642 ms vs the Sharing page 600 ms (+42 ms, limit +150), first useful content 404 ms (limit 570). Still open for this task: the pixel pass against the three boards.
- [ ] 2.2 Archive this change with its spec synced.
