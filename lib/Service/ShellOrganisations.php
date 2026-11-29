<?php

/**
 * The organisations the app shell shows in its switcher on first paint.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/multi-org-membership/spec.md#requirement-the-organisation-switcher-must-list-only-the-authenticated-user-s-own-organisations-req-003
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\IGroupManager;
use OCP\IUser;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The signed-in user's own organisations, the active one and whether they
 * maintain the catalogue, in the shape `/api/me` answers them.
 *
 * The page hands this to the shell as initial state, so the switcher and the
 * organisation OpenRegister calls are stamped with are known before the app
 * mounts, without a request of its own on every page load. OpenRegister is
 * looked up only when asked: without it (or when it fails) the user has no
 * organisations and the shell stays single-tenant, as it does when `/api/me`
 * fails.
 *
 * @spec openspec/specs/multi-org-membership/spec.md#requirement-the-organisation-switcher-must-list-only-the-authenticated-user-s-own-organisations-req-003
 */
final class ShellOrganisations {

	/**
	 * The group whose members maintain the catalogue (`isBeheerder`).
	 *
	 * @var string
	 */
	public const MAINTAINER_GROUP = 'maintainer';

	/**
	 * Constructor.
	 *
	 * @param IGroupManager      $groupManager Answers whether the user maintains the catalogue
	 * @param ContainerInterface $container    Looks OpenRegister's organisation service up when asked
	 * @param LoggerInterface    $logger       Logs an OpenRegister that cannot answer
	 */
	public function __construct(
		private readonly IGroupManager $groupManager,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The user's organisations, the active one and `isBeheerder`.
	 *
	 * @param IUser|null $user The signed-in user, or null.
	 *
	 * @return array{active: array<string, string>|null, all: list<array<string, string>>, isBeheerder: bool}
	 *
	 * @spec openspec/specs/multi-org-membership/spec.md#requirement-the-organisation-switcher-must-list-only-the-authenticated-user-s-own-organisations-req-003
	 */
	public function forUser(?IUser $user): array {
		$result = ['active' => null, 'all' => [], 'isBeheerder' => false];
		if ($user === null) {
			return $result;
		}

		$result['isBeheerder'] = $this->groupManager->isInGroup($user->getUID(), self::MAINTAINER_GROUP) === true;

		try {
			$organisations = $this->container->get(OrganisationService::class);
			$active        = $organisations->getActiveOrganisation();
			if ($active !== null) {
				$result['active'] = $this->describe(organisation: $active);
			}

			foreach ($organisations->getUserOrganisations() as $organisation) {
				$result['all'][] = $this->describe(organisation: $organisation);
			}
		} catch (\Throwable $e) {
			$this->logger->warning(
				'ShellOrganisations: OpenRegister could not list the organisations',
				['userId' => $user->getUID(), 'error' => $e->getMessage()]
			);
			$result['active'] = null;
			$result['all']    = [];
		}

		return $result;
	}//end forUser()

	/**
	 * One organisation as the switcher reads it.
	 *
	 * @param Organisation $organisation An OpenRegister organisation.
	 *
	 * @return array<string, string> Its uuid, name, id and slug.
	 *
	 * @spec openspec/specs/multi-org-membership/spec.md#requirement-the-organisation-switcher-must-list-only-the-authenticated-user-s-own-organisations-req-003
	 */
	private function describe(Organisation $organisation): array {
		$name = (string) $organisation->getName();
		$slug = $organisation->getSlug();
		if ($slug === null) {
			$slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
		}

		return [
			'uuid' => (string) $organisation->getUuid(),
			'name' => $name,
			'id'   => (string) $organisation->getId(),
			'slug' => (string) $slug,
		];
	}//end describe()
}//end class
