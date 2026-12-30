<?php

/**
 * Sets up the exchange between stackiq and the organisation's service desk.
 *
 * Stackiq ships flow templates (lib/Settings/flows/itsm-*.json). This service
 * fills them with what the administrator chose (the service desk, the
 * organisation whose applications are exchanged) and with the integriq slugs
 * that belong to that desk (its source, its synchronizations, its mapping
 * presets), checks every flow with OpenRegister's preflight, and only when
 * all pass saves, publishes and switches them on. It holds no credential and
 * calls no service desk: every outside call is an integriq node inside a flow.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/itsm-exchange/spec.md#requirement-req-itx-001-an-administrator-sets-up-the-exchange-without-stackiq-holding-a-credential
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use InvalidArgumentException;
use OCA\Stackiq\Kernel\AppIdentity;
use OCA\Stackiq\Kernel\Contracts\ItsmExchangeServiceInterface;
use OCA\Stackiq\Service\Itsm\ItsmFlowGateway;
use OCA\Stackiq\Service\Itsm\ItsmSendFrom;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Fills, checks and creates the service desk exchange flows.
 *
 * @spec openspec/specs/itsm-exchange/spec.md#requirement-req-itx-001-an-administrator-sets-up-the-exchange-without-stackiq-holding-a-credential
 */
class ItsmExchangeService implements ItsmExchangeServiceInterface {

	/**
	 * App setting that holds the desk, the organisation and the flow uuids.
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'itsm_exchange';

	/**
	 * App setting the Integrations page reads as the exchange's switch.
	 *
	 * @var string
	 */
	public const ENABLED_KEY = 'itsm_exchange_enabled';

	/**
	 * The register every stackiq flow writes to.
	 *
	 * @var string
	 */
	public const REGISTER = 'stackiq';

	/**
	 * The register serving OpenRegister's shared organisation.
	 *
	 * @var string
	 */
	public const SHARED_ORGANISATION_REGISTER = 'directory';

	/**
	 * The slug of OpenRegister's shared organisation.
	 *
	 * @var string
	 */
	public const SHARED_ORGANISATION_SCHEMA = 'nc-organisation';

	/**
	 * The nightly import time, as a five-field cron expression.
	 *
	 * @var string
	 */
	public const CRON = '0 2 * * *';

	/**
	 * One profile per service desk: integriq's slugs and the outbound endpoints.
	 *
	 * The slugs, endpoints and answer paths are the ones integriq's change
	 * connectors-service-desk-templates ships and its mocks answer. Endpoints
	 * are relative to the source's location; `%BASE%` becomes the tenant's
	 * scheme and host, for record links. TOPdesk lists asset links one asset
	 * at a time, so its relations use the per-application template.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public const DESKS = [
		'topdesk'    => [
			'label'             => 'TOPdesk',
			'source'            => 'topdesk',
			'relationsTemplate' => 'itsm-inbound-relations-per-application.json',
			'createEndpoint'    => '/assetmgmt/assets',
			'createMethod'      => 'POST',
			'updateEndpoint'    => '/assetmgmt/assets/{{ usage.recordId }}',
			'updateMethod'      => 'POST',
			'callQuery'         => [],
			'responseId'        => 'data.id',
			'recordUrl'         => '%BASE%/tas/secure/assetmgmt/card.html?unid={{ response.body.data.id }}',
		],
		'servicenow' => [
			'label'             => 'ServiceNow',
			'source'            => 'servicenow',
			'relationsTemplate' => 'itsm-inbound-relations.json',
			'createEndpoint'    => '/api/now/table/cmdb_ci_appl',
			'createMethod'      => 'POST',
			'updateEndpoint'    => '/api/now/table/cmdb_ci_appl/{{ usage.recordId }}',
			'updateMethod'      => 'PATCH',
			'callQuery'         => ['sysparm_input_display_value' => 'true'],
			'responseId'        => 'result.sys_id',
			'recordUrl'         => '%BASE%/nav_to.do?uri=cmdb_ci_appl.do?sys_id={{ response.body.result.sys_id }}',
		],
	];

	/**
	 * The flows the set-up creates: key => template file, feed and preset suffix.
	 *
	 * @var array<string, array{template: string, feed: string, preset: string, contractType?: string, feedLabel?: string}>
	 */
	public const FLOWS = [
		'applications' => ['template' => 'itsm-inbound-applications.json', 'feed' => 'applications', 'preset' => 'application-inbound'],
		'relations'    => ['template' => 'itsm-inbound-relations.json', 'feed' => 'relations', 'preset' => 'relation-inbound'],
		'licences'     => [
			'template'     => 'itsm-inbound-contracts.json',
			'feed'         => 'licences',
			'preset'       => 'licence-inbound',
			'contractType' => 'Licence',
			'feedLabel'    => 'licences',
		],
		'contracts'    => [
			'template'     => 'itsm-inbound-contracts.json',
			'feed'         => 'contracts',
			'preset'       => 'contract-inbound',
			'contractType' => 'SLA',
			'feedLabel'    => 'contracts',
		],
		'outbound'     => ['template' => 'itsm-outbound-applications.json', 'feed' => 'outbound', 'preset' => 'application-outbound'],
		'file'         => ['template' => 'itsm-file-applications.json', 'feed' => 'file', 'preset' => 'file'],
	];

