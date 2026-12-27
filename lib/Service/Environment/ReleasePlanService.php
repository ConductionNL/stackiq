<?php

/**
 * Stackiq release plan service.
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

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\SearchRows;
use OCA\Stackiq\Service\SearchSelection;
use Psr\Container\ContainerInterface;

/**
 * A release plan is a count over maintenance windows (design D4): how many
 * active environments that are not self-hosted have a window of the release
 * that is planned, in progress or completed, against all of them. Staff can
 * create the windows of one release for several environments at once. Reads
 * and writes run with the caller's rights, so only the environment staff groups
 * see or plan anything.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
 *
 * @SuppressWarnings(PHPMD.StaticAccess) SearchSelection is a stateless adapter between OpenRegister search signatures.
 */
class ReleasePlanService {

	public const REGISTER = 'stackiq';

	public const COUNTING = ['planned', 'in progress', 'completed'];

	private const LIMIT = 1000;

	private const WINDOW_FIELDS = ['title', 'description', 'startsAt', 'endsAt', 'changes', 'downtimeMinutes', 'runbookUrl', 'impact'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container, for OpenRegister's ObjectService.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The plan of one release: {release, planned, total}.
	 *
	 * @param string $release The release, for example 2026.12.
	 *
	 * @return array{release: string, planned: int, total: int} The count.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
	 */
	public function plan(string $release): array {
		$environments = $this->list(schema: 'clientEnvironment', filters: ['status' => 'active']);
		$windows      = $this->list(schema: 'maintenanceWindow', filters: ['release' => $release]);

		return ['release' => $release] + self::count(environments: $environments, windows: $windows, release: $release);
	}//end plan()

	/**
	 * Create a planned window of the release on each named environment that has none yet.
	 *
	 * @param string               $release      The release.
	 * @param mixed                $environments The environment ids.
	 * @param array<string, mixed> $window       The window's fields: title, startsAt, endsAt, and optionally changes, downtimeMinutes, runbookUrl.
	 *
	 * @return array{created: list<string>, skipped: list<string>} New window ids, and the environments that already had one.
	 *
	 * @throws InvalidArgumentException When the input is incomplete.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
	 */
	public function planFor(string $release, mixed $environments, array $window): array {
		$this->requirePlannable(plan: ['release' => $release, 'environments' => $environments], window: $window);

		$windows  = $this->list(schema: 'maintenanceWindow', filters: ['release' => $release]);
		$existing = self::environmentsWithWindow(windows: $windows, release: $release);
		$fields   = array_intersect_key($window, array_flip(self::WINDOW_FIELDS));
		$created  = [];
		$skipped  = [];
		foreach (array_values(array_unique(array_filter($environments, 'is_string'))) as $environment) {
			if (in_array($environment, $existing, true) === true) {
				$skipped[] = $environment;
				continue;
			}

			$created[] = $this->createWindow(fields: $fields, placement: ['environment' => $environment, 'release' => $release]);
		}

		return ['created' => $created, 'skipped' => $skipped];
	}//end planFor()

	/**
	 * Refuse a plan that names no release, no environment or an incomplete window.
	 *
	 * @param array{release: string, environments: mixed} $plan   The release, and the environment ids.
	 * @param array<string, mixed>                       $window The window's fields.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the input is incomplete.
	 */
	private function requirePlannable(array $plan, array $window): void {
		if (trim($plan['release']) === '' || is_array($plan['environments']) === false || $plan['environments'] === []) {
			throw new InvalidArgumentException('A release and at least one environment are required');
		}

		self::requireWindowFields(window: $window);
	}//end requirePlannable()

	/**
	 * Refuse a window that misses its title, start or end.
	 *
	 * @param array<string, mixed> $window The window's fields.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a field is missing.
	 */
	private static function requireWindowFields(array $window): void {
		foreach (['title', 'startsAt', 'endsAt'] as $field) {
			if (is_string($window[$field] ?? null) === false || $window[$field] === '') {
				throw new InvalidArgumentException('The window needs '.$field);
			}
		}
	}//end requireWindowFields()

	/**
	 * Save one planned window of the release on an environment.
	 *
	 * @param array<string, mixed>                         $fields    The window's own fields.
	 * @param array{environment: string, release: string} $placement The environment id and the release.
	 *
	 * @return string The new window's uuid.
	 */
	private function createWindow(array $fields, array $placement): string {
		$saved = $this->objectService()->saveObject(
			object: $fields + $placement + ['status' => 'planned', 'agreement' => 'not-asked'],
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: 'maintenanceWindow'))
		);

		return (string) $saved->getUuid();
	}//end createWindow()

	/**
	 * Count the plan. Pure.
	 *
	 * @param list<array<string, mixed>> $environments Environments (id, kind, status).
	 * @param list<array<string, mixed>> $windows      Maintenance windows (environment, release, status).
	 * @param string                     $release      The release.
	 *
	 * @return array{planned: int, total: int} The count.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
	 */
	public static function count(array $environments, array $windows, string $release): array {
		$hosted = [];
		foreach ($environments as $environment) {
			$id = self::idOf(row: $environment);
			if ($id !== '' && ($environment['status'] ?? 'active') === 'active' && ($environment['kind'] ?? '') !== 'self-hosted') {
				$hosted[$id] = true;
			}
		}

		$planned = array_intersect_key(array_flip(self::environmentsWithWindow(windows: $windows, release: $release)), $hosted);

		return ['planned' => count($planned), 'total' => count($hosted)];
	}//end count()

	/**
	 * The environments that have a counting window of the release.
	 *
	 * @param list<array<string, mixed>> $windows The windows.
	 * @param string                     $release The release.
	 *
	 * @return list<string> Environment ids.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
	 */
	public static function environmentsWithWindow(array $windows, string $release): array {
		$ids = [];
		foreach ($windows as $window) {
			$environment = ($window['environment'] ?? null);
			if (is_string($environment) === true && $environment !== '' && self::isCountingWindow(window: $window, release: $release) === true) {
				$ids[] = $environment;
			}
		}

		return array_values(array_unique($ids));
	}//end environmentsWithWindow()

	/**
	 * Whether a window is of the release and in a status that counts as planned.
	 *
	 * @param array<string, mixed> $window  The window.
	 * @param string               $release The release.
	 *
	 * @return bool True when the window counts.
	 */
	private static function isCountingWindow(array $window, string $release): bool {
		return ($window['release'] ?? null) === $release
			&& in_array(($window['status'] ?? 'planned'), self::COUNTING, true) === true;
	}//end isCountingWindow()

	/**
	 * The id of a row as the objects API gives it.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string The id.
	 */
	private static function idOf(array $row): string {
		$id = ($row['id'] ?? ($row['@self']['id'] ?? ($row['uuid'] ?? '')));
		if (is_string($id) === false) {
			return '';
		}

		return $id;
	}//end idOf()

	/**
	 * The rows of one schema, read with the caller's rights.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return list<array<string, mixed>> The rows, each with its id.
	 */
	private function list(string $schema, array $filters): array {
		$service = $this->objectService();
		$found   = $service->searchObjectsBySlug(
			...(new SearchSelection())->bySlug(service: $service, register: self::REGISTER, schema: $schema),
			filters: $filters + ['_limit' => self::LIMIT],
			_rbac: true,
			_multitenancy: false
		);
		return SearchRows::fromFound(found: $found);
	}//end list()

	/**
	 * OpenRegister's object service.
	 *
	 * @return ObjectServiceInterface The service.
	 */
	private function objectService(): ObjectServiceInterface {
		return $this->container->get(ObjectServiceInterface::class);
	}//end objectService()
}//end class
