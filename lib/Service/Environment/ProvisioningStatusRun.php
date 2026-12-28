<?php

/**
 * Provisioning status run.
 *
 * Moves every waiting provisioning request on from its stored portal reading and a status.php probe.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One pass of the status job (design D2): the status flow stored the portal's pull request and Argo reading
 * on each request; this pass adds what the new environment's status.php answers and lets
 * ProvisioningRequestService::advance() decide and store the next status.
 *
 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
 */
class ProvisioningStatusRun {

	/**
	 * Seconds the status.php probe may take.
	 */
	public const TIMEOUT = 10;

	/**
	 * The statuses in which the environment can already answer, so status.php is worth asking.
	 */
	private const DEPLOYING = ['approved', 'syncing'];

	/**
	 * How many requests one read takes; a run reads page after page until a page is short.
	 */
	private const PAGE_SIZE = 500;

	/**
	 * A ceiling on the pages of one run, so a service that ignores the page never loops for ever.
	 */
	private const MAX_PAGES = 100;

	/**
	 * The time of the current pass, set by run().
	 *
	 * @var DateTimeImmutable
	 */
	private DateTimeImmutable $now;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface         $container     Gives OpenRegister's object service, read as the system.
	 * @param ProvisioningRequestService $requests      Advances a request and stores the patch.
	 * @param IClientService             $clientService The HTTP client for the status.php probe.
	 * @param ProbeAddressGuard          $guard         Refuses addresses that are not public.
	 * @param LoggerInterface            $logger        Logs a request that could not be moved.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ProvisioningRequestService $requests,
		private readonly IClientService $clientService,
		private readonly ProbeAddressGuard $guard,
		private readonly LoggerInterface $logger,
	) {
		$this->now = new DateTimeImmutable();
	}//end __construct()

	/**
	 * Move every waiting request on.
	 *
	 * @param DateTimeImmutable $now The time of this pass.
	 *
	 * @return array<string, array<string, mixed>> The patch stored per request uuid; requests that did not move are left out.
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
	 */
	public function run(DateTimeImmutable $now): array {
		$this->now = $now;
		$moved     = [];
		foreach ($this->waiting() as $uuid => $request) {
			$moved[$uuid] = $this->advance(uuid: $uuid, request: $request);
		}

		return array_filter($moved);
	}//end run()

	/**
	 * The requests to look at: not ready, not failed, and with a reading of the portal stored.
	 *
	 * @return array<string, array<string, mixed>> The stored requests, by uuid.
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
	 */
	public function waiting(): array {
		$waiting = [];
		foreach ($this->entities() as $entity) {
			$row = (array) ($entity->getObject() ?? []);
			if (in_array(($row['status'] ?? 'requested'), ProvisioningStatus::FINAL, true) === false && empty($row['signals']) === false) {
				$waiting[(string) $entity->getUuid()] = $row;
			}
		}

		return $waiting;
	}//end waiting()

	/**
	 * The pull request and Argo reading the status flow stored on a request.
	 *
	 * Empty fields are no signal: an Argo reading without health or sync means Argo does not have the
	 * application yet (null). A pull request number that arrived as a numeric text is read as a number.
	 *
	 * @param array<string, mixed> $request The stored request, with its signals field.
	 *
	 * @return array{pr: array<string, mixed>, argo: array<string, mixed>|null}
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
	 */
	public function reading(array $request): array {
		$signals = (array) ($request['signals'] ?? []);
		$filled  = static fn ($value): bool => $value !== null && $value !== '';
		$pr      = array_filter((array) ($signals['pr'] ?? []), $filled);
		if (is_string($pr['number'] ?? null) === true && ctype_digit($pr['number']) === true) {
			$pr['number'] = (int) $pr['number'];
		}

		$argo = array_filter((array) ($signals['argo'] ?? []), $filled);

		return ['pr' => $pr, 'argo' => (array_filter([$argo])[0] ?? null)];
	}//end reading()

	/**
	 * What status.php on the host answers: true when installed, false when it answers otherwise, null when unread.
	 *
	 * @param string $host The environment's host name.
	 *
	 * @return boolean|null
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
	 */
	public function installed(string $host): ?bool {
		$url = 'https://'.$host.'/status.php';
		if ($host === '' || $this->guard->refusal(url: $url) !== null) {
			return null;
		}

		try {
			$response = $this->clientService->newClient()->get($url, ['timeout' => self::TIMEOUT, 'connect_timeout' => self::TIMEOUT, 'http_errors' => false]);
		} catch (Throwable) {
			return null;
		}

		return $this->saysInstalled(response: $response);
	}//end installed()

	/**
	 * Whether a status.php answer says the instance is installed.
	 *
	 * @param IResponse $response The answer.
	 *
	 * @return boolean
	 */
	private function saysInstalled(IResponse $response): bool {
		$body = json_decode((string) $response->getBody(), true);

		return $response->getStatusCode() === 200 && is_array($body) === true && ($body['installed'] ?? false) === true;
	}//end saysInstalled()

	/**
	 * The stored provisioning requests, read as the system.
	 *
	 * @return list<ObjectEntityInterface>
	 */
	private function entities(): array {
		$entities = [];
		for ($page = 1; $page <= self::MAX_PAGES; $page++) {
			$result = $this->openPage(page: $page);
			$found  = array_filter($result, static fn ($entity): bool => $entity instanceof ObjectEntityInterface);
			$entities = array_merge($entities, array_values($found));
			if (count($result) < self::PAGE_SIZE) {
				break;
			}
		}

		return $entities;
	}//end entities()

	/**
	 * One page of the requests that are still open.
	 *
	 * @param int $page The page number, from 1.
	 *
	 * @return array<int, mixed> The rows of the page, empty when the search answers otherwise.
	 */
	private function openPage(int $page): array {
		$query  = [
			'@self'  => ['register' => ProvisioningRequestService::REGISTER, 'schema' => ProvisioningRequestService::SCHEMA],
			'status' => ProvisioningStatus::OPEN,
			'_limit' => self::PAGE_SIZE,
			'_page'  => $page,
		];
		$result = $this->container->get(ObjectServiceInterface::class)->searchObjects(query: $query, _rbac: false, _multitenancy: false);

		if (is_array($result) === false) {
			return [];
		}

		return $result;
	}//end openPage()

	/**
	 * Move one request on; a failure is logged and the next pass tries again.
	 *
	 * @param string               $uuid    The request uuid.
	 * @param array<string, mixed> $request The stored request.
	 *
	 * @return array<string, mixed> The stored patch, empty when nothing changed.
	 */
	private function advance(string $uuid, array $request): array {
		$installed = null;
		if (in_array(($request['status'] ?? 'requested'), self::DEPLOYING, true) === true) {
			$installed = $this->installed(host: (string) ($request['host'] ?? ''));
		}

		try {
			$signals = new ProvisioningSignals(...$this->reading(request: $request), installed: $installed, now: $this->now);
			return ($this->requests->advance(uuid: $uuid, signals: $signals) ?? []);
		} catch (Throwable $e) {
			$this->logger->warning('[ProvisioningStatusRun] Could not move request '.$uuid.': '.$e->getMessage());
			return [];
		}
	}//end advance()
}//end class