	/**
	 * Constructor.
	 *
	 * @param ItsmFlowGateway              $gateway           OpenRegister's flow store.
	 * @param IAppConfig                   $appConfig         The app settings.
	 * @param IURLGenerator                $urlGenerator      Builds the catalogue link sent to the desk.
	 * @param LoggerInterface              $logger            The logger.
	 * @param ConnectionReportService|null $connectionReports Tells integriq what the set-up met.
	 * @param string|null                  $templateDir       Where the flow templates live; tests point it elsewhere.
	 */
	public function __construct(
		private readonly ItsmFlowGateway $gateway,
		private readonly IAppConfig $appConfig,
		private readonly IURLGenerator $urlGenerator,
		private readonly LoggerInterface $logger,
		private readonly ?ConnectionReportService $connectionReports = null,
		private readonly ?string $templateDir = null,
	) {
	}//end __construct()

	/**
	 * What is set up today.
	 *
	 * @return array<string, mixed> The desk, the organisation, the flows, the desks on offer, the lifecycle
	 *                              state applications are sent from and the states to choose from.
	 *
	 * @spec openspec/specs/itsm-exchange/spec.md#requirement-req-itx-007-the-cmdb-page-says-what-stackiq-is
	 * @spec openspec/specs/platform-properties/spec.md#requirement-entries-go-to-outside-systems-only-from-a-chosen-lifecycle-state-req-plat-004
	 */
	#[Override]
	public function status(): array {
		$config = $this->config();

		return [
			'available'    => $this->gateway->available(),
			'enabled'      => $this->appConfig->getValueBool(AppIdentity::APP_ID, self::ENABLED_KEY, false),
			'desk'         => ($config['desk'] ?? null),
			'organisation' => ($config['organisation'] ?? null),
			'flows'        => ($config['flows'] ?? []),
			'setUpAt'      => ($config['setUpAt'] ?? null),
			'desks'        => $this->deskList(),
			'sendFrom'     => (new ItsmSendFrom(appConfig: $this->appConfig))->current(),
			'lifecycleStates' => ItsmSendFrom::STATES,
		];
	}//end status()

	/**
	 * The desks a lifecycle can be sent to, as id and label.
	 *
	 * @return array<int, array{id: string, label: string}> The desks.
	 */
	private function deskList(): array {
		$desks = [];
		foreach (self::DESKS as $key => $desk) {
			$desks[] = ['id' => $key, 'label' => $desk['label']];
		}

		return $desks;
	}//end deskList()

