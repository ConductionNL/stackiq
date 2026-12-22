<?php

/**
 * Federation Service.
 *
 * Cross-instance catalog federation by DELEGATING to OpenCatalogi's proven
 * federation stack (DirectoryService / BroadcastService) for announcing and
 * discovery; a pull reads the peer's own public listing of published entries
 * (OpenCatalogi's public publications API) through {@see PeerCatalogClient}.
 * stackiq contributes only its schema mapping, the merge/provenance
 * semantics, the sync schedule, and the admin controls. When OpenCatalogi is not installed, every entry point
 * degrades to a clean disabled state with a clear message — it never errors.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Federation
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/federated-catalog-sync/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Federation;

use OCA\Stackiq\Kernel\Contracts\FederationServiceInterface;
use OCA\Stackiq\Service\ConnectionReportService;
use OCA\Stackiq\Service\ObjectDataBag;
use OCA\Stackiq\Service\ObjectSaver;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCP\App\IAppManager;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Orchestrates federation by delegating to OpenCatalogi services.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Overall complexity 84 (threshold 50) — the
 * highest in the app. OpenCatalogi is an OPTIONAL runtime dependency, so every delegation point
 * here is wrapped in an app-installed / service-resolvable / shape-of-response guard that has to
 * degrade to a recorded "federation unavailable" instead of fatalling. Much of that guard code is
 * repeated per delegated operation and SHOULD be collapsed behind a single resolver helper;
 * noting that as a deliberate follow-up rather than claiming 84 is a healthy number.
 */
class FederationService implements FederationServiceInterface {
	/**
	 * The OpenCatalogi app id (the hard runtime dependency for federation).
	 */
	public const OPENCATALOGI_APP_ID = 'opencatalogi';

	/**
	 * The catalog object type peer mirrors are merged into (organisation
	 * profiles — the federated catalog unit OpenCatalogi exposes by directory).
	 */
	public const PEER_MIRROR_TYPE = 'organization';

