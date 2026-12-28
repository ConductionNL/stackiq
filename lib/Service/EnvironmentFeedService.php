<?php

/**
 * Sets up the environment feed flows integriq runs.
 *
 * Stackiq ships flow templates (lib/Settings/flows/environment-*.json). This
 * service fills them for one integriq source an administrator chooses, checks
 * them with OpenRegister's preflight and saves them in OpenRegister's flow
 * engine. Stackiq never holds the source's credential: the flows name the
 * integriq source, and integriq signs the calls.
 *
 * An instance source gets the hourly inventory and the five-minute probe; a
 * self-hosted source gets the daily public status.php pull. Setting up the
 * same source again updates the flows it created.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-001-integriq-feeds-environments-without-stackiq-holding-a-credential
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use InvalidArgumentException;
use OCA\Stackiq\Kernel\AppIdentity;
use OCA\Stackiq\Service\Itsm\ItsmFlowGateway;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Fills, checks and saves the environment feed flows for one integriq source.
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-001-integriq-feeds-environments-without-stackiq-holding-a-credential
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-003-every-source-has-an-interval-and-late-data-reads-as-stale
 */
class EnvironmentFeedService {

	/**
	 * App config key holding the set-up sources and their flow uuids.
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'environment_feed';

	/**
	 * App config key the Integrations page reads as the feed's switch.
	 *
	 * @var string
	 */
	public const ENABLED_KEY = 'environment_feed_enabled';

	/**
	 * Stackiq's register, where environments live.
	 *
	 * @var string
	 */
	public const REGISTER = 'stackiq';

	/**
	 * The flows per source kind: template and schedule (design.md, Frequency and freshness).
	 *
	 * The self-hosted pull runs once a day; its stale limit is 8 days. A platform
	 * source is the platform portal, whose inventory lists every tenant (S1, change
	 * environment-provisioning D5); it is read every hour. The same portal source
	 * takes the environment orders (environment-provisioning D1): that flow runs
	 * when a provisioning request is created, so it has no schedule.
	 *
	 * @var array<string, array<string, array{template: string, cron: string}>>
	 */
	public const KINDS = [
		'instance'    => [
			'inventory' => ['template' => 'environment-instance-inventory.json', 'cron' => '0 * * * *'],
			'probe'     => ['template' => 'environment-probe.json', 'cron' => '*/5 * * * *'],
		],
		'self-hosted' => [
			'pull' => ['template' => 'environment-self-hosted-pull.json', 'cron' => '30 6 * * *'],
		],
		'platform'    => [
			'inventory' => ['template' => 'environment-platform-inventory.json', 'cron' => '0 * * * *'],
			'order'     => ['template' => 'environment-provisioning-order.json', 'cron' => ''],
			'status'    => ['template' => 'environment-provisioning-status.json', 'cron' => '*/5 * * * *'],
		],
	];

	/**
	 * Constructor.
	 *
	 * @param ItsmFlowGateway              $gateway           OpenRegister's flow store and object reads.
	 * @param IAppConfig                   $appConfig         Where the set-up is kept.
	 * @param LoggerInterface              $logger            The logger.
	 * @param ConnectionReportService|null $connectionReports Tells integriq what the set-up met.
	 * @param string|null                  $templateDir       Where the flow templates live; tests point it elsewhere.
	 */
	public function __construct(
		private readonly ItsmFlowGateway $gateway,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly ?ConnectionReportService $connectionReports = null,
		private readonly ?string $templateDir = null,
	) {
	}//end __construct()

	/**
	 * What is set up today.
	 *
	 * @return array<string, mixed> Whether the flow engine is there, whether the feed runs, the kinds on
	 *                              offer and the set-up sources by integriq source.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-001-integriq-feeds-environments-without-stackiq-holding-a-credential
	 */
	public function status(): array {
		return [
			'available' => $this->gateway->available(),
			'enabled'   => $this->appConfig->getValueBool(AppIdentity::APP_ID, self::ENABLED_KEY, false),
			'kinds'     => array_keys(self::KINDS),
			'sources'   => $this->sources(),
		];
	}//end status()