	/**
	 * Fill every template for one desk and one organisation.
	 *
	 * @param string $desk         The desk key (topdesk, servicenow).
	 * @param string $organisation The uuid of the organisation whose applications are exchanged.
	 * @param string $runAs        The user the scheduled imports run as.
	 * @param string $location     The desk source's location; its scheme and host make the record links.
	 * @param string $templateId   The desk's asset template for a new record (TOPdesk needs one), or empty.
	 *
	 * @return array<string, array<string, mixed>> The filled flow documents, by flow key.
	 *
	 * The outbound flow sends an application from the chosen lifecycle state on
	 * ({@see self::chooseSendFrom()}).
	 *
	 * @throws InvalidArgumentException When the desk is unknown or a template is missing.
	 *
	 * @spec openspec/specs/itsm-exchange/spec.md#requirement-req-itx-001-an-administrator-sets-up-the-exchange-without-stackiq-holding-a-credential
	 * @spec openspec/specs/platform-properties/spec.md#requirement-entries-go-to-outside-systems-only-from-a-chosen-lifecycle-state-req-plat-004
	 */
	public function buildFlows(string $desk, string $organisation, string $runAs, string $location, string $templateId = ''): array {
		if (isset(self::DESKS[$desk]) === false) {
			throw new InvalidArgumentException('Unknown service desk "' . $desk . '". Choose one of: ' . implode(', ', array_keys(self::DESKS)) . '.');
		}

		$profile = self::DESKS[$desk];
		$context = [
			'desk'         => $desk,
			'organisation' => $organisation,
			'runAs'        => $runAs,
			'appUrl'       => rtrim($this->urlGenerator->getAbsoluteURL('/index.php/apps/' . AppIdentity::APP_ID), '/'),
			'base'         => self::baseOf(location: $location),
			'templateId'   => $templateId,
		];
		$flows   = [];
		foreach (self::FLOWS as $key => $flow) {
			$values = $this->flowValues(profile: $profile, context: $context + ['flow' => $flow]);
			if ($key === 'file') {
				// The file import is the same for every desk.
				$values['DESK']   = 'file';
				$values['SYNC']   = 'itsm-file-applications';
				$values['PRESET'] = 'itsm-file-application-inbound';
			}

			$template = $flow['template'];
			if ($key === 'relations') {
				$template = $profile['relationsTemplate'];
			}

			$flows[$key] = (new PlaceholderTemplate())->fill(value: $this->template(file: $template), values: $values);
		}//end foreach

		return $flows;
	}//end buildFlows()

	/**
	 * The placeholder values of one flow template for one desk.
	 *
	 * @param array<string, mixed> $profile The desk's profile.
	 * @param array<string, mixed> $context The set-up (desk, organisation, runAs, appUrl, base, templateId) and the flow's entry in FLOWS under flow.
	 *
	 * @return array<string, mixed> The values by placeholder.
	 *
	 * @spec openspec/changes/sharing-itsm-exchange/specs/itsm-exchange/spec.md#requirement-req-itx-001-an-administrator-sets-up-the-exchange-without-stackiq-holding-a-credential
	 */
	private function flowValues(array $profile, array $context): array {
		$desk   = $context['desk'];
		$flow   = $context['flow'];
		$values = [
			'DESK'          => $desk,
			'SYNC'          => 'itsm-' . $desk . '-' . $flow['feed'],
			'PRESET'        => 'itsm-' . $desk . '-' . $flow['preset'],
			'CONTRACT_TYPE' => ($flow['contractType'] ?? 'Licence'),
			'FEED_LABEL'    => ($flow['feedLabel'] ?? $flow['feed']),
		];

		return $values + self::profileValues(profile: $profile, base: $context['base']) + $this->setupValues(context: $context);
	}//end flowValues()

