<?php

/**
 * Nightly sync of every catalogue user's role groups.
 *
 * @category  BackgroundJob
 * @package   OCA\Stackiq\BackgroundJob
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\BackgroundJob;

use OCA\Stackiq\Service\RoleGrantSeeder;
use OCA\Stackiq\Service\RoleGrantSync;
use OCA\Stackiq\Service\SearchBounds;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use OCP\IUser;
use OCP\IUserManager;
use Override;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Walks the contact persons in bounded batches and syncs each account's role groups.
 *
 * A change in a directory group reaches people who do not sign in this way.
 * It first finishes the seeding when the upgrade step could not, and does not
 * sync until the role groups are seeded.
 *
 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-002-a-person-shall-be-in-exactly-the-role-groups-of-the-roles-they-derive
 */
class RoleGrantSyncJob extends TimedJob {

	/**
	 * Once a day.
	 *
	 * @var integer
	 */
	public const INTERVAL_SECONDS = 86400;

	/**
	 * Contact persons read per search.
	 *
	 * @var integer
	 */
	public const BATCH_SIZE = 100;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory                  $timeFactory    The clock.
	 * @param RoleGrantSync                 $roleGrantSync  The role sync.
	 * @param RoleGrantSeeder               $seeder         Seeds the role groups when they are not yet.
	 * @param RegisterConfigReaderInterface $registerConfig Finds the contact persons.
	 * @param IUserManager                  $userManager    Finds each contact person's account.
	 * @param LoggerInterface               $logger         Logs the run.
	 */
	public function __construct(
		ITimeFactory $timeFactory,
		private readonly RoleGrantSync $roleGrantSync,
		private readonly RoleGrantSeeder $seeder,
		private readonly RegisterConfigReaderInterface $registerConfig,
		private readonly IUserManager $userManager,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $timeFactory);
		$this->setInterval(seconds: self::INTERVAL_SECONDS);
		$this->setTimeSensitivity(sensitivity: IJob::TIME_INSENSITIVE);
	}//end __construct()

	/**
	 * Seed when needed, then sync every contact person's account.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-002-a-person-shall-be-in-exactly-the-role-groups-of-the-roles-they-derive
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) TimedJob's signature; this job takes no argument.
	*/
	#[Override]
	protected function run($argument): void {
		try {
			if ($this->seeder->seedIfNeeded() === false) {
				$this->logger->warning('RoleGrantSyncJob: role groups not seeded yet; sync skipped');
				return;
			}

			$counts = $this->syncAll();
			$this->logger->info('RoleGrantSyncJob: role groups synced', $counts);
		} catch (Throwable $e) {
			$this->logger->error('RoleGrantSyncJob: sync failed', ['error' => $e->getMessage()]);
		}
	}//end run()

	/**
	 * Sync the account of every contact person, one bounded batch at a time.
	 *
	 * @return array{synced: int, failed: int} The accounts synced and the ones that failed.
	 *
	 * @throws RuntimeException When the contact person register or schema is not configured.
	 */
	private function syncAll(): array {
		[$registerId, $schemaId, $objectService] = $this->contactPersonTarget();

		$counts = ['synced' => 0, 'failed' => 0];
		for ($offset = 0; $offset < SearchBounds::CEILING; $offset += self::BATCH_SIZE) {
			$page = $objectService->searchObjects(
				query: [
					'@self' => ['register' => $registerId, 'schema' => $schemaId],
					'_limit' => self::BATCH_SIZE,
					'_offset' => $offset,
				],
				_rbac: false,
				_multitenancy: false
			);
			if (is_array($page) === false || $page === []) {
				break;
			}

			foreach ($page as $row) {
				$outcome = $this->syncRow(row: $row);
				if ($outcome !== null) {
					$counts[$outcome]++;
				}
			}

			if (count($page) < self::BATCH_SIZE) {
				break;
			}
		}//end for

		return $counts;
	}//end syncAll()

	/**
	 * Where the contact persons are stored, and the service that reads them.
	 *
	 * @return array{0: int, 1: int, 2: object} The register id, the schema id and the object service.
	 *
	 * @throws RuntimeException When the contact person register or schema is not configured.
	 */
	private function contactPersonTarget(): array {
		$registerId    = $this->registerConfig->getRegisterIdForObjectType('contactPerson');
		$schemaId      = $this->registerConfig->getSchemaIdForObjectType('contactPerson');
		$objectService = $this->registerConfig->getObjectService();
		if ($registerId === null || $schemaId === null || $objectService === null) {
			throw new RuntimeException('The contact person register or schema is not configured.');
		}

		return [$registerId, $schemaId, $objectService];

	}//end contactPersonTarget()

	/**
	 * Sync the account of one contact person.
	 *
	 * @param mixed $row The contact person as OpenRegister returned it.
	 *
	 * @return string|null `synced`, `failed`, or null when it has no account.
	 */
	private function syncRow(mixed $row): ?string {
		$row = $this->rowData(row: $row);
		$user = $this->userFor(row: $row);
		if ($user === null) {
			return null;
		}

		try {
			$this->roleGrantSync->sync(user: $user, contactPerson: $row);
			return 'synced';
		} catch (Throwable $e) {
			$this->logger->warning('RoleGrantSyncJob: one account not synced', ['username' => trim((string) $row['username']), 'error' => $e->getMessage()]);
			return 'failed';
		}
	}//end syncRow()

	/**
	 * The stored data of a row: an object entity is unwrapped, anything else is returned as it is.
	 *
	 * @param mixed $row The row
	 *
	 * @return mixed The row data
	 */
	private function rowData(mixed $row): mixed {
		if (is_object($row) === true && method_exists($row, 'getObject') === true) {
			return $row->getObject();
		}

		return $row;
	}//end rowData()

	/**
	 * The Nextcloud account of a contact person row, or null when it has none.
	 *
	 * @param mixed $row The contact person.
	 *
	 * @return IUser|null The account.
	 */
	private function userFor(mixed $row): ?IUser {
		if (is_array($row) === false || is_string($row['username'] ?? null) === false) {
			return null;
		}

		$username = trim($row['username']);
		if ($username === '') {
			return null;
		}

		return $this->userManager->get($username);
	}//end userFor()
}//end class
