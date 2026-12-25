## ADDED Requirements

### Requirement: REQ-EPR-001 Staff order a new environment in stackiq

Stackiq SHALL let staff order a new environment with client, organisation slug, accept or production, apps with optional version pins, hostname, size and outgoing mail, and SHALL record the order as a provisioning request with status `requested`. It SHALL refuse an order whose hostname is already an environment.

#### Scenario: Noor orders an accept environment for Zuiddrecht
@e2e exclude spec first: no build yet, the build change adds the e2e test and drops this line
- **GIVEN** Noor is staff and Gemeente Zuiddrecht is a client
- **WHEN** she orders `zuiddrecht-accept.commonground.nu` with openregister and opencatalogi, size m
- **THEN** a provisioning request with status `requested` exists for Zuiddrecht

#### Scenario: A taken hostname is refused
@e2e exclude spec first: an API-level refusal; covered in ProvisioningRequestServiceTest
- **GIVEN** `zuiddrecht.conduction.cloud` is already an environment
- **WHEN** an order for that hostname is submitted
- **THEN** it is refused with 422 and nothing is written

### Requirement: REQ-EPR-002 The portal writes the tenant file, stackiq never does

Stackiq SHALL send the order to platform.commonground.nu through an integriq source with a machine login and SHALL NOT hold a GitHub credential or write to Nextcloud-base. When the portal answers with a pull request, the request SHALL move to `pr-open` with the PR number.

#### Scenario: The portal opens the PR
@e2e exclude spec first: machine-to-machine flow; covered by the flow template test and a live run recorded in the PR
- **GIVEN** a request in `requested`
- **WHEN** the portal answers with PR 812
- **THEN** the request is `pr-open` and shows PR 812

### Requirement: REQ-EPR-003 Readiness comes from the PR, Argo and the status probe

Stackiq SHALL move a request to `approved` when its PR is merged, to `syncing` while Argo is not Healthy and Synced, to `ready` when Argo is Healthy and Synced and `status.php` answers installed, and to `failed` when the PR closes unmerged, Argo stays Degraded for 30 minutes or ready does not come within 2 hours.

#### Scenario: The environment becomes ready
@e2e exclude spec first: server-side status flow; covered in ProvisioningStatusTest
- **GIVEN** a request in `syncing` for `zuiddrecht-accept.commonground.nu`
- **WHEN** Argo reports Healthy and Synced and the probe reads installed true
- **THEN** the request is `ready` and the environment is recorded as `active`

#### Scenario: A closed PR fails the request
@e2e exclude spec first: server-side status flow; covered in ProvisioningStatusTest
- **GIVEN** a request in `pr-open`
- **WHEN** its PR is closed without merging
- **THEN** the request is `failed` with the reason "pull request closed"

### Requirement: REQ-EPR-004 The client gets a named administrator, the platform admin stays with us

When a request is `ready`, the portal SHALL create a named administrator for the order's client contact with a random password and SHALL never reveal the platform `admin` password. Stackiq SHALL show the named administrator's username on the environment, never a password.

#### Scenario: Fatima's administrator exists after ready
@e2e exclude spec first: created on the new environment by the portal; covered by a live run recorded in the PR
- **GIVEN** the Zuiddrecht accept request became `ready` and the contact is Fatima el Idrissi
- **WHEN** the portal finishes
- **THEN** the environment shows administrator `fatima.elidrissi`
- **AND** no password is shown in stackiq

### Requirement: REQ-EPR-005 The login goes to keepiq and customer service hands it over

Stackiq SHALL create a keepiq secret request for the new environment's login with the order, SHALL pass its fill address to the portal, and SHALL give customer service a task to hand the login over when the request is filled.

#### Scenario: Customer service gets the handover task
@e2e exclude spec first: no build yet, the build change adds the e2e test and drops this line
- **GIVEN** the portal filled the keepiq request for `zuiddrecht-accept.commonground.nu`
- **WHEN** Noor of customer service opens her tasks
- **THEN** she sees "Geef de eerste beheerderslogin van zuiddrecht-accept.commonground.nu aan Fatima el Idrissi"
