<?php

/**
 * Bulk user information of contact persons.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Contactpersoon
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Contactpersoon;

use Closure;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Reads the Nextcloud user each of several contact persons points at, in one pass.
 *
 * A contact person that cannot be read answers an entry that carries the error; the lookup goes on.
 *
 * @spec openspec/specs/contactpersoon-sync/spec.md
 */
class BulkUserInfo {

	/**
	 * @param LoggerInterface                $logger          The logger.
	 * @param ContainerInterface             $container       The container the user and group managers come from.
	 * @param RegisterConfigReaderInterface  $settingsService Holds the contact person register and schema.
	 * @param Closure                        $objectService   Answers the OpenRegister object service, or null when it is unavailable.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ContainerInterface $container,
		private readonly RegisterConfigReaderInterface $settingsService,
		private readonly Closure $objectService,
	) {

	}//end __construct()

	/**
	 * The user information of each contact person, keyed by contact person id.
	 *
	 * @param array $contactPersonIds The contact person ids.
	 *
	 * @return array The user info per id; an id whose object service is unavailable is left out.
	 *
	 * @spec openspec/specs/contactpersoon-sync/spec.md
	 */
	public function read(array $contactPersonIds): array {
		$context      = $this->bulkUserInfoContext();
		$bulkUserInfo = [];
		foreach ($contactPersonIds as $contactPersonId) {
			$info = $this->userInfoForBulk(contactPersonId: $contactPersonId, context: $context);
			if ($info !== null) {
				$bulkUserInfo[$contactPersonId] = $info;
			}
		}

		return $bulkUserInfo;
	}//end read()

	/**
	 * The user manager and the contact person register and schema a bulk lookup works with.
	 *
	 * @return array The context: userManager, register and schema.
	 */
	private function bulkUserInfoContext(): array {
		$userManager = $this->container->get('OCP\IUserManager');
		try {
			$config = $this->settingsService->getVoorzieningenConfig();
			return [
				'userManager' => $userManager,
				'register' => (int) ($config['register'] ?? 2),
				'schema' => (int) ($config['contactpersoon_schema'] ?? 25),
			];
		} catch (\Exception $e) {
			$this->logger->warning('Could not get contact person schema config, using defaults', ['error' => $e->getMessage()]);
			return ['userManager' => $userManager, 'register' => 2, 'schema' => 25];
		}
	}//end bulkUserInfoContext()

	/**
	 * The user info of one contact person inside a bulk lookup.
	 *
	 * @param string $contactPersonId The contact person id.
	 * @param array  $context         The context from bulkUserInfoContext().
	 *
	 * @return array|null The info, or null when the object service is unavailable.
	 */
	private function userInfoForBulk(string $contactPersonId, array $context): ?array {
		try {
			$objectService = ($this->objectService)();
			if ($objectService === null) {
				$this->logger->warning(
					'ContactpersoonService: ObjectService not available for bulk user info',
					['contactpersoonId' => $contactPersonId]
				);
				return null;
			}

			return $this->userInfoOfContact(contactPersonId: $contactPersonId, context: ['objectService' => $objectService] + $context);
		} catch (\Exception $e) {
			return $this->bulkInfoFailure(contactPersonId: $contactPersonId, exception: $e);
		}
	}//end userInfoForBulk()

	/**
	 * Logs a failed bulk lookup of one contact person and answers the entry that reports it.
	 *
	 * @param string     $contactPersonId The contact person id.
	 * @param \Exception $exception       The failure.
	 *
	 * @return array The user info entry carrying the error.
	 */
	private function bulkInfoFailure(string $contactPersonId, \Exception $exception): array {
		$this->logger->error(
			'ContactpersoonService: Failed to get user info for contactpersoon in bulk operation',
			['contactpersoonId' => $contactPersonId, 'error' => $exception->getMessage()]
		);
		return ['hasUser' => false, 'username' => null, 'groups' => [], 'error' => $exception->getMessage()];
	}//end bulkInfoFailure()

	/**
	 * Reads one contact person and the Nextcloud user it points at.
	 *
	 * A MISS RAISES, it does not return null: `findSilent()` is declared
	 * `ObjectEntityInterface` (non-nullable) on the published contract and OpenRegister
	 * lets the mapper's DoesNotExistException out, so a missing contactpersoon is
	 * answered here as a "not found" entry rather than reaching the generic error arm.
	 *
	 * @param string $contactPersonId The contact person id.
	 * @param array  $context         The object service plus the bulk context.
	 *
	 * @return array The user info.
	 */
	private function userInfoOfContact(string $contactPersonId, array $context): array {
		$contactObject = $this->findContactObject(contactPersonId: $contactPersonId, context: $context);
		if ($contactObject === null) {
			return ['hasUser' => false, 'username' => null, 'groups' => []];
		}

		$username = $contactObject->getObject()['username'] ?? null;
		$userInfo = ['hasUser' => empty($username) === false, 'username' => $username, 'groups' => []];
		if (empty($username) === true) {
			return $userInfo;
		}

		return $this->withUserDetails(userInfo: $userInfo, user: $context['userManager']->get($username));
	}//end userInfoOfContact()

	/**
	 * Reads one contact person object, or null (with a warning) when it does not exist.
	 *
	 * @param string $contactPersonId The contact person id.
	 * @param array  $context         The object service plus the bulk context.
	 *
	 * @return object|null The contact person object, null when it is not found.
	 */
	private function findContactObject(string $contactPersonId, array $context): ?object {
		try {
			return $context['objectService']->findSilent(
				id: $contactPersonId,
				options: new ObjectFindOptions(register: $context['register'], schema: $context['schema'])
			);
		} catch (DoesNotExistException $e) {
			$this->logger->warning(
				'ContactpersoonService: Contactpersoon not found for bulk user info',
				['contactpersoonId' => $contactPersonId]
			);
			return null;
		}
	}//end findContactObject()

	/**
	 * Adds the groups and account details of a Nextcloud user to a user info entry.
	 *
	 * @param array       $userInfo The entry so far.
	 * @param object|null $user     The Nextcloud user, null when it does not exist.
	 *
	 * @return array The entry with the user details.
	 */
	private function withUserDetails(array $userInfo, ?object $user): array {
		if ($user === null) {
			$this->logger->warning(
				'ContactpersoonService: User not found for bulk user info',
				['username' => $userInfo['username']]
			);
			return $userInfo;
		}

		$userGroups = $this->container->get('OCP\IGroupManager')->getUserGroups($user);
		$userInfo['groups']      = array_keys($userGroups);
		$userInfo['enabled']     = $user->isEnabled();
		$userInfo['displayName'] = $user->getDisplayName();
		$userInfo['lastLogin']   = $user->getLastLogin();
		return $userInfo;
	}//end withUserDetails()
}//end class
