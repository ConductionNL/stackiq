<?php

/**
 * Stackiq Portal Contribution Provider
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Stackiq's contribution to the shared Portaliq external portal (hydra
 * ADR-046 + contract v2.1). Portaliq — the ONE shared portal for people WITHOUT
 * Nextcloud accounts — discovers this class by convention FQCN
 * (`OCA\{Namespace}\Portal\PortalContributionProvider`) and duck-types it via
 * method_exists(), never instanceof. This class is therefore deliberately
 * PLAIN: no portaliq imports, no `implements` clause, no info.xml dependency, no
 * constructor dependencies. Without portaliq installed it is inert and Software
 * Catalog behaves exactly as before.
 *
 * It declares — for the `vendor-org` (software supplier / organisatie.type
 * "Supplier") and `participant-org` (municipality / "Municipality",
 * "Collaboration", "Community") audiences — the OpenRegister collections a portal
 * subject may READ, each scoped by the subject's organisatie UUID (claim
 * `organisationId`). Some collections reach that organisatie UUID through a
 * single `via` one-hop join (contract → dienst/gebruik, compliancy → module)
 * because the schema carries no direct organisatie reference; see
 * openspec/changes/portal-contribution/design.md. The create-actions (dienst
 * self-registration, moduleVersie updates) are deferred and documented in that
 * design. The one write is the supplier's answer to a claimed usage: two
 * endpoint row actions on `vendorGebruik` that portaliq forwards to
 * PortalClaimedUsageController with its signed subject assertion.
 *
 * @category Portal
 * @package  OCA\Stackiq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Portal;

use OCA\Stackiq\Kernel\Contracts\PublicCatalogueRecordsInterface;

/**
 * Declares what an external portal subject may see in Stackiq.
 *
 * The contribution is a declarative manifest (pure data — no I/O, no
 * callbacks). All subject identity (subjectRef, audience, organisation, trust)
 * is derived server-side by portaliq's auth edge and MUST never be trusted from
 * the client (ADR-005). Scoping uses the subject's organisatie UUID (claim
 * `organisationId`) — never a Nextcloud user id, because portal subjects have
 * no Nextcloud account by premise (ADR-046 amendment A4).
 *
 * `scopeClaim`, `via`, `minTrust` and `fields` are contract-v2.1 fields:
 * portaliq's reader currently scopes on `scopeField` alone, so `via` collections
 * fail CLOSED (empty) until portaliq lands one-hop joins — exactly the
 * forward-contract pattern pipelinq already ships. Field whitelists drop
 * staff-only columns (`gebruik.interneAantekening`, `contract.opmerkingen`) and
 * the counterparty organisation's contactpersoon so a portal read never leaks
 * another organisation's data.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
class PortalContributionProvider {
	/**
	 * The OpenRegister register slug every collection below lives in.
	 *
	 * @var string
	 */
	private const REGISTER = 'stackiq';

	/**
	 * The claim carrying the subject's organisatie UUID used to scope reads.
	 *
	 * @var string
	 */
	private const ORG_CLAIM = 'organisationId';

	/**
	 * The claim carrying the pipelinq client id of a client's portal account.
	 *
	 * @var string
	 */
	private const CLIENT_CLAIM = 'pipelinq.clientId';

	/**
	 * The client's environment list: its rows open on the `environment` page.
	 *
	 * @var string
	 */
	private const CLIENT_ENVIRONMENTS = 'clientEnvironments';

	/**
	 * Read collections of the `client` audience (environment-status-feed REQ-ESF-005):
	 * a client reads its own environments and their checks, availability, back-ups,
	 * maintenance windows and events. Every row stores `client`, so each collection
	 * scopes on it directly; without the claim the portal reads nothing. Environments
	 * that are planned or retired are left out; a planned environment has no client.
	 * Field whitelists leave out the source reference, the subscription, the support
	 * contract and every staff-owned link.
	 *
	 * @var list<array<string, mixed>>
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-005-the-portal-reads-environment-data-scoped-to-the-client-of-the-signed-in-person
	 */
	private const CLIENT_COLLECTIONS = [
		[
			'id' => 'clientEnvironments',
			'register' => self::REGISTER,
			'schema' => 'clientEnvironment',
			'scopeField' => 'client',
			'scopeClaim' => self::CLIENT_CLAIM,
			'filter' => ['status' => ['active', 'suspended']],
			'label' => 'My environments',
			'listable' => true,
			// The portal marks each installed app against the Nextcloud app
			// store for the environment's Nextcloud version, so the apps card
			// draws its state pill (board conduction/PtHome 'Je omgeving':
			// Actueel, Update klaar; client-environment-status REQ-CES-005).
			'appStore' => ['field' => 'apps', 'platformField' => 'nextcloudVersion'],
			'fields' => [
				'host',
				'otherHosts',
				'testHost',
				'kind',
				'status',
				'hostingParty',
				'hostingLocation',
				'nextcloudVersion',
				'nextcloudEdition',
				'packageName',
				'supportTier',
				'clientSince',
				'apps',
				'storageUsedBytes',
				'usersTotal',
				'usersActive30d',
				'usersActiveToday',
				'certificateValidUntil',
				'identityProvider',
				'groupSync',
				'secondFactorForAdmins',
				'backupSchedule',
				'backupRetention',
				'backupLocation',
				'backupEncrypted',
				'restoreTargetHours',
				'lastReportedAt',
				'reportSource',
			],
			// The list names each environment in five columns, not one per
			// projected field (board commonground/PtEnvironment drew a
			// 27-column table); the row opens the card below. Headings and
			// value words come from fieldConfigs.
			'columns' => [
				['field' => 'host'],
				['field' => 'packageName'],
				['field' => 'nextcloudVersion'],
				['field' => 'usersTotal'],
				['field' => 'status', 'render' => 'badge'],
			],
			// The environment as a card of facts in the client's words (board
			// conduction/PtOverview 'Je omgeving'), never the raw table of every
			// projected field. A portal words the labels in another language
			// through its own texts.
			'detail' => [
				'layout' => 'card',
				'fields' => [
					'host',
					'kind',
					'status',
					'packageName',
					'nextcloudVersion',
					'hostingParty',
					'hostingLocation',
					'supportTier',
					'usersTotal',
					'certificateValidUntil',
					'backupSchedule',
					'clientSince',
					'apps',
				],
			],
			'fieldConfigs' => [
				'host' => ['label' => 'Adres'],
				'kind' => [
					'label' => 'Soort',
					'valueLabels' => ['platform' => 'Platform', 'instance' => 'Eigen omgeving', 'self-hosted' => 'Zelf gehost'],
				],
				'status' => [
					'label' => 'Status',
					'valueLabels' => ['planned' => 'Gepland', 'active' => 'Actief', 'suspended' => 'Opgeschort', 'retired' => 'Opgeheven'],
				],
				'packageName' => ['label' => 'Pakket'],
				'nextcloudVersion' => ['label' => 'Nextcloud-versie'],
				'hostingParty' => ['label' => 'Gehost door'],
				'hostingLocation' => [
					'label' => 'Locatie',
					'valueLabels' => ['NL' => 'Nederland', 'EU' => 'Europese Unie', 'US' => 'Verenigde Staten', 'Elsewhere' => 'Elders'],
				],
				'supportTier' => ['label' => 'Ondersteuning'],
				'usersTotal' => ['label' => 'Gebruikers'],
				'certificateValidUntil' => ['label' => 'Certificaat geldig tot', 'format' => 'date'],
				'backupSchedule' => ['label' => 'Back-ups'],
				'clientSince' => ['label' => 'Klant sinds', 'format' => 'date'],
				// Every other projected field in the client's words too (board
				// commonground/PtEnvironment 'Domein en inloggen'), so the
				// environment list never shows a schema's English title.
				'otherHosts' => ['label' => 'Ook bereikbaar op'],
				'testHost' => ['label' => 'Testomgeving'],
				'nextcloudEdition' => ['label' => 'Nextcloud-editie'],
				'storageUsedBytes' => ['label' => 'Opslag in gebruik'],
				'usersActive30d' => ['label' => 'Actief (30 dagen)'],
				'usersActiveToday' => ['label' => 'Vandaag actief'],
				'identityProvider' => ['label' => 'Inlogdienst'],
				'groupSync' => ['label' => 'Groepensynchronisatie'],
				'secondFactorForAdmins' => ['label' => 'Tweede stap'],
				'backupRetention' => ['label' => 'Bewaartermijn back-ups'],
				'backupLocation' => ['label' => 'Locatie back-ups'],
				'backupEncrypted' => ['label' => 'Back-ups versleuteld'],
				'restoreTargetHours' => ['label' => 'Hersteltijd (uren)'],
				'lastReportedAt' => ['label' => 'Laatste melding'],
				'reportSource' => ['label' => 'Bron van de melding'],
				// The installed apps as a table under the facts, name, version and
				// a status chip (board conduction/PtHome 'Je omgeving'; the chip
				// render is portaliq#4705).
				'apps' => [
					'label' => 'Apps',
					'format' => 'lines',
					'columns' => [
						['field' => 'name', 'label' => 'App'],
						['field' => 'installedVersion', 'label' => 'Versie'],
						// The release to update to and its state the portal adds from
						// the app store (appStore above), 'geen' when the app is
						// current, and what the client does with the app (board
						// conduction/PtEnvironment 'Apps').
						['field' => 'updateVersion', 'label' => 'Beschikbaar', 'emptyText' => 'geen'],
						[
							'field' => 'availableVersionState',
							'label' => 'Status',
							'render' => 'chip',
							'valueLabels' => ['current' => 'Actueel', 'update' => 'Update klaar', 'unknown' => 'Onbekend', 'unreadable' => 'Niet bekend'],
							'tones' => ['current' => 'success', 'update' => 'info', 'unknown' => 'neutral', 'unreadable' => 'neutral'],
						],
						// Whether the app is on in the environment, read-only (board
						// commonground/PtEnvironment 'Aan in je omgeving'). A client asks
						// for a change through a ticket; the switch is stackiq#3348.
						[
							'field' => 'enabled',
							'label' => 'In je omgeving',
							'render' => 'chip',
							'valueLabels' => ['true' => 'Aan', 'false' => 'Uit'],
							'tones' => ['true' => 'success', 'false' => 'neutral'],
						],
						['field' => 'usage', 'label' => 'Gebruik'],
						// Each app links to its page in the Nextcloud app store
						// (board conduction/PtEnvironment 'Actie': Details).
						[
							'field' => 'appId',
							'label' => 'Actie',
							'render' => 'link',
							'href' => 'https://apps.nextcloud.com/apps/{value}',
							'text' => 'Details',
						],
					],
				],
			],
		],
		[
			'id' => 'clientEnvironmentChecks',
			'register' => self::REGISTER,
			'schema' => 'environmentCheck',
			'scopeField' => 'client',
			'scopeClaim' => self::CLIENT_CLAIM,
			'label' => 'Service checks',
			'listable' => true,
			'fields' => ['environment', 'service', 'state', 'text', 'latencyMs', 'checkedAt', 'expectedIntervalMinutes'],
			// The service and state read as words on the portal's health tiles
			// (board commonground/PtStart 'Gezondheid van je omgeving').
			'fieldConfigs' => [
				'environment' => ['label' => 'Omgeving'],
				'service' => [
					'label' => 'Dienst',
					'valueLabels' => [
						'workplace' => 'Werkplek',
						'sign-in' => 'Inloggen (SSO)',
						'mail' => 'Mail',
						'backup' => 'Back-up',
						'test-environment' => 'Testomgeving',
						'certificate' => 'Certificaat',
					],
				],
				'state' => [
					'label' => 'Status',
					'valueLabels' => ['ok' => 'Werkt', 'warning' => 'Vraagt aandacht', 'failed' => 'Werkt niet', 'unknown' => 'Onbekend'],
				],
				'text' => ['label' => 'Toelichting'],
				'latencyMs' => ['label' => 'Reactietijd (ms)'],
				'checkedAt' => ['label' => 'Gecontroleerd op'],
				'expectedIntervalMinutes' => ['label' => 'Verwachte interval (minuten)'],
			],
		],
		[
			'id' => 'clientEnvironmentAvailability',
			'register' => self::REGISTER,
			'schema' => 'availabilityDay',
			'scopeField' => 'client',
			'scopeClaim' => self::CLIENT_CLAIM,
			'label' => 'Availability per day',
			'listable' => true,
			'fields' => ['environment', 'date', 'uptimePercent', 'downMinutes', 'incidents'],
		],
		[
			'id' => 'clientEnvironmentBackups',
			'register' => self::REGISTER,
			'schema' => 'backupRun',
			'scopeField' => 'client',
			'scopeClaim' => self::CLIENT_CLAIM,
			'label' => 'Back-ups',
			'listable' => true,
			'fields' => ['environment', 'kind', 'text', 'startedAt', 'finishedAt', 'result', 'sizeBytes'],
			// One line per run, what it was and when it finished (board
			// conduction/PtEnvironment 'Back-ups').
			'columns' => [
				['field' => 'text'],
				['field' => 'finishedAt', 'render' => 'datetime'],
			],
			'fieldConfigs' => [
				'environment' => ['label' => 'Omgeving'],
				'kind' => [
					'label' => 'Soort',
					'valueLabels' => [
						'daily' => 'Dagelijkse back-up',
						'database' => 'Database',
						'offsite-copy' => 'Kopie naar tweede datacenter',
						'restore-test' => 'Hersteltest',
					],
				],
				'text' => ['label' => 'Back-up'],
				'startedAt' => ['label' => 'Begonnen'],
				'finishedAt' => ['label' => 'Klaar'],
				'result' => [
					'label' => 'Resultaat',
					'valueLabels' => ['succeeded' => 'Gelukt', 'failed' => 'Mislukt', 'running' => 'Bezig'],
				],
				'sizeBytes' => ['label' => 'Grootte'],
			],
		],
		[
			'id' => 'clientMaintenance',
			'register' => self::REGISTER,
			'schema' => 'maintenanceWindow',
			'scopeField' => 'client',
			'scopeClaim' => self::CLIENT_CLAIM,
			'label' => 'Maintenance',
			'listable' => true,
			'fields' => [
				'environment',
				'title',
				'startsAt',
				'endsAt',
				'release',
				'changes',
				'downtimeMinutes',
				'runbookUrl',
				'testedOnTestEnvironmentAt',
				'impact',
				'status',
				'agreement',
			],
			// A window reads as one line: what, when, what it means and whether
			// the client agreed (board conduction/PtEnvironment 'Onderhoudsvenster'),
			// not one column per projected field.
			'columns' => [
				['field' => 'title'],
				['field' => 'startsAt', 'render' => 'datetime'],
				['field' => 'endsAt', 'render' => 'datetime'],
				['field' => 'impact'],
				['field' => 'agreement', 'render' => 'badge'],
			],
			// The maintenance reads in the client's words (boards conduction/PtHome
			// 'Volgende update', commonground/PtStart); a portal words the labels
			// in another language through its own texts.
			'fieldConfigs' => [
				'environment' => ['label' => 'Omgeving'],
				'title' => ['label' => 'Onderhoud'],
				'startsAt' => ['label' => 'Begint'],
				'endsAt' => ['label' => 'Eindigt'],
				'release' => ['label' => 'Release'],
				'changes' => ['label' => 'Wat verandert'],
				'downtimeMinutes' => ['label' => 'Onderbreking (minuten)'],
				'runbookUrl' => ['label' => 'Draaiboek'],
				'testedOnTestEnvironmentAt' => ['label' => 'Op de testomgeving sinds', 'format' => 'date'],
				'impact' => [
					'label' => 'Gevolg',
					'valueLabels' => ['no impact' => 'Geen onderbreking', 'degraded' => 'Trager', 'unavailable' => 'Niet bereikbaar'],
				],
				'status' => [
					'label' => 'Status',
					'valueLabels' => ['planned' => 'Gepland', 'in progress' => 'Bezig', 'completed' => 'Klaar', 'cancelled' => 'Geannuleerd'],
				],
				'agreement' => [
					'label' => 'Akkoord',
					'valueLabels' => [
						'not-asked' => 'Niet gevraagd',
						'awaiting' => 'Wacht op je akkoord',
						'agreed' => 'Akkoord',
						'move-requested' => 'Verplaatsen gevraagd',
					],
				],
			],
		],
		[
			'id' => 'clientEnvironmentEvents',
			'register' => self::REGISTER,
			'schema' => 'environmentEvent',
			'scopeField' => 'client',
			'scopeClaim' => self::CLIENT_CLAIM,
			'label' => 'Changes and incidents',
			'listable' => true,
			'fields' => ['environment', 'type', 'label', 'occurredAt', 'tone', 'appId', 'fromVersion', 'toVersion', 'durationMinutes'],
			// What happened and when (board conduction/PtEnvironment 'Laatste
			// wijzigingen').
			'columns' => [
				['field' => 'label'],
				['field' => 'occurredAt', 'render' => 'date'],
			],
			'fieldConfigs' => [
				'environment' => ['label' => 'Omgeving'],
				'type' => ['label' => 'Soort'],
				'label' => ['label' => 'Wijziging'],
				'occurredAt' => ['label' => 'Wanneer', 'format' => 'date'],
				'tone' => [
					'label' => 'Toon',
					'valueLabels' => ['change' => 'Wijziging', 'incident' => 'Storing'],
				],
				'appId' => ['label' => 'App'],
				'fromVersion' => ['label' => 'Van versie'],
				'toVersion' => ['label' => 'Naar versie'],
				'durationMinutes' => ['label' => 'Duur (minuten)'],
			],
		],
	];

	/**
	 * The cards under the facts of the environment page, each reading only the
	 * rows of the open environment.
	 *
	 * The availability card draws its day rows as the figure over the last
	 * 30 days with one mark per day (board conduction/PtEnvironment
	 * 'Beschikbaarheid, laatste 30 dagen'); the others list their latest rows.
	 *
	 * Each card says in its own words, Dutch and English, what is missing when
	 * the open environment has no rows of it, instead of the portal's generic
	 * sentence (portaliq client-environment-status REQ-CES-011).
	 *
	 * @var list<array<string, int|string|array<string, string>>>
	 */
	private const ENVIRONMENT_CARDS = [
		[
			'collection' => 'clientEnvironmentAvailability',
			'label' => 'Beschikbaarheid, laatste 30 dagen',
			'display' => 'availability',
			'days' => 30,
			'empty' => 'Er zijn nog geen beschikbaarheidscijfers voor deze omgeving.',
			'empties' => [
				'nl' => 'Er zijn nog geen beschikbaarheidscijfers voor deze omgeving.',
				'en' => 'There are no availability figures for this environment yet.',
			],
		],
		[
			'collection' => 'clientMaintenance',
			'label' => 'Onderhoudsvenster',
			'limit' => 1,
			'empty' => 'Er is geen onderhoud gepland.',
			'empties' => ['nl' => 'Er is geen onderhoud gepland.', 'en' => 'No maintenance is planned.'],
		],
		[
			'collection' => 'clientEnvironmentBackups',
			'label' => 'Back-ups',
			'limit' => 3,
			'empty' => 'Er zijn nog geen back-ups gemeld.',
			'empties' => ['nl' => 'Er zijn nog geen back-ups gemeld.', 'en' => 'No back-ups have been reported yet.'],
		],
		[
			'collection' => 'clientEnvironmentEvents',
			'label' => 'Laatste wijzigingen',
			'limit' => 5,
			'empty' => 'Er zijn nog geen wijzigingen gemeld.',
			'empties' => ['nl' => 'Er zijn nog geen wijzigingen gemeld.', 'en' => 'No changes have been reported yet.'],
		],
	];

	/**
	 * Read collections of the `vendor-org` audience; see vendorContribution().
	 *
	 * @var list<array<string, mixed>>
	 */
	private const VENDOR_COLLECTIONS = [
		[
			'id' => 'vendorDiensten',
			'register' => self::REGISTER,
			'schema' => 'catalogService',
			'scopeField' => 'provider',
			'scopeClaim' => self::ORG_CLAIM,
			'label' => 'My services',
			'listable' => true,
			'fields' => [
				'name',
				'shortDescription',
				'longDescription',
				'website',
				'type',
				'modules',
			],
		],
		[
			'id' => 'vendorGebruik',
			'register' => self::REGISTER,
			'schema' => 'usage',
			'scopeField' => 'provider',
			'scopeClaim' => self::ORG_CLAIM,
			'label' => 'Deployments of my offerings',
			'listable' => true,
			'fields' => [
				'status',
				'startDateAcquisition',
				'startDatePlanned',
				'startDateInProduction',
				'startDateOutPhasing',
				'startDateOutPhased',
				'consumer',
				'module',
				'moduleVersion',
			],
			'rowActions' => ['acceptClaimedUsage', 'declineClaimedUsage'],
		],
		[
			'id' => 'vendorContracts',
			'register' => self::REGISTER,
			'schema' => 'catalogContract',
			'scopeField' => 'provider',
			'via' => 'service',
			'scopeClaim' => self::ORG_CLAIM,
			'minTrust' => 'substantial',
			'label' => 'Contracts for my services',
			'listable' => true,
			'fields' => [
				'service',
				'usage',
				'startDate',
				'endDate',
				'contractNumber',
				'contractType',
				'cost',
				'costPeriod',
				'contactPersonProvider',
				'documentReference',
				'status',
			],
		],
		[
			'id' => 'vendorCompliancy',
			'register' => self::REGISTER,
			'schema' => 'compliancy',
			'scopeField' => 'provider',
			'via' => 'module',
			'scopeClaim' => self::ORG_CLAIM,
			'label' => 'Compliance of my modules',
			'listable' => true,
			'fields' => [
				'standardVersion',
				'standardGemma',
				'module',
				'url',
			],
		],
	];

	/**
	 * Endpoint row actions of the `vendor-org` audience: the supplier's answer
	 * to a usage another organisation claims of its product. Portaliq proves
	 * the row through `vendorGebruik`'s scope and stamps its id as `usageId`;
	 * the receiver accepts the answer only from a member of the usage's
	 * provider, and refuses it on the supplier's own usages.
	 *
	 * @var list<array<string, mixed>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-supplier-answers-a-claimed-usage-from-the-portal-req-port-006
	 */
	private const VENDOR_ACTIONS = [
		[
			'id' => 'acceptClaimedUsage',
			'label' => 'Accept claim',
			'type' => 'endpoint-forward',
			'endpoint' => '/apps/stackiq/api/portal/claimed-usage/accept',
			'method' => 'POST',
			'minTrust' => 'low',
			'rowField' => 'usageId',
		],
		[
			'id' => 'declineClaimedUsage',
			'label' => 'Decline claim',
			'type' => 'endpoint-forward',
			'endpoint' => '/apps/stackiq/api/portal/claimed-usage/decline',
			'method' => 'POST',
			'minTrust' => 'low',
			'rowField' => 'usageId',
		],
	];

	/**
	 * Read collections of the `participant-org` audience; see participantContribution().
	 *
	 * @var list<array<string, mixed>>
	 */
	private const PARTICIPANT_COLLECTIONS = [
		[
			'id' => 'participantGebruik',
			'register' => self::REGISTER,
			'schema' => 'usage',
			'scopeField' => 'consumer',
			'scopeClaim' => self::ORG_CLAIM,
			'label' => 'Software we use',
			'listable' => true,
			'fields' => [
				'status',
				'startDateAcquisition',
				'startDatePlanned',
				'startDateInProduction',
				'startDateOutPhasing',
				'startDateOutPhased',
				'provider',
				'module',
				'moduleVersion',
				'services',
			],
		],
		[
			'id' => 'participantContracts',
			'register' => self::REGISTER,
			'schema' => 'catalogContract',
			'scopeField' => 'consumer',
			'via' => 'usage',
			'scopeClaim' => self::ORG_CLAIM,
			'minTrust' => 'substantial',
			'label' => 'Our contracts',
			'listable' => true,
			'fields' => [
				'service',
				'usage',
				'startDate',
				'endDate',
				'contractNumber',
				'contractType',
				'cost',
				'costPeriod',
				'contactPersonUser',
				'documentReference',
				'status',
			],
		],
	];

	/**
	 * Constructor.
	 *
	 * @param PublicCatalogueRecordsInterface|null $catalogue The published applications; null leaves the public list empty.
	 */
	public function __construct(
		private readonly ?PublicCatalogueRecordsInterface $catalogue = null,
	) {
	}//end __construct()

	/**
	 * The record lists a visitor reads without signing in (portaliq's public
	 * records block). What they return is stackiq's publication rule, never the
	 * caller's rights.
	 *
	 * @return list<array<string, string>> The declared lists.
	 *
	 * @spec openspec/changes/portal-public-software-catalogue/specs/portal-contribution/spec.md#requirement-req-port-005-stackiq-offers-the-published-applications-as-a-public-record-list
	 */
	private function publicRecords(): array {
		return [
			['id' => 'softwareCatalogue', 'label' => 'Software catalogue', 'listProvider' => 'publicCatalogue', 'recordProvider' => 'publicCatalogueEntry'],
		];
	}//end publicRecords()

	/**
	 * The published applications (softwareCatalogue list).
	 *
	 * @return list<array<string, string>> `{id, title, subtitle}` per application.
	 *
	 * @spec openspec/changes/portal-public-software-catalogue/specs/portal-contribution/spec.md#requirement-req-port-005-stackiq-offers-the-published-applications-as-a-public-record-list
	 */
	public function publicCatalogue(): array {
		return ($this->catalogue?->entries() ?? []);
	}//end publicCatalogue()

	/**
	 * One published application.
	 *
	 * @param string $id The application id.
	 *
	 * @return array<string, mixed>|null The record, null when it is not published.
	 *
	 * @spec openspec/changes/portal-public-software-catalogue/specs/portal-contribution/spec.md#requirement-req-port-005-stackiq-offers-the-published-applications-as-a-public-record-list
	 */
	public function publicCatalogueEntry(string $id): ?array {
		return $this->catalogue?->record(id: $id);
	}//end publicCatalogueEntry()

	/**
	 * The audiences this provider contributes to (contract v2, preferred).
	 *
	 * The registry probes for this method first. Stackiq serves
	 * software suppliers (`vendor-org`, organisatie.type "Supplier") and the
	 * municipalities/collaborations that consume that software (`participant-org`,
	 * organisatie.type "Municipality" / "Collaboration" / "Community"). The two
	 * audiences exist because the same `gebruik` object is scoped by a DIFFERENT
	 * property for each side (`aanbieder` vs `afnemer`).
	 *
	 * @return array<int, string> The audience identifiers.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function getAudiences(): array {
		return ['vendor-org', 'participant-org', 'client'];
	}//end getAudiences()

	/**
	 * The primary audience this provider contributes to (contract v1 fallback).
	 *
	 * Kept alongside getAudiences() so the provider also works against a v1
	 * registry that predates multi-audience support.
	 *
	 * @return string The primary audience identifier.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function getAudience(): string {
		return 'vendor-org';
	}//end getAudience()

	/**
	 * Build the declarative portal manifest for one resolved subject.
	 *
	 * The subject array is server-derived by portaliq (subjectRef UUID,
	 * audience, organisation, trust level low|substantial|high). Returns null
	 * for any audience Stackiq does not serve (fail-closed; the registry
	 * already filters by audience, but a provider must not rely on that). It
	 * declares read collections, and for `vendor-org` the two claimed-usage
	 * row actions; no create-actions (see design.md for that deferral).
	 *
	 * @param array<string, mixed> $subject The resolved portal subject.
	 *
	 * @return array<string, mixed>|null The manifest, or null when not contributing.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function getContribution(array $subject): ?array {
		$audience = ($subject['audience'] ?? '');

		if ($audience === 'vendor-org') {
			return $this->vendorContribution();
		}

		if ($audience === 'participant-org') {
			return $this->participantContribution();
		}

		if ($audience === 'client') {
			return [...$this->manifest(collections: self::CLIENT_COLLECTIONS), 'pages' => self::clientPages()];
		}

		return null;
	}//end getContribution()

	/**
	 * The client's pages: one list page per collection, as the portal would
	 * synthesise them (a declared page list turns that synthesis off, so every
	 * route that worked before keeps its page id), and the page one environment
	 * opens on, with the environment's host as its heading (board
	 * commonground/PtEnvironment). The environment list opens a row on that page.
	 *
	 * @return list<array<string, mixed>> The page declarations.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-opens-one-environment-on-its-own-page
	 */
	private static function clientPages(): array {
		$pages = [];
		foreach (self::CLIENT_COLLECTIONS as $collection) {
			$blocks = [['type' => 'collection', 'collection' => $collection['id']]];
			if ($collection['id'] !== self::CLIENT_ENVIRONMENTS) {
				// As synthesised: the selected row renders under the table.
				$blocks[] = ['type' => 'detail', 'collection' => $collection['id']];
			}

			$pages[] = ['id' => $collection['id'], 'label' => $collection['label'], 'blocks' => $blocks];
		}

		$pages[] = self::environmentPage();

		return $pages;
	}//end clientPages()

	/**
	 * The hidden page that shows one environment record.
	 *
	 * @return array<string, mixed> The page.
	 */
	private static function environmentPage(): array {
		return [
			'id' => 'environment',
			'label' => 'Environment',
			'menu' => false,
			'record' => ['collection' => self::CLIENT_ENVIRONMENTS, 'titleFields' => ['host'], 'heading' => 'record'],
			// Under the facts, the cards of board conduction/PtEnvironment that
			// read rows of this environment only: the next maintenance, the
			// latest back-ups and the latest changes.
			'blocks' => array_merge([['type' => 'detail', 'collection' => self::CLIENT_ENVIRONMENTS]], self::environmentCards()),
		];
	}//end environmentPage()

	/**
	 * The list blocks under the facts of the environment page, each reading
	 * only the rows of the open environment.
	 *
	 * @return list<array<string, mixed>> The blocks.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-opens-one-environment-on-its-own-page
	 */
	private static function environmentCards(): array {
		$blocks = [];
		foreach (self::ENVIRONMENT_CARDS as $card) {
			$blocks[] = [
				'type' => 'collection',
				'collection' => $card['collection'],
				'recordField' => 'environment',
			] + $card;
		}

		return $blocks;
	}//end environmentCards()

	/**
	 * Manifest for the `vendor-org` audience (software supplier / Leverancier).
	 *
	 * Read surfaces are organisatie-scoped by the supplier's own organisatie
	 * UUID: `dienst.aanbieder` and `gebruik.aanbieder` reference it directly;
	 * `contract` reaches it one hop via its required `dienst` (→ `dienst.aanbieder`)
	 * and `compliancy` one hop via its `module` (→ `module.aanbieder`). Field
	 * whitelists drop `gebruik.interneAantekening` (staff note), the customer's
	 * `contract.contactpersoonGebruiker`, `contract.opmerkingen`, and heavy/base64
	 * columns (`logo`, `bewijs`). `contract` is gated at eIDAS-substantial trust
	 * because it carries commercial terms (`kosten`).
	 *
	 * @return array<string, mixed> The vendor-org manifest.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-supplier-answers-a-claimed-usage-from-the-portal-req-port-006
	 */
	private function vendorContribution(): array {
		return $this->manifest(collections: self::VENDOR_COLLECTIONS, actions: self::VENDOR_ACTIONS);
	}//end vendorContribution()

	/**
	 * Manifest for the `participant-org` audience (municipality / Gemeente).
	 *
	 * A participant is the consuming side, so `gebruik` is scoped by its required
	 * `afnemer` (their own organisatie UUID) and `contract` reaches that UUID one
	 * hop via its required `gebruik` (→ `gebruik.afnemer`). Participants do not own
	 * `dienst`, `module` or `compliancy` rows, so those vendor surfaces are
	 * absent. Field whitelists drop `gebruik.interneAantekening`, the supplier's
	 * `contract.contactpersoonAanbieder` and `contract.opmerkingen`. `contract`
	 * is gated at eIDAS-substantial trust (commercial terms).
	 *
	 * @return array<string, mixed> The participant-org manifest.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function participantContribution(): array {
		return $this->manifest(collections: self::PARTICIPANT_COLLECTIONS);
	}//end participantContribution()

	/**
	 * The manifest around a set of read collections and their actions: no
	 * notifications, and the public record lists.
	 *
	 * @param list<array<string, mixed>> $collections The read collections.
	 * @param list<array<string, mixed>> $actions The endpoint actions.
	 *
	 * @return array<string, mixed> The manifest.
	 */
	private function manifest(array $collections, array $actions = []): array {
		return [
			'label' => 'Stackiq',
			'collections' => $collections,
			'actions' => $actions,
			'notifications' => [],
			'publicRecords' => $this->publicRecords(),
		];
	}//end manifest()
}//end class