	/**
	 * Fill the templates of one kind for one source.
	 *
	 * @param string                                         $kind   The environment kind: instance or self-hosted.
	 * @param array{slug: string, ref: string, host: string} $source The integriq source: its slug (the flows call it),
	 *                                                              its match key (every write carries it) and the
	 *                                                              instance's host name.
	 * @param string                                         $runAs  The user the scheduled runs run as.
	 *
	 * @return array<string, array<string, mixed>> The filled flow documents, by flow key.
	 *
	 * @throws InvalidArgumentException When the kind is unknown or a template is missing.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-001-integriq-feeds-environments-without-stackiq-holding-a-credential
	 */
	public function buildFlows(string $kind, array $source, string $runAs): array {
		if (isset(self::KINDS[$kind]) === false) {
			throw new InvalidArgumentException('Unknown environment kind "' . $kind . '". Choose one of: ' . implode(', ', array_keys(self::KINDS)) . '.');
		}

		$flows = [];
		foreach (self::KINDS[$kind] as $key => $flow) {
			$flows[$key] = (new PlaceholderTemplate())->fill(
				value: $this->template(file: $flow['template']),
				values: [
					'REGISTER'   => self::REGISTER,
					'RUN_AS'     => $runAs,
					'CRON'       => $flow['cron'],
					'SOURCE'     => $source['slug'],
					'SOURCE_REF' => $source['ref'],
					'HOST'       => $source['host'],
				]
			);
		}

		return $flows;
	}//end buildFlows()

	/**
	 * Set up, or set up again, the feed for one integriq source.
	 *
	 * Nothing is saved unless every flow passes preflight. Running it again for
	 * the same source updates the flows it created.
	 *
	 * @param string $kind   The environment kind: instance or self-hosted.
	 * @param string $source The integriq source, by slug, id or uuid.
	 * @param string $runAs  The user the scheduled runs run as.
	 *
	 * @return array<string, mixed> `created`, and either `flows` or `message` (and `blocking`).
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-001-integriq-feeds-environments-without-stackiq-holding-a-credential
	 */
	public function setUp(string $kind, string $source, string $runAs): array {
		$found = $this->preconditions(kind: $kind, source: $source);
		if (is_string($found) === true) {
			return $this->refuse(message: $found);
		}

		try {
			$flows    = $this->buildFlows(kind: $kind, source: $found, runAs: $runAs);
			$blocking = $this->blockingFindings(flows: $flows);
		} catch (Throwable $e) {
			$this->logger->error('[EnvironmentFeedService] Checking the environment flows failed', ['exception' => $e]);
			return $this->refuse(message: 'Nothing was created. The flows could not be checked: ' . $e->getMessage());
		}

		if ($blocking !== []) {
			$entry = (array) (((array) reset($blocking))[0] ?? []);
			return $this->refuse(
				message: 'Nothing was created. OpenRegister refused flow "' . (string) array_key_first($blocking) . '": step '
					. (string) ($entry['step'] ?? '?') . ', ' . (string) ($entry['reason'] ?? 'unknown reason') . '.',
				blocking: $blocking
			);
		}

		$sources = $this->sources();
		$stored  = (array) ($sources[$found['ref']]['flows'] ?? []);
		$saved   = [];
		try {
			foreach ($flows as $key => $flow) {
				$saved[$key] = $this->gateway->saveAndPublish(flow: $flow, uuid: self::storedUuid(stored: $stored, key: $key));
			}
		} catch (Throwable $e) {
			$this->logger->error('[EnvironmentFeedService] Saving the environment flows failed', ['exception' => $e]);
			$this->storeSource(found: $found, kind: $kind, flows: array_merge($stored, $saved));
			return $this->refuse(message: 'Saving the flows failed after ' . count($saved) . ' of ' . count($flows) . ': ' . $e->getMessage());
		}

		$this->storeSource(found: $found, kind: $kind, flows: $saved);
		$this->appConfig->setValueBool(AppIdentity::APP_ID, self::ENABLED_KEY, true);
		$this->connectionReports?->environmentFeedSetUp(
			created: true,
			message: count($saved) . ' flows set up for ' . $found['host'] . '. The first run follows its schedule.'
		);

		return ['created' => true, 'kind' => $kind, 'host' => $found['host'], 'sourceRef' => $found['ref'], 'flows' => $saved];
	}//end setUp()