	/**
	 * The placeholder values a desk's profile decides.
	 *
	 * @param array<string, mixed> $profile The desk's profile.
	 * @param string               $base    The desk's base URL.
	 *
	 * @return array<string, mixed> The values by placeholder.
	 *
	 * @spec openspec/changes/sharing-itsm-exchange/specs/itsm-exchange/spec.md#requirement-req-itx-001-an-administrator-sets-up-the-exchange-without-stackiq-holding-a-credential
	 */
	private static function profileValues(array $profile, string $base): array {
		return [
			'DESK_LABEL'      => $profile['label'],
			'SOURCE'          => $profile['source'],
			'CREATE_ENDPOINT' => $profile['createEndpoint'],
			'CREATE_METHOD'   => $profile['createMethod'],
			'UPDATE_ENDPOINT' => $profile['updateEndpoint'],
			'UPDATE_METHOD'   => $profile['updateMethod'],
			'RESPONSE_ID'     => $profile['responseId'],
			'RECORD_URL'      => str_replace('%BASE%', $base, $profile['recordUrl']),
			'CALL_QUERY'      => $profile['callQuery'],
		];
	}//end profileValues()

	/**
	 * The placeholder values the administrator's set-up decides, the same for every flow.
	 *
	 * @param array{organisation: string, runAs: string, appUrl: string, base: string, templateId: string} $context The set-up.
	 *
	 * @return array<string, mixed> The values by placeholder.
	 *
	 * @spec openspec/changes/sharing-itsm-exchange/specs/itsm-exchange/spec.md#requirement-req-itx-001-an-administrator-sets-up-the-exchange-without-stackiq-holding-a-credential
	 */
	private function setupValues(array $context): array {
		return [
			'REGISTER'    => self::REGISTER,
			'CONSUMER'    => $context['organisation'],
			'RUN_AS'      => $context['runAs'],
			'CRON'        => self::CRON,
			'APP_URL'     => $context['appUrl'],
			'DESK_BASE'   => $context['base'],
			'TEMPLATE_ID' => $context['templateId'],
			'SEND_STATES' => (new ItsmSendFrom(appConfig: $this->appConfig))->states(),
		];
	}//end setupValues()

	/**
	 * Choose the lifecycle state from which applications are sent; empty means
	 * the default. The next set-up writes it into the outbound flow.
	 *
	 * @param string $state The lifecycle state, or empty.
	 *
	 * @return string|null Why the state is refused, or null when it is stored.
	 *
	 * @spec openspec/specs/platform-properties/spec.md#requirement-entries-go-to-outside-systems-only-from-a-chosen-lifecycle-state-req-plat-004
	 */
	#[Override]
	public function chooseSendFrom(string $state): ?string {
		return (new ItsmSendFrom(appConfig: $this->appConfig))->choose(state: $state);
	}//end chooseSendFrom()

	/**
	 * Set up the exchange: check every flow, then create or update them all.
	 *
	 * Nothing is saved unless every flow passes preflight, so the instance never
	 * holds half an exchange. Running it again updates the flows it created.
	 *
	 * @param string $desk         The desk key.
	 * @param string $organisation The uuid of the organisation whose applications are exchanged.
	 * @param string $runAs        The user the scheduled imports run as.
	 * @param string $templateId   The desk's asset template for new records, when the desk needs one.
	 *
	 * @return array<string, mixed> `created`, and either `flows` or `blocking` per flow key.
	 *
	 * @spec openspec/specs/itsm-exchange/spec.md#requirement-req-itx-001-an-administrator-sets-up-the-exchange-without-stackiq-holding-a-credential
	 */
	#[Override]
	public function setUp(string $desk, string $organisation, string $runAs, string $templateId = ''): array {
		$found = $this->preconditions(desk: $desk, organisation: $organisation);
		if (is_string($found) === true) {
			return $this->refuse(message: $found);
		}

		// The flows compare this with a usage's consumer uuid, so store the uuid
		// even when the admin gave an id or a slug.
		$organisation = $found['organisation'];
		$checked      = $this->checkedFlows(
			found: $found,
			setUp: ['desk' => $desk, 'organisation' => $organisation, 'runAs' => $runAs, 'templateId' => $templateId]
		);
		if (isset($checked['refusal']) === true) {
			return $checked['refusal'];
		}

		$flows = $checked['flows'];
		$published = $this->publishFlows(flows: $flows, target: ['desk' => $desk, 'organisation' => $organisation]);
		if (isset($published['refusal']) === true) {
			return $published['refusal'];
		}

		$saved = $published['saved'];
		$this->appConfig->setValueBool(AppIdentity::APP_ID, self::ENABLED_KEY, true);
		$this->connectionReports?->itsmSetUp(
			created: true,
			message: count($saved) . ' flows set up for ' . self::DESKS[$desk]['label'] . '. The first import runs tonight.'
		);

		return ['created' => true, 'desk' => $desk, 'flows' => $saved];
	}//end setUp()

