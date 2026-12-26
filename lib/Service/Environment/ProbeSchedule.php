<?php

/**
 * Stackiq probe schedule.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Environment
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Which environments the probe job calls this run (design D3, D4): those with an
 * unpaused probe whose last result is older than its interval, oldest first, at
 * most a fixed number per run. An environment fed by an integriq source
 * (source instance or platform, with a sourceRef) already gets workplace
 * results, so it is skipped to keep one producer per environment.
 *
 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
 */
class ProbeSchedule {

	/**
	 * How many probes one run takes at most.
	 */
	public const PER_RUN = 20;

	/**
	 * How many rows one read takes.
	 */
	private const LIMIT = 1000;

	/**
	 * Set the collaborators.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister's object service.
	 * @param ProbeCheck         $check     Decides whether a probe is due.
	 * @param LoggerInterface    $logger    Logs a read that failed.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ProbeCheck $check,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The environments whose probe is due now, oldest result first.
	 *
	 * @param DateTimeImmutable $now Now.
	 *
	 * @return list<array<string, mixed>> Environment rows with their uuid.
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
	 */
	public function due(DateTimeImmutable $now): array {
		$last = $this->lastChecks();
		$due = [];
		foreach ($this->rows(schema: 'clientEnvironment', filters: []) as $environment) {
			$checkedAt = $last[$environment['uuid']] ?? null;
			if ($this->isFedElsewhere(environment: $environment) === true
				|| $this->check->isDue(probe: (array) ($environment['probe'] ?? []), checkedAt: $checkedAt, now: $now) === false
			) {
				continue;
			}

			$due[] = ['order' => (string) $checkedAt, 'environment' => $environment];
		}

		usort($due, static fn (array $left, array $right): int => strcmp($left['order'], $right['order']));

		return array_column(array_slice($due, 0, self::PER_RUN), 'environment');
	}//end due()

	/**
	 * When each environment was last probed, keyed by environment uuid; newest checks are read first so the read limit never hides the latest one.
	 *
	 * @return array<string, mixed> The last check time per environment.
	 */
	private function lastChecks(): array {
		$last = [];
		foreach ($this->rows(schema: 'environmentCheck', filters: ['service' => IncidentTransition::SERVICE, '_order' => ['checkedAt' => 'DESC']]) as $check) {
			$last[(string) ($check['environment'] ?? '')] ??= $check['checkedAt'] ?? null;
		}

		return $last;
	}//end lastChecks()

	/**
	 * Whether an integriq feed already produces this environment's workplace results.
	 *
	 * @param array<string, mixed> $environment The environment row.
	 *
	 * @return bool
	 */
	private function isFedElsewhere(array $environment): bool {
		return in_array($environment['source'] ?? null, ['instance', 'platform'], true) === true
			&& is_string($environment['sourceRef'] ?? null) === true
			&& $environment['sourceRef'] !== '';
	}//end isFedElsewhere()

	/**
	 * The rows of one schema, read as the system, each with its uuid.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters Extra filters.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function rows(string $schema, array $filters): array {
		try {
			$result = $this->container->get(ObjectServiceInterface::class)->searchObjects(
				query: ['@self' => ['register' => EnvironmentReportService::REGISTER, 'schema' => $schema], '_limit' => self::LIMIT] + $filters,
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->warning('stackiq probe: could not read '.$schema, ['error' => $e->getMessage()]);
			return [];
		}

		return $this->entityRows(result: $result);
	}//end rows()

	/**
	 * Turn a search result into rows keyed by their uuid.
	 *
	 * @param mixed $result The search result.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function entityRows(mixed $result): array {
		$rows = [];
		foreach ((array) ($result['results'] ?? $result) as $entity) {
			if ($entity instanceof ObjectEntityInterface) {
				$rows[] = ['uuid' => (string) $entity->getUuid()] + (array) ($entity->getObject() ?? []);
			}
		}

		return $rows;
	}//end entityRows()
}//end class
