## ADDED Requirements

### Requirement: The admin page is one shell with tabs (REQ-FE-311)

The admin page SHALL be one `CnAdminSettingsShell` with the board look and an underline tab strip General, Data, Exchange and Access (ids `general`, `data`, `exchange`, `access`). The open tab SHALL be in the address fragment, only the open tab SHALL be mounted, and the version card SHALL be on the first tab. Each tab SHALL hold the sections its board draws: Data the ArchiMate import and export, the end-of-life feed, organisation synchronisation and the CMDB import (board SkInstellingenGegevens); Exchange catalogue federation, the service desk exchange and the webhooks (board SkInstellingenUitwisseling); Access the roles and groups (each catalogue role, what it may do and the groups that grant it), registration and review moderation and the mail templates (board SkBeheerToegang); General the statistics, the general settings, the OpenRegister integration, the background jobs, the user group lists (generic, organisation admin and super user groups) and the mail transport (sending, types and testing). A link into the page SHALL name the tab that holds its section.

#### Scenario: A link opens the tab of its section
- GIVEN the service desk exchange sits on the Exchange tab
- WHEN an admin follows the CMDB page's settings button to `/settings/admin/stackiq#exchange`
- THEN the Exchange tab MUST be open, with the service desk exchange section mounted
- AND the sections of the other tabs MUST NOT be mounted

#### Scenario: Picking a tab puts it in the address
- GIVEN the admin page is open on General
- WHEN the admin picks Access
- THEN the address MUST end in `#access`
- AND Back MUST return to General
