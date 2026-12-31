## MODIFIED Requirements

### Requirement: REQ-SCNC-004 — The system SHALL remove the top-level Organisations and Contacts navigation while keeping their pages routable

The system SHALL remove the `Organisaties` and `Contactpersonen` entries from
the primary `menu[]`, in the merged manifest (`src/manifest.json`, the
`src/manifest.d/` fragments and `src/menu-layout.json`), and SHALL keep the
`Organisaties`, `Contactpersonen`, and `ContactpersoonDetail` `pages[]` routable
for deep links, relabelled as catalog relationship views administered from the
Settings area and in product/organisation context. Pages that hung under Organisations SHALL stay reachable: Access
review and the confirmation pages under Reports & Compliance, Synchronisation in
the settings foldout. The getting-started tour SHALL open organisations from the
dashboard's Organisations tile.

#### Scenario: Identity browsing is no longer top-level nav
<!-- @e2e exclude covered by tests/vitest/organisationsLeaveTheMenu.spec.js (vitest) — the test builds the menu the way src/main.js does and asserts no Organisaties or Contactpersonen entry at any level; the menu is configuration, so the merged manifest is the subject, not a browser session -->
- **GIVEN** the stackiq primary navigation
- **WHEN** the change is applied
- **THEN** the `Organisaties` (order 20) and `Contactpersonen` (order 30) menu entries are absent from the primary `menu[]`

#### Scenario: Pages that hung under Organisations stay reachable
<!-- @e2e exclude covered by tests/vitest/organisationsLeaveTheMenu.spec.js, tests/vitest/accessReviewView.spec.js and tests/vitest/ownerAttestation.spec.js (vitest) — the tests assert AccessReview, MyAttestations and AttestationRounds are children of ReportsCompliance and SyncStatusMenu sits in the settings section -->
- **GIVEN** the merged menu
- **WHEN** the change is applied
- **THEN** Access review, My confirmation requests and Confirmation rounds are children of Reports & Compliance
- **AND** Synchronisation is in the settings foldout

#### Scenario: Existing routes still resolve
- **GIVEN** a deep link to `/organisaties`, `/contactpersonen`, or `/contactpersonen/:id`
- **WHEN** the link is opened after the change
- **THEN** the corresponding page still resolves (route preserved in `pages[]`)
- **AND** the `Contactpersonen` index columns show relationship fields (`contactsUid`, `functie`, `rollen`, `organisatie`) rather than identity columns
