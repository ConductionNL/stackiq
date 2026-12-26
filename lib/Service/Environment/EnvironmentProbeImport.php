<?php

/**
 * Stackiq environment probe import.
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

use Psr\Container\ContainerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;

/**
 * Turns a monitor list into environments with probes (design D5): matched on the
 * probe URL, then on the host for a status.php URL; created as planned, without a
 * client, source probe, kind instance for status.php and website otherwise. A
 * second import of the same list changes nothing; a refused URL is reported and
 * does not stop the other rows.
 *
 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-003-a-monitor-list-imports-as-environments-with-probes-idempotently
 */
class EnvironmentProbeImport {

	/**
	 * How many environments one read takes.
	 */
	private const LIMIT = 1000;

	/**
	 * Set the collaborators.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister's object service.
	 * @param ProbeAddressGuard  $guard     Refuses private and non-https addresses.
	 * @param ProbeCheck         $check     Holds the interval default and floor.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ProbeAddressGuard $guard,
		private readonly ProbeCheck $check,
	) {
	}//end __construct()

	/**
	 * Import a monitor list and save what changes.
	 *
	 * @param list<mixed> $monitors Rows of {name, url, interval, paused}.
	 *
	 * @return array{created: int, updated: int, unchanged: int, refused: list<array{url: string, reason: string}>}
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-003-a-monitor-list-imports-as-environments-with-probes-idempotently
	 */
	public function import(array $monitors): array {
		return $this->walk(monitors: $monitors, mode: 'apply');
	}//end import()

	/**
	 * What an import of a monitor list would do, without saving anything.
	 *
	 * @param list<mixed> $monitors Rows of {name, url, interval, paused}.
	 *
	 * @return array{created: int, updated: int, unchanged: int, refused: list<array{url: string, reason: string}>}
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-003-a-monitor-list-imports-as-environments-with-probes-idempotently
	 */
	public function preview(array $monitors): array {
		return $this->walk(monitors: $monitors, mode: 'preview');
	}//end preview()

	/**
	 * Go through the list, counting and (in apply mode) saving.
	 *
	 * @param list<mixed> $monitors The list.
	 * @param string      $mode     apply or preview.
	 *
	 * @return array{created: int, updated: int, unchanged: int, refused: list<array{url: string, reason: string}>}
	 */
	private function walk(array $monitors, string $mode): array {
		$known   = $this->environments();
		$counts  = ['created' => 0, 'updated' => 0, 'unchanged' => 0];
		$refused = [];
		foreach ($monitors as $monitor) {
			$wanted = $this->wanted(monitor: (array) $monitor);
			if (is_string($wanted) === true) {
				$refused[] = ['url' => (string) (((array) $monitor)['url'] ?? ''), 'reason' => $wanted];
				continue;
			}

			$found   = $this->match(known: $known, probe: $wanted['probe']);
			$outcome = $this->outcome(found: $found, wanted: $wanted);
			$counts[$outcome]++;
			if ($outcome !== 'unchanged' && $mode === 'apply') {
				$saved = $this->save(found: $found, wanted: $wanted);
				$known[$saved['uuid']] = $saved;
			}
		}

		return $counts + ['refused' => $refused];
	}//end walk()

	/**
	 * The environment one monitor asks for, or why it is refused.
	 *
	 * @param array<string, mixed> $monitor One row of the list.
	 *
	 * @return array<string, mixed>|string
	 */
	private function wanted(array $monitor): array|string {
		$url = self::normalise(url: (string) ($monitor['url'] ?? ''));
		$refusal = $this->guard->refusal(url: $url);
		if ($refusal !== null) {
			return $refusal;
		}

		$host = (string) parse_url($url, PHP_URL_HOST);

		return [
			'name'  => trim((string) ($monitor['name'] ?? $host)),
			'host'  => $host,
			'kind'  => $this->kindOf(url: $url),
			'probe' => $this->probeOf(monitor: $monitor, url: $url),
		];
	}//end wanted()

	/**
	 * The kind of environment a URL points at.
	 *
	 * @param string $url The normalised probe URL.
	 *
	 * @return string instance for a status.php URL, else website.
	 */
	private function kindOf(string $url): string {
		if (str_ends_with((string) parse_url($url, PHP_URL_PATH), '/status.php') === true) {
			return 'instance';
		}

		return 'website';
	}//end kindOf()

	/**
	 * The probe settings one monitor asks for.
	 *
	 * @param array<string, mixed> $monitor One row of the list.
	 * @param string               $url     The normalised probe URL.
	 *
	 * @return array<string, mixed>
	 */
	private function probeOf(array $monitor, string $url): array {
		return [
			'url'             => $url,
			'intervalSeconds' => $this->check->interval(interval: ($monitor['interval'] ?? null)),
			'paused'          => (($monitor['paused'] ?? false) === true),
		];
	}//end probeOf()

	/**
	 * The known environment a probe belongs to: same probe URL, else same host for a status.php URL.
	 *
	 * @param array<string, array<string, mixed>> $known The environments by uuid.
	 * @param array<string, mixed>                $probe The wanted probe.
	 *
	 * @return array<string, mixed>|null
	 */
	private function match(array $known, array $probe): ?array {
		$byHost = null;
		foreach ($known as $environment) {
			if (self::normalise(url: (string) ($environment['probe']['url'] ?? '')) === $probe['url']) {
				return $environment;
			}

			if (self::servesStatusOf(environment: $environment, probe: $probe) === true) {
				$byHost = $environment;
			}
		}

		return $byHost;
	}//end match()

