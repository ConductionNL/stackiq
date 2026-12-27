## MODIFIED Requirements

### Requirement: The system SHALL expose ArchiMate import/export, round-trip and operation status via a facade (REQ-002)

`checkRoundTrip(filePath, mode)` compares a model file with the register in `before-import` or `against-imported` mode. `isOperationInProgress()` is not part of the facade.

#### Scenario: REQ-002 case 1
- WHEN `checkRoundTrip(filePath, mode)` is called with `before-import` or `against-imported`
- THEN it MUST report whether the model survives and refuse an unknown mode

Covered by `tests/Unit/Service/ArchiMateServiceRoundTripTest.php`.