	/**
	 * Build every flow and run OpenRegister's preflight on them; nothing is saved here.
	 *
	 * @param array<string, mixed>                                                      $found The preconditions' answer: organisation and source.
	 * @param array{desk: string, organisation: string, runAs: string, templateId: string} $setUp The desk key, the organisation's uuid,
	 *                                                                                           the importing user and the asset template.
	 *
	 * @return array<string, mixed> `flows`, or `refusal` (the refused result) when a check fails or blocks.
	 */
	private function checkedFlows(array $found, array $setUp): array {
		$location = (string) ($found['source']['location'] ?? '');
		try {
			$flows    = $this->buildFlows(
				desk: $setUp['desk'],
				organisation: $setUp['organisation'],
				runAs: $setUp['runAs'],
				location: $location,
				templateId: $setUp['templateId']
			);
			$blocking = $this->blockingFindings(flows: $flows);
		} catch (Throwable $e) {
			$this->logger->error('[ItsmExchangeService] Checking the exchange flows failed', ['exception' => $e]);
			return ['refusal' => $this->refuse(message: 'Nothing was created. The flows could not be checked: ' . $e->getMessage())];
		}

		return $this->flowsUnlessBlocked(flows: $flows, blocking: $blocking);
	}//end checkedFlows()

	/**
	 * The checked flows, or the refusal naming what OpenRegister's preflight blocked.
	 *
	 * @param array<string, mixed> $flows    The flows by key.
	 * @param array<string, mixed> $blocking The blocking findings per flow key.
	 *
	 * @return array<string, mixed> `flows`, or `refusal` when something blocks.
	 */
	private function flowsUnlessBlocked(array $flows, array $blocking): array {
		if ($blocking !== []) {
			return ['refusal' => $this->refuse(message: self::blockingMessage(blocking: $blocking), blocking: $blocking)];
		}

		return ['flows' => $flows];
	}//end flowsUnlessBlocked()

	/**
	 * Save and publish every flow and keep what was saved; a failure keeps the flows saved so far and refuses.
	 *
	 * @param array<string, mixed>  $flows  The flows by key.
	 * @param array<string, string> $target `desk` (the desk key) and `organisation` (the organisation's uuid).
	 *
	 * @return array<string, mixed> `saved` (flow uuids by key), or `refusal` (the refused result).
	 */
	private function publishFlows(array $flows, array $target): array {
		$stored = (array) ($this->config()['flows'] ?? []);
		$saved  = [];
		try {
			foreach ($flows as $key => $flow) {
				$saved[$key] = $this->gateway->saveAndPublish(flow: $flow, uuid: $this->storedUuid(stored: $stored, key: $key));
			}
		} catch (Throwable $e) {
			$this->logger->error('[ItsmExchangeService] Saving the exchange flows failed', ['exception' => $e]);
			$this->storeConfig(desk: $target['desk'], organisation: $target['organisation'], flows: array_merge($stored, $saved));

			return ['refusal' => $this->refuse(message: 'Saving the flows failed after ' . count($saved) . ' of ' . count($flows) . ': ' . $e->getMessage())];
		}

		$this->storeConfig(desk: $target['desk'], organisation: $target['organisation'], flows: $saved);

		return ['saved' => $saved];
	}//end publishFlows()

