## ADDED Requirements

### Requirement: Every environment card says what is missing (REQ-ECA-001)

Every card stackiq contributes to the client's environment page MUST carry its own sentence, in Dutch and English, for an environment that has no rows of that card, and MUST NOT leave the card to the portal's generic empty sentence.

#### Scenario: No back-ups have been reported yet
@e2e exclude the sentence is rendered by portaliq's collection block; the contribution is covered in PortalContributionProviderTest
- **GIVEN** an environment of Gemeente Zuiddrecht with no back-up runs reported
- **WHEN** Sanne opens the environment page in English
- **THEN** the Back-ups card says "No back-ups have been reported yet."

#### Scenario: No maintenance is planned
@e2e exclude the sentence is rendered by portaliq's collection block; the contribution is covered in PortalContributionProviderTest
- **GIVEN** an environment with no maintenance window
- **WHEN** Sanne opens the environment page in Dutch
- **THEN** the maintenance card says "Er is geen onderhoud gepland."
