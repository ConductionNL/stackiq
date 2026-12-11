---
status: done
---

# aangeboden-gebruik-api Specification

## Purpose
Provides a REST API for offered-usage (gebruik) records, listing them scoped to the caller's role, as consumer (afnemer) or as participant, and exposing single records with their links (koppelingen). Lets the caller assign a usage to their active organisation or remove their consumer link, and publishes machine-readable API documentation for these endpoints.

@e2e exclude PHP aangeboden-gebruik (offered-usage) REST endpoints — HTTP contract; covered by Newman REST collections and PHPUnit controller tests.

## Requirements
### Requirement: The system SHALL list offered-usage records scoped to the caller's role (REQ-001)

The controller MUST expose role-scoped listings: `getGebruiksWhereAfnemer`, `getGebruiksWhereDeelnemers`, and `getKoppelingenGebruikByUuid` for the records of one application, module or organisation. The former civil-servant reads (`GET /api/aangeboden-gebruik/ambtenaar` and `/ambtenaar/{gebruikId}`) are removed: no client called them, and `getKoppelingenGebruikByUuid` already serves an `admin` or `ambtenaar` caller across organisations. Each MUST delegate to the matching `AangebodenGebruikService` method, which queries OpenRegister with the caller's active-organisation context and returns the usage records (and their koppelingen/links) as a JSON response.

#### Scenario: REQ-001 case 1
- WHEN `getGebruiksWhereAfnemer()` is called by an authenticated user
- THEN it MUST return the usage records where the active organisation is the afnemer

#### Scenario: REQ-001 case 2
- WHEN `getKoppelingenGebruikByUuid(uuid)` is called
- THEN it MUST return the koppelingen for that usage record

### Requirement: The system SHALL allow assigning and removing offered-usage for the caller's active organisation (REQ-002)

`setGebruikSelfToActiveOrg(gebruikId)` MUST attach the identified usage to the caller's active organisation; `deleteGebruikAsAfnemer(gebruikId)` MUST remove the caller's consumer link to that usage. Both delegate to the matching service method which performs the OpenRegister mutation and returns the result.

#### Scenario: REQ-002 case 1
- WHEN `setGebruikSelfToActiveOrg(id)` is called
- THEN the usage MUST be linked to the caller's active organisation

#### Scenario: REQ-002 case 2
- WHEN `deleteGebruikAsAfnemer(id)` is called
- THEN the caller's afnemer link to the usage MUST be removed

### Requirement: The system SHALL publish API documentation for the offered-usage endpoints (REQ-003)

`getApiDocumentation()` MUST return a machine-readable description of the offered-usage API surface.

#### Scenario: REQ-003 case 1
- WHEN `getApiDocumentation()` is called
- THEN it MUST return the offered-usage API documentation as a JSON response