	/**
	 * The pull counters of a pull that changed nothing.
	 */
	private const EMPTY_PULL = ['created' => 0, 'updated' => 0, 'withdrawn' => 0, 'stale' => false];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container (lazy OC/OR lookup).
	 * @param IAppManager $appManager Detects OpenCatalogi availability.
	 * @param FederationConfig $config The federation configuration.
	 * @param FederationMerger $merger The merge/staleness reconciler.
	 * @param ObjectTypeLocatorInterface|null $settingsService Resolves the mirror register/schema (lazy/optional).
	 * @param LoggerInterface $logger Logger.
	 * @param ConnectionReportService|null $connectionReports Tells integriq what a peer change or a pull met.
	 *
	 * @spec openspec/changes/adopt-connection-registry/specs/admin-integrations/spec.md#requirement-req-stackiq-conn-002-a-save-asks-integriq-to-look-again-and-a-run-reports-what-it-met
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
		private readonly FederationConfig $config,
		private readonly FederationMerger $merger,
		private readonly ?ObjectTypeLocatorInterface $settingsService,
		private readonly LoggerInterface $logger,
		private readonly ?ConnectionReportService $connectionReports = null,
	) {
	}//end __construct()

	/**
	 * Whether federation is available — OpenCatalogi installed/enabled AND its
	 * DirectoryService class is loadable.
	 *
	 * @return bool True when federation can run.
	 *
	 * @spec openspec/specs/federated-catalog-sync/spec.md
	 */
	#[Override]
	public function isAvailable(): bool {
		if (in_array(self::OPENCATALOGI_APP_ID, $this->appManager->getInstalledApps(), true) === false) {
			return false;
		}

		return class_exists('OCA\\OpenCatalogi\\Service\\DirectoryService');
	}//end isAvailable()

	/**
	 * Federation status for the admin settings UI.
	 *
	 * Each entry in `peers` is a per-peer status object the settings UI renders:
	 * the peer URL, its catalogue name (the host until a pull names it), the
	 * last successful pull, the number of mirrored objects, the last error, its
	 * consecutive-failure streak, whether it has crossed the stale threshold,
	 * and whether its host passes the SSRF allowlist guard. The top-level
	 * `staleAfter` is the threshold those streaks are compared against.
	 *
	 * @return array{available:bool, enabled:bool, directoryUrl:string,
	 *               registration:array{state:string, reason:string, at:string|null},
	 *               peers:array<int,array{url:string, name:string, lastPulledAt:?string,
	 *               objectCount:int, lastError:?string, failures:int, stale:bool,
	 *               allowed:bool}>, staleAfter:int, message:string}
	 *
	 * @spec openspec/specs/federated-catalog-sync/spec.md
	 * @spec openspec/specs/federated-catalog-sync/spec.md#requirement-mirrored-entries-show-where-they-came-from-req-fed-011
	 */
	#[Override]
	public function getStatus(): array {
		$available = $this->isAvailable();
		$staleAfter = $this->config->getStaleAfterFailures();
		$peers = array_map(fn($peerUrl) => $this->peerStatus(peerUrl: $peerUrl, staleAfter: $staleAfter), array_values($this->config->getPeers()));

		$message = 'Federation unavailable — requires OpenCatalogi';
		if ($available === true) {
			$message = 'Federation available';
		}

		$head = ['available' => $available, 'enabled' => $this->config->isEnabled(), 'staleAfter' => $staleAfter];
		$head += ['directoryUrl' => $this->config->getDirectoryUrl(), 'registration' => $this->config->getRegistration()];
		return $head + ['peers' => $peers, 'message' => $message];
	}//end getStatus()

	/**
	 * The status of one peer: its name, last pull, failure streak and whether it is stale or allowed.
	 *
	 * @param string $peerUrl    The peer directory URL.
	 * @param int    $staleAfter The failure streak after which a peer counts as stale.
	 *
	 * @return array<string, mixed>
	 */
	private function peerStatus(string $peerUrl, int $staleAfter): array {
		$failures = $this->config->getPeerFailures($peerUrl);
		$state = $this->config->getPeerState(peerUrl: $peerUrl);

		return [
			'url' => $peerUrl,
			'name' => $this->peerName(peerUrl: $peerUrl, name: (string)($state['name'] ?? '')),
			'lastPulledAt' => ($state['lastPulledAt'] ?? null),
			'objectCount' => (int)($state['objectCount'] ?? 0),
			'lastError' => ($state['lastError'] ?? null),
			'failures' => $failures,
			'stale' => ($failures >= $staleAfter),
			'allowed' => $this->isPeerHostAllowed(url: $peerUrl),
		];
	}//end peerStatus()

	/**
	 * Switch federation on or off; switching it on announces the instance.
	 *
	 * The outcome of the announce is recorded as the registration the settings
	 * show: registered, unavailable (OpenCatalogi missing) or failed with the
	 * reason. Switching off records `off`. Integriq is told the new state.
	 *
	 * @param bool $enabled Whether federation is on.
	 *
	 * @return array<string, mixed> The status after the switch, as getStatus() gives it.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $enabled is the value the switch sets, not a mode
	 *
	 * @spec openspec/specs/federated-catalog-sync/spec.md#requirement-instance-registers-with-an-opencatalogi-directory
	 * @spec openspec/changes/archive/2026-11-30-capability-rows-the-code-does-not-yet-meet/tasks.md#task-21-switch-federation-on-in-the-exchange-settings-and-show-the-registration-status
	 */
	#[Override]
	public function setEnabled(bool $enabled): array {
		$this->config->setEnabled(enabled: $enabled);
		$registration = ['state' => 'off', 'reason' => ''];
		if ($enabled === true) {
			$registration = $this->announceRegistration();
		}

		$this->config->setRegistration(state: $registration['state'], reason: $registration['reason'], at: gmdate('Y-m-d\TH:i:sP'));
		$status = $this->getStatus();
		$this->connectionReports?->federationPeersChanged(status: $status);

		return $status;
	}//end setEnabled()

	/**
	 * Announce this instance and read the registration state it ends in.
	 *
	 * @return array{state: string, reason: string} The state, and the reason unless it registered.
	 */
	private function announceRegistration(): array {
		$announced = $this->announce();
		$state     = $this->registrationState(announced: $announced);
		if ($state === 'registered') {
			return ['state' => $state, 'reason' => ''];
		}

		return ['state' => $state, 'reason' => $announced['reason']];
	}//end announceRegistration()

	/**
	 * The registration state an announce result stands for.
	 *
	 * @param array{ok: bool, reason: string} $announced The result of announce().
	 *
	 * @return string registered, unavailable or failed.
	 *
	 * @spec openspec/specs/federated-catalog-sync/spec.md#requirement-instance-registers-with-an-opencatalogi-directory
	 */
	private function registrationState(array $announced): string {
		if ($announced['ok'] === true) {
			return 'registered';
		}

		if ($announced['reason'] === 'OpenCatalogi unavailable') {
			return 'unavailable';
		}

		return 'failed';
	}//end registrationState()

	/**
	 * Add a peer to the federation allowlist (idempotent).
	 *
	 * SSRF-guards the host before persisting so a private/loopback peer can only
	 * be added when explicitly allowlisted via `local_federation_hosts`.
	 *
	 * @param string $peerUrl The peer base URL.
	 *
	 * A new peer asks integriq to resolve the federation connection again
	 * (adopt-connection-registry).
	 *
	 * @return array{ok:bool, reason:string} Result for the settings UI.
	 *
	 * @spec openspec/specs/federated-catalog-sync/spec.md
	 * @spec openspec/changes/adopt-connection-registry/specs/admin-integrations/spec.md#requirement-req-stackiq-conn-002-a-save-asks-integriq-to-look-again-and-a-run-reports-what-it-met
	 */
	#[Override]
	public function addPeer(string $peerUrl): array {
		$peerUrl = trim($peerUrl);
		$refusal = $this->peerRefusal(peerUrl: $peerUrl);
		if ($refusal !== null) {
			return ['ok' => false, 'reason' => $refusal];
		}

		$peers = $this->config->getPeers();
		if (in_array($peerUrl, $peers, true) === true) {
			return ['ok' => true, 'reason' => 'peer already present'];
		}

		$peers[] = $peerUrl;
		$this->config->setPeers(array_values($peers));
		$this->connectionReports?->federationPeersChanged(status: $this->getStatus());
		return ['ok' => true, 'reason' => 'peer added'];
	}//end addPeer()

	/**
	 * Why a peer URL may not be added, or null when it may.
	 *
	 * @param string $peerUrl The trimmed peer URL.
	 *
	 * @return string|null The reason.
	 */
	private function peerRefusal(string $peerUrl): ?string {
		if ($peerUrl === '') {
			return 'peer url is required';
		}

		if ($this->isPeerHostAllowed(url: $peerUrl) === false) {
			return 'peer host blocked by SSRF guard';
		}

		return null;
	}//end peerRefusal()

	/**
	 * Remove a peer from the federation allowlist and clear its failure streak.
	 *
	 * @param string $peerUrl The peer base URL.
	 *
	 * A removed peer asks integriq to resolve the federation connection again
	 * (adopt-connection-registry).
	 *
	 * @return array{ok:bool, reason:string} Result for the settings UI.
	 *
	 * @spec openspec/specs/federated-catalog-sync/spec.md
	 * @spec openspec/changes/adopt-connection-registry/specs/admin-integrations/spec.md#requirement-req-stackiq-conn-002-a-save-asks-integriq-to-look-again-and-a-run-reports-what-it-met
	 */
	#[Override]
	public function removePeer(string $peerUrl): array {
		$peerUrl = trim($peerUrl);
		$peers = $this->config->getPeers();
		$filtered = array_values(array_filter($peers, static fn (string $peer): bool => $peer !== $peerUrl));
		if (count($filtered) === count($peers)) {
			return ['ok' => false, 'reason' => 'peer not found'];
		}

		$this->config->setPeers($filtered);
		$this->config->setPeerFailures($peerUrl, 0);
		$this->config->setPeerState(peerUrl: $peerUrl, changes: null);
		$this->connectionReports?->federationPeersChanged(status: $this->getStatus());
		return ['ok' => true, 'reason' => 'peer removed'];
	}//end removePeer()

	/**
	 * Announce this instance's catalog to the configured directory.
	 *
	 * Delegates to OpenCatalogi's BroadcastService. No-ops cleanly (returns a
	 * reason) when OpenCatalogi is missing or federation is disabled.
	 *
	 * @return array{ok:bool, reason:string}
	 *
	 * @spec openspec/specs/federated-catalog-sync/spec.md
	 */
	#[Override]
	public function announce(): array {
		if ($this->config->isEnabled() === false) {
			return ['ok' => false, 'reason' => 'federation disabled'];
		}

		if ($this->isAvailable() === false) {
			$this->logger->info('[Federation] announce skipped — OpenCatalogi unavailable');
			return ['ok' => false, 'reason' => 'OpenCatalogi unavailable'];
		}

		return $this->broadcastDirectory();
	}//end announce()

	/**
	 * Broadcast the directory URL through OpenCatalogi.
	 *
	 * @return array{ok: bool, reason: string} The outcome.
	 */
	private function broadcastDirectory(): array {
		try {
			$broadcast = $this->container->get('OCA\\OpenCatalogi\\Service\\BroadcastService');
			$broadcast->broadcast($this->config->getDirectoryUrl());
			return ['ok' => true, 'reason' => 'announced'];
		} catch (\Throwable $e) {
			$this->logger->error('[Federation] announce failed', ['error' => $e->getMessage()]);
			return ['ok' => false, 'reason' => $e->getMessage()];
		}
	}//end broadcastDirectory()

	/*
	 * NO federation-specific publish entry point lives here, deliberately.
	 *
	 * `publishEntryForFederation()` used to sit at this spot: a pass-through to
	 * `PublicationService::publish()` with ZERO production callers (only two
	 * unit tests that constructed FederationService and called it directly).
	 * Gate 57 (orphaned-write-capability) named it, and tracing the callers
	 * showed the capability itself is NOT missing — it is live through
	 * `PublicationController::publish()`, routed as `publication#publish`
	 * (`PUT /api/publication/{objectType}/{uuid}/publish`, appinfo/routes.php),
	 * which calls the SAME `PublicationService::publish()` behind a per-object
	 * `authorizeEntry()` IDOR guard and additionally honours the optional
	 * ISO-8601 `$when` argument the wrapper silently dropped.
	 *
	 * Federation therefore has nothing of its own to publish: it consumes the
	 * result of that one publish model, because visibility is enforced by the
	 * OpenRegister public RBAC read gate
	 * `{group:public, match:{publicatiedatum:{$lte:$now}}}` — the same rule that
	 * governs anonymous open-data reads. Re-adding a second, guardless publish
	 * seam here would duplicate a live capability and weaken it.
	 */

	/**
	 * Discover peer catalogs from the configured directory.
	 *
	 * Delegates to OpenCatalogi's DirectoryService. Returns an empty list (with
	 * a reason) when OpenCatalogi is missing.
	 *
	 * @return array{ok:bool, reason:string, peers:array<int,array<string,mixed>>}
	 *
	 * @spec openspec/specs/federated-catalog-sync/spec.md
	 */
	public function discoverPeers(): array {
		if ($this->isAvailable() === false) {
			return ['ok' => false, 'reason' => 'OpenCatalogi unavailable', 'peers' => []];
		}

		try {
			$directory = $this->container->get('OCA\\OpenCatalogi\\Service\\DirectoryService');
			$listing = $directory->getDirectory([]);
			// The listing's results when it has them, else the listing itself, else nothing.
			$peers = array_values(array_filter([$listing['results'] ?? null, $listing], 'is_array'))[0] ?? [];
			return ['ok' => true, 'reason' => 'ok', 'peers' => $peers];
		} catch (\Throwable $e) {
			$this->logger->error('[Federation] discoverPeers failed', ['error' => $e->getMessage()]);
			return ['ok' => false, 'reason' => $e->getMessage(), 'peers' => []];
		}
	}//end discoverPeers()

	/**
	 * Pull all subscribed peers and reconcile their catalogs into local mirrors.
	 *
	 * Iterates the `federation_peers` allowlist; each peer is pulled
	 * independently so one unreachable peer cannot block the rest. Returns a
	 * per-peer result summary for logging / the admin UI.
	 *
	 * Tells integriq what the pull met, from the Pull now button and from
	 * FederationSyncJob alike (adopt-connection-registry).
	 *
	 * @return array{ok:bool, reason:string, peers:array<int,array<string,mixed>>}
	 *
	 * @spec openspec/specs/federated-catalog-sync/spec.md
	 * @spec openspec/changes/adopt-connection-registry/specs/admin-integrations/spec.md#requirement-req-stackiq-conn-002-a-save-asks-integriq-to-look-again-and-a-run-reports-what-it-met
	 */
	#[Override]
	public function pullAllPeers(): array {
		$result = $this->pullEveryPeer();
		$this->connectionReports?->federationPulled(pull: $result);

		return $result;
	}//end pullAllPeers()

	/**
	 * Pull one subscribed peer, from its action menu in the peers table.
	 *
	 * Refuses, like a pull of all peers, while federation is off or OpenCatalogi
	 * is missing, and refuses a peer that is not subscribed, so the endpoint
	 * never fetches an address an administrator did not add. The answer has
	 * the shape of {@see pullAllPeers()} with this one peer. It does not report
	 * to integriq: one peer's answer says nothing about the connection as a
	 * whole, and the next full pull reports it.
	 *
	 * @param string $peerUrl The subscribed peer's base URL.
	 *
	 * @return array{ok:bool, reason:string, peers:array<int,array<string,mixed>>}
	 *
	 * @spec openspec/specs/federated-catalog-sync/spec.md
	 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/tasks.md#2-1
	 */
	#[Override]
	public function pullOnePeer(string $peerUrl): array {
		$peerUrl = trim($peerUrl);
		if ($this->config->isEnabled() === false) {
			return ['ok' => false, 'reason' => 'federation disabled', 'peers' => []];
		}

		if ($this->isAvailable() === false) {
			return ['ok' => false, 'reason' => 'OpenCatalogi unavailable', 'peers' => []];
		}

		if (in_array($peerUrl, $this->config->getPeers(), true) === false) {
			return ['ok' => false, 'reason' => 'peer not found', 'peers' => []];
		}

		return ['ok' => true, 'reason' => 'ok', 'peers' => [['peer' => $peerUrl] + $this->pullPeer(peerUrl: $peerUrl)]];
	}//end pullOnePeer()

	/**
	 * Pull every subscribed peer, one at a time.
	 *
	 * @return array{ok:bool, reason:string, peers:array<int,array<string,mixed>>}
	 *
	 * @spec openspec/specs/federated-catalog-sync/spec.md
	 */
	private function pullEveryPeer(): array {
		if ($this->config->isEnabled() === false) {
			return ['ok' => false, 'reason' => 'federation disabled', 'peers' => []];
		}

		if ($this->isAvailable() === false) {
			return ['ok' => false, 'reason' => 'OpenCatalogi unavailable', 'peers' => []];
		}

		$results = [];
		foreach ($this->config->getPeers() as $peerUrl) {
			$results[] = ['peer' => $peerUrl] + $this->pullPeer(peerUrl: $peerUrl);
		}

		return ['ok' => true, 'reason' => 'ok', 'peers' => $results];
	}//end pullEveryPeer()

	/**
	 * Pull one peer's published catalog and reconcile it into local mirrors.
	 *
	 * Steps: (1) SSRF-guard the peer host; (2) fetch the peer's published
	 * entries from its public listing over HTTP ({@see PeerCatalogClient});
	 * (3) load the locally-stored mirrors of THIS peer; (4) compute a
	 * create/update/withdraw plan via {@see FederationMerger}; (5) apply it via
	 * the OpenRegister ObjectService abstraction (ADR-022). On a failed fetch the
	 * peer's consecutive-failure count increments and, past the threshold, its
	 * mirrors are marked stale (never silently deleted). A successful pull clears
	 * the failure streak and any stale flags.
	 *
	 * @param string $peerUrl The peer base URL (provenance instance).
	 *
	 * Every outcome is recorded on the peer's state for the peers table: a
	 * blocked host and a failed fetch as its last error, a successful pull as
	 * its name, time and object count.
	 *
	 * @return array{ok:bool, reason:string, created:int, updated:int, withdrawn:int, stale:bool}
	 *
	 * @spec openspec/specs/federated-catalog-sync/spec.md
	 * @spec openspec/specs/federated-catalog-sync/spec.md#requirement-a-pull-reads-the-peers-own-published-catalogue-req-fed-010
	 * @spec openspec/specs/federated-catalog-sync/spec.md#requirement-mirrored-entries-show-where-they-came-from-req-fed-011
	 */
	public function pullPeer(string $peerUrl): array {
		if ($this->isPeerHostAllowed(url: $peerUrl) === false) {
			$this->config->setPeerState(peerUrl: $peerUrl, changes: ['lastError' => 'blocked']);
			return ['ok' => false, 'reason' => 'peer host blocked by SSRF guard'] + self::EMPTY_PULL;
		}

		$fetch = $this->fetchPeerCatalog(peerUrl: $peerUrl);
		if ($fetch['ok'] === false) {
			$this->config->setPeerState(peerUrl: $peerUrl, changes: ['lastError' => $fetch['reason']]);
			return $this->recordPullFailure(peerUrl: $peerUrl, reason: $fetch['reason']) + ['ok' => false, 'reason' => $fetch['reason']];
		}

		return $this->reconcilePeer(peerUrl: $peerUrl, fetch: $fetch);
	}//end pullPeer()

	/**
	 * Reconcile a fetched peer catalog into the local mirrors and record the success.
	 *
	 * @param string $peerUrl The peer base URL.
	 * @param array  $fetch   The successful fetch result.
	 *
	 * @return array{ok:bool, reason:string, created:int, updated:int, withdrawn:int, stale:bool}
	 *
	 * @spec openspec/specs/federated-catalog-sync/spec.md
	 */
	private function reconcilePeer(string $peerUrl, array $fetch): array {
		$target = $this->resolveMirrorTarget();
		$objectService = $this->getObjectService();
		$missing = ['mirror register/schema not configured' => $target === null, 'ObjectService unavailable' => $objectService === null];
		$reason = array_search(true, $missing, true);
		if ($reason !== false) {
			return ['ok' => false, 'reason' => $reason] + self::EMPTY_PULL;
		}

		$peer = ['url' => $peerUrl, 'organisation' => (string)($fetch['organisation'] ?? $peerUrl), 'syncedAt' => gmdate('Y-m-d\TH:i:sP')];
		$plan = $this->merger->plan(peer: $peer, peerEntries: $fetch['entries'], localMirrors: $this->loadPeerMirrors(peerUrl: $peerUrl, target: $target));
		$applied = $this->applyPlan(objectService: $objectService, target: $target, plan: $plan);

		// Successful pull un-stales surviving mirrors (recordPullSuccess clears the failure streak).
		$this->clearStaleMirrors(objectService: $objectService, target: $target, peerUrl: $peerUrl);
		$this->recordPullSuccess(peer: $peer, entries: $fetch['entries']);

		return ['ok' => true, 'reason' => 'pulled'] + $applied + ['stale' => false];
	}//end reconcilePeer()

	/**
	 * Applies the creates, updates and withdrawals of a merge plan and counts each.
	 *
	 * @param object $objectService The OpenRegister object service.
	 * @param array  $target        The mirror register and schema.
	 * @param array  $plan          The merge plan: create, update and withdraw lists.
	 *
	 * @return array{created: int, updated: int, withdrawn: int} The counts.
	 */
	private function applyPlan(object $objectService, array $target, array $plan): array {
		return [
			'created' => $this->applyMirrors(objectService: $objectService, target: $target, mirrors: $plan['create'], uuidKey: null),
			'updated' => $this->applyMirrors(objectService: $objectService, target: $target, mirrors: $plan['update'], uuidKey: 'id'),
			'withdrawn' => $this->applyMirrors(objectService: $objectService, target: $target, mirrors: $plan['withdraw'], uuidKey: 'id'),
		];
	}//end applyPlan()

	/**
	 * Fetch a peer's published catalog entries from its own public listing.
	 *
	 * OpenCatalogi's DirectoryService answers this instance's directory, not
	 * the peer's catalogue, so the pull reads the peer directly through
	 * {@see PeerCatalogClient}, resolved from the container like the other
	 * collaborators. Only published entries are returned: the peer's public
	 * listing is governed by its own `publicatiedatum<=$now` gate.
	 *
	 * @param string $peerUrl The peer base URL.
	 *
	 * @return array{ok:bool, reason:string, organisation:?string, entries:array<int,array<string,mixed>>}
	 *
	 * @spec openspec/specs/federated-catalog-sync/spec.md#requirement-a-pull-reads-the-peers-own-published-catalogue-req-fed-010
	 */
	private function fetchPeerCatalog(string $peerUrl): array {
		$unavailable = ['ok' => false, 'reason' => 'peer catalogue client unavailable', 'organisation' => null, 'entries' => []];
		try {
			$client = $this->container->get(PeerCatalogClient::class);
		} catch (\Throwable $e) {
			$this->logger->error('[Federation] peer catalogue client unavailable', ['error' => $e::class]);
			return $unavailable;
		}

		if ($client instanceof PeerCatalogClient === false) {
			return $unavailable;
		}

		return $client->fetch(peerUrl: $peerUrl);
	}//end fetchPeerCatalog()

	/**
	 * A peer's display name: the recorded catalogue name, else its host.
	 *
	 * @param string $peerUrl The peer base URL.
	 * @param string $name    The recorded name ('' when none).
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/federated-catalog-sync/spec.md#requirement-mirrored-entries-show-where-they-came-from-req-fed-011
	 */
	private function peerName(string $peerUrl, string $name): string {
		if ($name !== '' && $name !== $peerUrl) {
			return $name;
		}

		$host = parse_url($peerUrl, PHP_URL_HOST);
		if (is_string($host) === true && $host !== '') {
			return $host;
		}

		return $peerUrl;
	}//end peerName()

	/**
	 * Record a successful pull on the peer's state: its catalogue name, the
	 * moment, the number of mirrored objects, and no error.
	 *
	 * @param array{url: string, organisation: string, syncedAt: string} $peer    The pulled peer.
	 * @param array<int,array<string,mixed>>                             $entries The peer's published entries.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/federated-catalog-sync/spec.md#requirement-mirrored-entries-show-where-they-came-from-req-fed-011
	 */
	private function recordPullSuccess(array $peer, array $entries): void {
		$this->config->setPeerFailures($peer['url'], 0);
		$count = $this->merger->countMergeable(peerEntries: $entries);
		$changes = ['name' => $peer['organisation'], 'lastPulledAt' => $peer['syncedAt'], 'objectCount' => $count, 'lastError' => null];
		$this->config->setPeerState(peerUrl: $peer['url'], changes: $changes);
	}//end recordPullSuccess()

	/**
	 * Record a failed pull: increment the peer's failure streak and, past the
	 * configured threshold, mark its mirrors stale (surfaced, never deleted).
	 *
	 * @param string $peerUrl The peer base URL.
	 * @param string $reason The failure reason (logging).
	 *
	 * @return array{created:int, updated:int, withdrawn:int, stale:bool}
	 */
	private function recordPullFailure(string $peerUrl, string $reason): array {
		$failures = ($this->config->getPeerFailures($peerUrl) + 1);
		$this->config->setPeerFailures($peerUrl, $failures);

		$stale = $this->merger->isStale($failures, $this->config->getStaleAfterFailures());
		if ($stale === true) {
			$target = $this->resolveMirrorTarget();
			$objectService = $this->getObjectService();
			if ($target !== null && $objectService !== null) {
				$this->staleMirrors(objectService: $objectService, target: $target, peerUrl: $peerUrl);
			}

			$context = ['peer' => $peerUrl, 'failures' => $failures, 'reason' => $reason];
			$this->logger->warning('[Federation] peer marked stale after consecutive failures', $context);
		}

		return ['created' => 0, 'updated' => 0, 'withdrawn' => 0, 'stale' => $stale];
	}//end recordPullFailure()

	/**
	 * Load the locally-stored mirrors of a single peer (this peer's mirrors only).
	 *
	 * @param string $peerUrl The peer base URL.
	 * @param array{register:int,schema:int} $target The mirror register/schema.
	 *
	 * @return array<int,array<string,mixed>> The peer's local mirror data bags.
	 */
	private function loadPeerMirrors(string $peerUrl, array $target): array {
		$objectService = $this->getObjectService();

		try {
			$query = ['@self' => ['register' => $target['register'], 'schema' => $target['schema']], '_source.instance' => $peerUrl, '_limit' => 1000];
			// Without an ObjectService there is no list to read, so no mirrors.
			$objects = $objectService?->searchObjects(query: $query, _rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			$this->logger->error('[Federation] mirror load failed', ['peer' => $peerUrl, 'error' => $e->getMessage()]);
			return [];
		}

		// A search that did not answer with a list yields no mirrors.
		$rows = array_merge(...array_filter([$objects], 'is_array'));
		$bags = array_map(static fn($object) => (new ObjectDataBag())->fromItem(object: $object), $rows);
		$ofPeer = fn($data) => $this->isPeerSourced(objectData: $data) === true && ($data['_source']['instance'] ?? null) === $peerUrl;
		return array_values(array_filter($bags, $ofPeer));
	}//end loadPeerMirrors()

	/**
	 * Apply a list of mirror data bags via ObjectService::saveObject.
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param array{register:int,schema:int} $target The mirror register/schema.
	 * @param array<int,array<string,mixed>> $mirrors The mirror data bags.
	 * @param string|null $uuidKey Data key holding the existing uuid (null = create).
	 *
	 * @return int The count of successfully applied mirrors.
	 */
	private function applyMirrors(object $objectService, array $target, array $mirrors, ?string $uuidKey): int {
		$count = 0;
		foreach ($mirrors as $mirror) {
			$uuid = '';
			if ($uuidKey !== null) {
				$uuid = (string)($mirror[$uuidKey] ?? '');
			}

			try {
				(new ObjectSaver())->save(
					objectService: $objectService,
					object: $mirror,
					register: $target['register'],
					schema: $target['schema'],
					uuid: $uuid
				);
				$count++;
			} catch (\Throwable $e) {
				$this->logger->error('[Federation] mirror save failed', ['error' => $e->getMessage()]);
			}
		}

		return $count;
	}//end applyMirrors()

	/**
	 * Mark every mirror of a peer stale (failure threshold reached).
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param array{register:int,schema:int} $target The mirror register/schema.
	 * @param string $peerUrl The peer base URL.
	 *
	 * @return void
	 */
	private function staleMirrors(object $objectService, array $target, string $peerUrl): void {
		foreach ($this->loadPeerMirrors(peerUrl: $peerUrl, target: $target) as $mirror) {
			$staled = $this->merger->applyStale(mirror: $mirror, stale: true);
			$this->applyMirrors(
				objectService: $objectService,
				target: $target,
				mirrors: [$staled],
				uuidKey: 'id'
			);
		}
	}//end staleMirrors()

	/**
	 * Clear the stale flag on every surviving mirror of a peer (healthy pull).
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param array{register:int,schema:int} $target The mirror register/schema.
	 * @param string $peerUrl The peer base URL.
	 *
	 * @return void
	 */
	private function clearStaleMirrors(object $objectService, array $target, string $peerUrl): void {
		foreach ($this->loadPeerMirrors(peerUrl: $peerUrl, target: $target) as $mirror) {
			if (($mirror['_source']['stale'] ?? false) !== true) {
				continue;
			}

			if (($mirror['_source']['withdrawn'] ?? false) === true) {
				// Withdrawn mirrors stay stale by design.
				continue;
			}

			$fresh = $this->merger->applyStale(mirror: $mirror, stale: false);
			$this->applyMirrors(
				objectService: $objectService,
				target: $target,
				mirrors: [$fresh],
				uuidKey: 'id'
			);
		}
	}//end clearStaleMirrors()

	/**
	 * Resolve the register/schema the peer mirrors live in.
	 *
	 * @return array{register:int, schema:int}|null The target, or null when unconfigured.
	 */
	private function resolveMirrorTarget(): ?array {
		if ($this->settingsService === null) {
			return null;
		}

		$register = $this->settingsService->getRegisterIdForObjectType(self::PEER_MIRROR_TYPE);
		$schema = $this->settingsService->getSchemaIdForObjectType(self::PEER_MIRROR_TYPE);
		if ($register === null || $schema === null) {
			return null;
		}

		return ['register' => (int)$register, 'schema' => (int)$schema];
	}//end resolveMirrorTarget()

	/**
	 * Get the OpenRegister ObjectService from the DI container.
	 *
	 * @return object|null The object service, or null when OR is absent.
	 */
	private function getObjectService(): ?object {
		try {
			return $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		} catch (\Throwable $e) {
			$this->logger->error('[Federation] ObjectService unavailable', ['error' => $e->getMessage()]);
			return null;
		}
	}//end getObjectService()

	/**
	 * Whether an object is a foreign (peer-sourced) entry and therefore
	 * read-only in this instance. An entry carrying a `_source.instance` that
	 * is not this instance MUST refuse local mutation.
	 *
	 * @param array<string,mixed> $objectData The object data bag.
	 *
	 * @return bool True when the object is peer-sourced (read-only).
	 *
	 * @spec openspec/specs/federated-catalog-sync/spec.md
	 */
	public function isPeerSourced(array $objectData): bool {
		$source = $objectData['_source'] ?? null;
		if (is_array($source) === false) {
			return false;
		}

		$instance = $source['instance'] ?? null;
		return is_string($instance) && trim($instance) !== '';
	}//end isPeerSourced()

	/**
	 * Whether a peer host passes the SSRF guard for federation.
	 *
	 * Private/loopback hosts are blocked unless explicitly allowlisted via
	 * `local_federation_hosts` (mirrors the OpenCatalogi semantics for
	 * local/test federation).
	 *
	 * @param string $url The peer base URL.
	 *
	 * @return bool True when the host is allowed.
	 *
	 * @spec openspec/specs/federated-catalog-sync/spec.md
	 */
	public function isPeerHostAllowed(string $url): bool {
		$host = parse_url($url, PHP_URL_HOST);
		if (is_string($host) === false || $host === '') {
			return false;
		}

		$allowlist = $this->config->getLocalFederationHosts();
		if (in_array($host, $allowlist, true) === true) {
			return true;
		}

		return $this->isPublicHost(host: $host);
	}//end isPeerHostAllowed()

	/**
	 * Whether a non-allowlisted host is neither a private/loopback name nor a private address.
	 *
	 * @param string $host The peer host name or address
	 *
	 * @return bool True when the host is public
	 */
	private function isPublicHost(string $host): bool {
		// Block obvious private/loopback hosts when not allowlisted.
		if ($host === 'localhost' || str_ends_with($host, '.local') === true) {
			return false;
		}

		$ipAddress = filter_var($host, FILTER_VALIDATE_IP);
		if ($ipAddress !== false) {
			return filter_var($ipAddress, FILTER_VALIDATE_IP, (FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) !== false;
		}

		return true;
	}//end isPublicHost()
}//end class