	/**
	 * What must be there before any flow is built: the engine, a known kind and integriq's source with a host.
	 *
	 * @param string $kind   The environment kind.
	 * @param string $source The integriq source, by slug, id or uuid.
	 *
	 * @return array{slug: string, ref: string, host: string}|string The source's slug, match key and host,
	 *                                                               or why the set-up cannot start.
	 */
	private function preconditions(string $kind, string $source): array|string {
		if ($this->gateway->available() === false) {
			return 'OpenRegister\'s flow engine is not available, so no environment feed can be set up.';
		}

		if (isset(self::KINDS[$kind]) === false) {
			return 'Unknown environment kind "' . $kind . '". Choose one of: ' . implode(', ', array_keys(self::KINDS)) . '.';
		}

		$source = trim($source);
		if ($source === '') {
			return 'Choose the integriq source of the instance.';
		}

		$found = $this->gateway->findObject(register: 'integriq', schema: 'source', id: $source);
		if ($found === null) {
			return 'Integriq has no source "' . $source . '". Add the instance as a source in integriq first.';
		}

		$host = (string) (parse_url(trim((string) ($found['location'] ?? '')), PHP_URL_HOST) ?? '');
		if ($host === '') {
			return 'The integriq source "' . $source . '" has no location with a host name.';
		}

		$slug = (string) ($found['slug'] ?? $source);
		$ref  = (string) ($found['uuid'] ?? $found['id'] ?? $slug);

		return ['slug' => $slug, 'ref' => $ref, 'host' => strtolower($host)];
	}//end preconditions()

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
	private static function storedUuid(array $stored, string $key): ?string {
		$previous = ($stored[$key] ?? null);
		if (is_string($previous) === false || $previous === '') {
			return null;
		}

		return $previous;
	}//end storedUuid()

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
	 * The set-up sources, by match key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function sources(): array {
		$decoded = json_decode($this->appConfig->getValueString(AppIdentity::APP_ID, self::CONFIG_KEY, '{}'), true);
		if (is_array($decoded) === false || is_array($decoded['sources'] ?? null) === false) {
			return [];
		}

		return $decoded['sources'];
	}//end sources()

	/**
	 * Store one source's set-up next to the others.
	 *
	 * @param array{slug: string, ref: string, host: string} $found The source.
	 * @param string                                         $kind  The environment kind.
	 * @param array<string, string>                          $flows The flow uuids by key.
	 *
	 * @return void
	 */
	private function storeSource(array $found, string $kind, array $flows): void {
		$sources = $this->sources();
		$sources[$found['ref']] = [
			'source'  => $found['slug'],
			'host'    => $found['host'],
			'kind'    => $kind,
			'flows'   => $flows,
			'setUpAt' => date(DATE_ATOM),
		];
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::CONFIG_KEY, (string) json_encode(['sources' => $sources]));
	}//end storeSource()

	/**
	 * A refused set-up, reported to the Integrations page.
	 *
	 * @param string               $message  What stopped it.
	 * @param array<string, mixed> $blocking The preflight findings, by flow key.
	 *
	 * @return array<string, mixed> The answer.
	 */
	private function refuse(string $message, array $blocking = []): array {
		$this->connectionReports?->environmentFeedSetUp(created: false, message: $message);

		return ['created' => false, 'message' => $message, 'blocking' => $blocking];
	}//end refuse()
}//end class
