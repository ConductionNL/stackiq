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
		$moved = [];
		foreach ($this->waiting() as $uuid => $request) {
			$patch = $this->advance(uuid: $uuid, request: $request, now: $now);
			if ($patch !== []) {
				$moved[$uuid] = $patch;
			}
		}

		return $moved;
	}//end run()

	/**
	 * The requests to look at: not ready, not failed, and with a reading of the portal stored.
	 *
	 * @return array<string, array<string, mixed>> The stored requests, by uuid.
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
	 */
	public function waiting(): array {
		$query   = ['@self' => ['register' => ProvisioningRequestService::REGISTER, 'schema' => ProvisioningRequestService::SCHEMA], '_limit' => 500];
		$objects = $this->container->get(ObjectServiceInterface::class);
		$result  = $objects->searchObjects(query: $query, _rbac: false, _multitenancy: false);
		if (is_array($result) === false) {
			return [];
		}

		$waiting = [];
		foreach ($result as $entity) {
			if ($entity instanceof ObjectEntityInterface === false) {
				continue;
			}

			$row = (array) ($entity->getObject() ?? []);
			if (in_array(($row['status'] ?? 'requested'), ProvisioningStatus::FINAL, true) === false && empty($row['signals']) === false) {
				$waiting[(string) $entity->getUuid()] = $row;
			}
		}

		return $waiting;
	}//end waiting()

	/**
	 * The reading the status flow stored on a request, with the probe result and the time of this pass.
	 *
	 * An empty Argo reading (no health and no sync) means Argo does not have the application yet.
	 * A pull request number that arrived as a numeric text is read as a number.
	 *
	 * @param array<string, mixed> $request   The stored request, with its signals field.
	 * @param bool|null            $installed What status.php answered, null when unread.
	 * @param DateTimeImmutable    $now       The time of this pass.
	 *
	 * @return ProvisioningSignals
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
	 */
	public function signals(array $request, ?bool $installed, DateTimeImmutable $now): ProvisioningSignals {
		$signals = (array) ($request['signals'] ?? []);
		$filled  = static fn ($value): bool => $value !== null && $value !== '';
		$pr      = array_filter((array) ($signals['pr'] ?? []), $filled);
		if (is_string($pr['number'] ?? null) === true && ctype_digit($pr['number']) === true) {
			$pr['number'] = (int) $pr['number'];
		}

		$argo = array_filter((array) ($signals['argo'] ?? []), $filled);
		if ($argo === []) {
			$argo = null;
		}

		return new ProvisioningSignals(pr: $pr, argo: $argo, installed: $installed, now: $now);
	}//end signals()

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

		if ($response->getStatusCode() !== 200) {
			return false;
		}

		$body = json_decode((string) $response->getBody(), true);

		return is_array($body) === true && ($body['installed'] ?? false) === true;
	}//end installed()

	/**
	 * Move one request on; a failure is logged and the next pass tries again.
	 *
	 * @param string               $uuid    The request uuid.
	 * @param array<string, mixed> $request The stored request.
	 * @param DateTimeImmutable    $now     The time of this pass.
	 *
	 * @return array<string, mixed> The stored patch, empty when nothing changed.
	 */
	private function advance(string $uuid, array $request, DateTimeImmutable $now): array {
		$installed = null;
		if (in_array(($request['status'] ?? 'requested'), self::DEPLOYING, true) === true) {
			$installed = $this->installed(host: (string) ($request['host'] ?? ''));
		}

		try {
			$signals = $this->signals(request: $request, installed: $installed, now: $now);
			return ($this->requests->advance(uuid: $uuid, signals: $signals) ?? []);
		} catch (Throwable $e) {
			$this->logger->warning('[ProvisioningStatusRun] Could not move request '.$uuid.': '.$e->getMessage());
			return [];
		}
	}//end advance()
}//end class
