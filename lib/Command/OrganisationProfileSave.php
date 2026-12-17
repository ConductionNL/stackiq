<?php

/**
 * Stackiq organisation profile save
 *
 * Saves one organisation profile for the organisation profiles command.
 *
 * @category Command
 * @package  OCA\Stackiq\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Command;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Creates a profile, or fills the stored one with the facts it is missing,
 * keeping the status it copies when OpenRegister offers that.
 *
 * @spec openspec/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-are-copied-onto-the-profile-before-the-move-req-sso-103
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class OrganisationProfileSave {

	/**
	 * Build the save.
	 *
	 * @param ContainerInterface $container Container, for OpenRegister's lifecycle states keeper.
	 * @param LoggerInterface    $logger    Logger, for the writes that fail.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Save one profile: a new one, or the stored one with the missing facts added.
	 *
	 * @param object                                                                     $objectService OpenRegister's object service.
	 * @param array{register: int, local: int, profile: int}                            $target        The ids.
	 * @param array{organization: string, profile: ?string, data: array<string, mixed>} $write         The write.
	 * @param array<int, array<string, mixed>>                                           $profiles      The stored profiles.
	 *
	 * @return bool True when saved.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-are-copied-onto-the-profile-before-the-move-req-sso-103
	 */
	public function write(object $objectService, array $target, array $write, array $profiles): bool {
		$record = [];
		foreach ($profiles as $profile) {
			if (($profile['@self']['id'] ?? $profile['id'] ?? null) === $write['profile'] && $write['profile'] !== null) {
				$record = $profile;
				break;
			}
		}

		unset($record['@self']);

		$save = static fn () => $objectService->saveObject(
			object: array_merge($record, $write['data']),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $target['register'], schema: $target['profile']),
				uuid: $write['profile'],
				extend: []
			),
			_rbac: false,
			_multitenancy: false
		);

		try {
			$this->keepingStates(operation: $save);
			return true;
		} catch (Throwable $e) {
			$this->logger->warning('Organisation profile write failed', ['organization' => $write['organization'], 'error' => $e->getMessage()]);
			return false;
		}
	}//end write()

	/**
	 * Run a profile write so that it keeps the status it copies.
	 *
	 * The organisation's own status (Active, Inactive) is history, not a new
	 * object's choice, and the profile's lifecycle refuses anything but its
	 * initial state on create. OpenRegister's historic-import scope lets the
	 * create keep it; without that contract the write runs as is. The
	 * contract lives in OpenRegister's container, which `has()` does not see
	 * from here, so it is asked for and a missing one is caught.
	 *
	 * @param callable $operation The write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-are-copied-onto-the-profile-before-the-move-req-sso-103
	 */
	private function keepingStates(callable $operation): void {
		$keeper = 'OCA\\OpenRegister\\Kernel\\Contracts\\Core\\LifecycleStatesKeeperInterface';
		try {
			$scope = $this->container->get($keeper);
		} catch (Throwable $e) {
			$operation();
			return;
		}

		$scope->keepingStates($operation);
	}//end keepingStates()
}//end class