	/**
	 * The refusal text for flows OpenRegister's preflight refused: the first flow and its first finding.
	 *
	 * @param array<string, mixed> $blocking The blocking findings per flow key.
	 *
	 * @return string The message.
	 *
	 * @spec openspec/specs/itsm-exchange/spec.md#requirement-req-itx-001-an-administrator-sets-up-the-exchange-without-stackiq-holding-a-credential
	 */
	private static function blockingMessage(array $blocking): string {
		$first = (array) reset($blocking);
		$entry = (array) ($first[0] ?? []);

		return 'Nothing was created. OpenRegister refused flow "' . (string) array_key_first($blocking) . '": step '
			. (string) ($entry['step'] ?? '?') . ', ' . (string) ($entry['reason'] ?? 'unknown reason') . '.';
	}//end blockingMessage()

	/**
	 * What must be there before any flow is built: the engine, the desk, the organisation and integriq's source.
	 *
	 * @param string $desk         The desk key.
	 * @param string $organisation The organisation uuid.
	 *
	 * @return array{source: array<string, mixed>, organisation: string}|string The integriq source and the
	 *                                                                          organisation's uuid, or why the
	 *                                                                          set-up cannot start.
	 */
	private function preconditions(string $desk, string $organisation): array|string {
		if ($this->gateway->available() === false) {
			return 'OpenRegister\'s flow engine is not available, so no exchange can be set up.';
		}

		if (isset(self::DESKS[$desk]) === false) {
			return 'Unknown service desk "' . $desk . '".';
		}

		$uuid = $this->organisationUuid(organisation: $organisation);
		if ($uuid === '') {
			return 'The organisation ' . $organisation . ' does not exist in stackiq.';
		}

		return $this->withDeskSource(desk: $desk, organisationUuid: $uuid);
	}//end preconditions()

	/**
	 * The uuid of the organisation given by uuid, id or slug, or '' when stackiq does not hold it.
	 *
	 * Read in stackiq's register first, then in OpenRegister's shared organisation.
	 *
	 * @param string $organisation The organisation's uuid, id or slug.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function organisationUuid(string $organisation): string {
		$found = $this->gateway->findObject(register: self::REGISTER, schema: 'organization', id: $organisation);
		if (($found['uuid'] ?? '') === '') {
			// Once organisations are shared they live in OpenRegister's own register, not in stackiq's.
			$found = $this->gateway->findObject(register: self::SHARED_ORGANISATION_REGISTER, schema: self::SHARED_ORGANISATION_SCHEMA, id: $organisation);
		}

		return (string) ($found['uuid'] ?? '');
	}//end organisationUuid()

	/**
	 * Integriq's source for the desk with the organisation's uuid, or why the set-up cannot start without it.
	 *
	 * @param string $desk             A known desk key.
	 * @param string $organisationUuid The organisation's uuid.
	 *
	 * @return array{source: array<string, mixed>, organisation: string}|string
	 */
	private function withDeskSource(string $desk, string $organisationUuid): array|string {
		$profile = self::DESKS[$desk];
		$source  = $this->gateway->findObject(register: 'integriq', schema: 'source', id: $profile['source']);
		if ($source === null) {
			return 'Integriq has no source "' . $profile['source'] . '". Add the ' . $profile['label'] . ' source in integriq first.';
		}

		return ['source' => $source, 'organisation' => $organisationUuid];
	}//end withDeskSource()

