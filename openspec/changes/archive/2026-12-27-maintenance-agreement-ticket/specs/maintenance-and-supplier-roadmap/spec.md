# Delta: maintenance-and-supplier-roadmap

## ADDED Requirements

### Requirement: REQ-MSR-009 A planned environment window has a ticket the client agrees on

A maintenance window on a client environment that is saved as planned SHALL get exactly one pipelinq request ticket for the window's client, waiting on the client, that names the window. The window SHALL link that ticket and read `awaiting`. When the client agrees on that ticket in the portal, the window SHALL read `agreed` with the moment, and with the person when the approval names one. A product window, a window without a client and a cancelled window SHALL get no ticket.

#### Scenario: A planned update has a ticket to agree on
@e2e exclude needs pipelinq and portaliq in one stack; unit tests MaintenanceAgreementServiceTest and MaintenanceAgreementListenerTest cover it
- **GIVEN** stackiq plans an update window for the environment `zuiddrecht.conduction.cloud` of Gemeente Zuiddrecht
- **WHEN** the window is saved
- **THEN** a pipelinq `clientRequests` ticket exists for that window, linked to the client, that the client's portal "agree" action can answer
- **AND** saving the window again opens no second ticket

#### Scenario: The client agrees
@e2e exclude needs pipelinq and portaliq in one stack; unit tests MaintenanceAgreementServiceTest and MaintenanceAgreementTicketTest cover it
- **GIVEN** that ticket
- **WHEN** Fatima chooses "agree" on the maintenance block in the portal
- **THEN** the ticket records the agreement with her name and time, and the maintenance window shows it as agreed