	/**
	 * Whether a status.php probe checks this environment's host.
	 *
	 * @param array<string, mixed> $environment The known environment.
	 * @param array<string, mixed> $probe       The probe, with a normalised `url`.
	 *
	 * @return bool True when the probe is the status check of the environment's host.
	 */
	private static function servesStatusOf(array $environment, array $probe): bool {
		$host = (string) parse_url($probe['url'], PHP_URL_HOST);

		return strtolower((string) ($environment['host'] ?? '')) === $host && str_ends_with($probe['url'], '/status.php') === true;
	}//end servesStatusOf()

	/**
	 * Whether the monitor creates, updates or leaves an environment as it is.
	 *
	 * @param array<string, mixed>|null $found  The matched environment.
	 * @param array<string, mixed>      $wanted The wanted environment.
	 *
	 * @return string created, updated or unchanged.
	 */
	private function outcome(?array $found, array $wanted): string {
		if ($found === null) {
			return 'created';
		}

		$current = (array) ($found['probe'] ?? []);
		foreach ($wanted['probe'] as $key => $value) {
			if (($current[$key] ?? null) !== $value) {
				return 'updated';
			}
		}

		return 'unchanged';
	}//end outcome()

	/**
	 * Save a new environment, or the new probe on a found one.
	 *
	 * @param array<string, mixed>|null $found  The matched environment.
	 * @param array<string, mixed>      $wanted The wanted environment.
	 *
	 * @return array<string, mixed> The saved environment with its uuid.
	 */
	private function save(?array $found, array $wanted): array {
		$object = $this->objectToSave(found: $found, wanted: $wanted);
		$uuid   = null;
		if ($found !== null) {
			$uuid = (string) $found['uuid'];
		}

		return ['uuid' => $this->persist(object: $object, uuid: $uuid)] + $object;
	}//end save()

	/**
	 * Save the environment object and return its uuid.
	 *
	 * @param array       $object The object data
	 * @param string|null $uuid   The existing uuid, or null for a new object
	 *
	 * @return string The saved object's uuid
	 */
	private function persist(array $object, ?string $uuid): string {
		$entity = $this->objects()->saveObject(
			object: $object,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: EnvironmentReportService::REGISTER, schema: 'clientEnvironment'),
				uuid: $uuid
			),
			_rbac: false,
			_multitenancy: false
		);

		return (string) ($entity->getUuid() ?? $uuid);
	}//end persist()

	/**
	 * The object to store: a new one, or the found one with the probe merged in.
	 *
	 * @param array<string, mixed>|null $found  The existing environment, if any.
	 * @param array<string, mixed>      $wanted The imported values.
	 *
	 * @return array<string, mixed>
	 */
	private function objectToSave(?array $found, array $wanted): array {
		if ($found === null) {
			return ['source' => 'probe', 'status' => self::statusOf(probe: $wanted['probe'])] + $wanted;
		}

		$object          = array_diff_key($found, ['uuid' => true]);
		$object['probe'] = array_merge((array) ($found['probe'] ?? []), $wanted['probe']);
		return $object;
	}//end objectToSave()

	/**
	 * The status a new environment starts with: a probe that runs makes it
	 * active, so the summary counts it; a paused probe leaves it planned.
	 * An environment the import finds keeps its status (a person may have set it).
	 *
	 * @param array<string, mixed> $probe The wanted probe.
	 *
	 * @return string active or planned.
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-003-a-monitor-list-imports-as-environments-with-probes-idempotently
	 */
	private static function statusOf(array $probe): string {
		if (($probe['paused'] ?? false) === true) {
			return 'planned';
		}

		return 'active';
	}//end statusOf()

	/**
	 * The stored environments by uuid.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function environments(): array {
		$result = $this->objects()->searchObjects(
			query: ['@self' => ['register' => EnvironmentReportService::REGISTER, 'schema' => 'clientEnvironment'], '_limit' => self::LIMIT],
			_rbac: false,
			_multitenancy: false
		);
		$known = [];
		foreach ((array) ($result['results'] ?? $result) as $entity) {
			if ($entity instanceof ObjectEntityInterface) {
				$uuid = (string) $entity->getUuid();
				$known[$uuid] = ['uuid' => $uuid] + (array) ($entity->getObject() ?? []);
			}
		}

		return $known;
	}//end environments()

	/**
	 * OpenRegister's object service.
	 *
	 * @return ObjectServiceInterface
	 */
	private function objects(): ObjectServiceInterface {
		return $this->container->get(ObjectServiceInterface::class);
	}//end objects()

	/**
	 * A URL with a lower-case scheme and host and no trailing slash after a path.
	 *
	 * @param string $url The URL as given.
	 *
	 * @return string
	 */
	private static function normalise(string $url): string {
		$url   = trim($url);
		$parts = parse_url($url);
		if (is_array($parts) === false || isset($parts['host']) === false) {
			return $url;
		}

		$origin = strtolower((string) ($parts['scheme'] ?? 'https')).'://'.strtolower($parts['host']);
		$port   = self::prefixed(prefix: ':', value: ($parts['port'] ?? null));
		$path   = rtrim((string) ($parts['path'] ?? ''), '/');
		$query  = self::prefixed(prefix: '?', value: ($parts['query'] ?? null));

		return $origin.$port.$path.$query;
	}//end normalise()

	/**
	 * A URL part with its separator, or an empty string when the URL has none.
	 *
	 * @param string          $prefix The separator.
	 * @param string|int|null $value  The part.
	 *
	 * @return string The part with its separator, or an empty string.
	 */
	private static function prefixed(string $prefix, string|int|null $value): string {
		if ($value === null) {
			return '';
		}

		return $prefix.$value;
	}//end prefixed()
}//end class
