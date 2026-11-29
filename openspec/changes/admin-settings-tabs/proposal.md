---
kind: code
---

# The admin page is one shell with tabs

## Summary

Stackiq's admin page (`/settings/admin/stackiq`) stacks fourteen sections on one long page. The fleet rule admin-settings-tabs (hydra#797, ADR-004 Settings amended 29 Nov 2026) makes every Conduction admin page one `CnAdminSettingsShell` with tabs: the board look, an underline strip, the open tab in the address fragment, only the open tab mounted, the version card on the first tab. This change adopts it for stackiq (hydra admin-settings-tabs, table row 12).

## The tabs

The boards decide. SkInstellingenGegevens, SkInstellingenUitwisseling and SkBeheerToegang already draw the strip (Gegevens, Uitwisseling, Toegang). General comes first, because the fleet rule puts the version card on the first tab, and it holds the sections no board draws.

| id | Label (nl) | Sections |
|---|---|---|
| `general` | Algemeen | version card, Object statistics, General settings, OpenRegister integration, Background jobs |
| `data` | Gegevens | ArchiMate import and export, End-of-life feed, Organisation synchronisation, CMDB import (board SkInstellingenGegevens) |
| `exchange` | Uitwisseling | Catalogue federation, Service desk exchange, Webhooks (board SkInstellingenUitwisseling) |
| `access` | Toegang | Roles and groups, Registration moderation, Review moderation, Mail (board SkBeheerToegang) |

The ids are the fragment (`/settings/admin/stackiq#exchange`); they stay once shipped. Links into the page (the connections declaration `lib/Settings/connections.json`, the CMDB page's settings button) name the tab that holds their section, because a fragment that names no tab opens the first tab, where that section is not mounted.

## Not in this change

- The boards draw no Algemeen tab in the strip and show a section count beside each label; the strip here has Algemeen first, and every tab shows the number of sections it draws (the board look). A board PR adds Algemeen to the three boards' strip. The header follows the board: the app name as title, the path Beheerinstellingen / Stackiq / open tab under it, and the Documentation button.
- The board sections stackiq does not have yet (Standaarden in bulk bijwerken, Voorbeeldgegevens, Integraties, Toegangsreview) belong to their own changes.
- Replacing the app-local `AlwaysVisibleSection` with `CnSettingsSection` across the thirteen section components is its own change (hydra row 12, "Work"), so this one only moves sections between tabs.