	/**
	 * Preflight every flow and keep the blocking findings.
	 *
	 * @param array<string, array<string, mixed>> $flows The filled flows by key.
	 *
	 * @return array<string, list<array<string, mixed>>> The blocking findings by flow key; empty when all pass.
	 */
	private function blockingFindings(array $flows): array {
		$blocking = [];
		foreach ($flows as $key => $flow) {
			$findings = $this->gateway->inspect(flow: $flow);
			if ($findings['blocking'] !== []) {
				$blocking[$key] = $findings['blocking'];
			}
		}

		return $blocking;
	}//end blockingFindings()

	/**
	 * The uuid a flow was stored under by an earlier set-up, or null.
	 *
	 * @param array<string, mixed> $stored The stored flow uuids.
	 * @param string               $key    The flow key.
	 *
	 * @return string|null The uuid, or null when there is none.
	 */
	private function storedUuid(array $stored, string $key): ?string {
		$previous = ($stored[$key] ?? null);
		if (is_string($previous) === false || $previous === '') {
			return null;
		}

		return $previous;
	}//end storedUuid()

	/**
	 * The scheme, host and port of a location, without its path.
	 *
	 * @param string $location The source's location.
	 *
	 * @return string The base, or an empty string when the location has no host.
	 *
	 * @spec openspec/specs/itsm-exchange/spec.md#requirement-req-itx-001-an-administrator-sets-up-the-exchange-without-stackiq-holding-a-credential
	 */
	public static function baseOf(string $location): string {
		$parts = parse_url(trim($location));
		if (is_array($parts) === false || isset($parts['host']) === false) {
			return '';
		}

		$base = ($parts['scheme'] ?? 'https') . '://' . $parts['host'];
		if (isset($parts['port']) === true) {
			$base .= ':' . $parts['port'];
		}

		return $base;
	}//end baseOf()

	/**
	 * Read one template.
	 *
	 * @param string $file The file name.
	 *
	 * @return array<string, mixed> The template.
	 *
	 * @throws InvalidArgumentException When it is missing or not JSON.
	 */
	private function template(string $file): array {
		$path    = ($this->templateDir ?? __DIR__ . '/../Settings/flows') . '/' . $file;
		$content = '';
		if (is_file($path) === true) {
			$content = (string) file_get_contents($path);
		}

		$decoded = json_decode($content, true);
		if (is_array($decoded) === false) {
			throw new InvalidArgumentException('The flow template ' . $file . ' is missing or not JSON.');
		}

		return $decoded;
	}//end template()

	/**
	 * The stored set-up.
	 *
	 * @return array<string, mixed> The stored set-up, or an empty array.
	 */
	private function config(): array {
		$decoded = json_decode($this->appConfig->getValueString(AppIdentity::APP_ID, self::CONFIG_KEY, '{}'), true);
		if (is_array($decoded) === false) {
			return [];
		}

		return $decoded;
	}//end config()

	/**
	 * Store the set-up.
	 *
	 * @param string                $desk         The desk key.
	 * @param string                $organisation The organisation uuid.
	 * @param array<string, string> $flows        The flow uuids by key.
	 *
	 * @return void
	 */
	private function storeConfig(string $desk, string $organisation, array $flows): void {
		$this->appConfig->setValueString(
			AppIdentity::APP_ID,
			self::CONFIG_KEY,
			(string) json_encode(['desk' => $desk, 'organisation' => $organisation, 'flows' => $flows, 'setUpAt' => date(DATE_ATOM)])
		);
	}//end storeConfig()

	/**
	 * A refused set-up, reported to the Integrations page.
	 *
	 * @param string               $message  What stopped it.
	 * @param array<string, mixed> $blocking The preflight findings, by flow key.
	 *
	 * @return array<string, mixed> The answer.
	 */
	private function refuse(string $message, array $blocking = []): array {
		$this->connectionReports?->itsmSetUp(created: false, message: $message);

		return ['created' => false, 'message' => $message, 'blocking' => $blocking];
	}//end refuse()
}//end class
