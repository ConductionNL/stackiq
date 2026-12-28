<?php

/**
 * Organisation member adder.
 *
 * Adds Nextcloud users to an OpenRegister organisation and mails each added user.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCP\IUser;
use OCP\IUserManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Adds users to an organisation entity, moved out of OrganisatieService to keep its coupling down.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version  GIT: <git_id>
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/organisatie-service/spec.md
 */
class OrganisationMemberAdder {
	/**
	 * OrganisationMemberAdder constructor.
	 *
	 * @param LoggerInterface     $logger       Logger interface
	 * @param ContainerInterface  $container    Container, resolves OpenRegister's OrganisationMapper
	 * @param IUserManager        $userManager  User manager service
	 * @param SymfonyEmailService $emailService Email service
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ContainerInterface $container,
		private readonly IUserManager $userManager,
		private readonly SymfonyEmailService $emailService,
	) {
	}//end __construct()

	/**
	 * Adds users to organization entity.
	 *
	 * @param string $organizationUuid The organization UUID
	 * @param array  $usernames        Array of usernames to add
	 *
	 * @return bool True if successful
	 *
	 * @spec openspec/specs/organisatie-service/spec.md
	 */
	public function addUsers(string $organizationUuid, array $usernames): bool {
		try {
			$this->logger->info(
				'OrganisatieService: Adding users to organization',
				['organizationUuid' => $organizationUuid, 'userCount' => count($usernames)]
			);
			$users = $this->mergeUsers(organizationUuid: $organizationUuid, usernames: $usernames);
			$this->logAddedUsers(organizationUuid: $organizationUuid, users: $users);
			return true;
		} catch (\Exception $e) {
			$this->logAddUsersFailure(organizationUuid: $organizationUuid, exception: $e);
			return false;
		}
	}//end addUsers()

	/**
	 * Merge users into an organisation entity, mailing each added user.
	 *
	 * @param string $organizationUuid The organization UUID
	 * @param array  $usernames        Array of usernames to add
	 *
	 * @return array{all: array, current: array} The users after and before the merge.
	 */
	private function mergeUsers(string $organizationUuid, array $usernames): array {
		// OpenRegister is optional: without it there is no organisation to add users to.
		if (class_exists('OCA\OpenRegister\Db\OrganisationMapper') === false) {
			throw new RuntimeException('OpenRegister is not available.');
		}

		// Get the organization entity.
		$organisationMapper = $this->container->get('OCA\OpenRegister\Db\OrganisationMapper');
		$organisationEntity = $organisationMapper->findByUuid($organizationUuid);

		// Get current users and merge with new ones.
		// Only existing Nextcloud users join; re-indexed so the stored users stay a list.
		$knownUsers   = $this->knownUsers(usernames: $usernames);
		$currentUsers = $organisationEntity->getUsers() ?? [];
		$allUsers     = array_values(array_unique(array_merge($currentUsers, array_keys($knownUsers))));

		// Saved before mailing, so a failing mail cannot lose the added users.
		$organisationEntity->setUsers($allUsers);
		$organisationMapper->save($organisationEntity);
		$this->mailAddedUsers(users: $knownUsers, organisationEntity: $organisationEntity);

		return ['all' => $allUsers, 'current' => $currentUsers];
	}//end mergeUsers()

	/**
	 * Log the users an organisation holds after adding.
	 *
	 * @param string                            $organizationUuid The organization UUID
	 * @param array{all: array, current: array} $users            The users after and before the merge.
	 *
	 * @return void
	 */
	private function logAddedUsers(string $organizationUuid, array $users): void {
		$this->logger->info(
			'OrganisatieService: Successfully added users to organization',
			[
				'organizationUuid' => $organizationUuid,
				'totalUsers' => count($users['all']),
				'addedUsers' => array_diff($users['all'], $users['current']),
			]
		);
	}//end logAddedUsers()

	/**
	 * The supplied users that exist, by username; an unknown username is logged and left out.
	 *
	 * @param array $usernames Array of usernames to add
	 *
	 * @return array<string, IUser>
	 */
	private function knownUsers(array $usernames): array {
		$known = [];
		foreach ($usernames as $username) {
			$username = (string) $username;
			$user     = $this->userManager->get($username);
			if ($user === null) {
				$this->logger->warning('OrganisatieService: No user with this username, not added', ['username' => $username]);
				continue;
			}

			$known[$username] = $user;
		}

		return $known;
	}//end knownUsers()

	/**
	 * Send each added user the user update mail; a failing mail is logged and does not stop the others.
	 *
	 * @param array<string, IUser> $users              The added users, by username
	 * @param object               $organisationEntity The organisation entity
	 *
	 * @return void
	 */
	private function mailAddedUsers(array $users, object $organisationEntity): void {
		foreach ($users as $username => $user) {
			try {
				$this->emailService->sendUserUpdateEmail(
					user: self::userMailData(user: $user),
					organization: $organisationEntity->jsonSerialize()
				);
			} catch (\Throwable $e) {
				$this->logger->warning(
					'OrganisatieService: User update mail failed',
					['username' => $username, 'error' => $e->getMessage()]
				);
			}
		}
	}//end mailAddedUsers()

	/**
	 * The user fields the update mail needs.
	 *
	 * @param IUser $user The user.
	 *
	 * @return array{username: string, email: string|null, name: string}
	 */
	private static function userMailData(IUser $user): array {
		return [
			'username' => $user->getUID(),
			'email' => $user->getEMailAddress(),
			'name' => $user->getDisplayName(),
		];
	}//end userMailData()

	/**
	 * Log why adding users to an organisation failed.
	 *
	 * @param string     $organizationUuid The organization UUID
	 * @param \Exception $exception        What went wrong
	 *
	 * @return void
	 */
	private function logAddUsersFailure(string $organizationUuid, \Exception $exception): void {
		$this->logger->error(
			'OrganisatieService: Failed to add users to organization',
			['organizationUuid' => $organizationUuid, 'error' => $exception->getMessage()]
		);
		// Log detailed error information using PSR-3 logger.
		$this->logger->error(
			'OrganisatieService: Exception details',
			['message' => $exception->getMessage(), 'trace' => $exception->getTraceAsString()]
		);
	}//end logAddUsersFailure()
}//end class
