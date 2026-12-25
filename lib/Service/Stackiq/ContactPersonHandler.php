<?php

/**
 * Contact Person Handler for Software Catalog
 *
 * This handler manages contact person-specific operations including user creation,
 * contact processing, and organizational hierarchy management.
 *
 * @category  Handler
 * @package   OCA\Stackiq\Service\Stackiq
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Stackiq;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Organisation\NewOrganisation;
use OCA\Stackiq\Kernel\Contracts\ContactPersonHandlerInterface;
use OCA\Stackiq\Portal\PortalSignIn;
use OCA\Stackiq\Service\OrganisationSlug;
use OCA\Stackiq\Service\RoleGroupMap;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\SymfonyEmailService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Security\ISecureRandom;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Handler for contact person-related operations.
 *
 * @category  Handler
 * @package   OCA\Stackiq\Service\Stackiq
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.TooManyMethods)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 * @SuppressWarnings(PHPMD.NPathComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 * @SuppressWarnings(PHPMD.LongVariable)
 * @SuppressWarnings(PHPMD.ShortVariable)
 * @SuppressWarnings(PHPMD.MissingImport)
 * @SuppressWarnings(PHPMD.UnusedLocalVariable)
 * @SuppressWarnings(PHPMD.UnusedPrivateMethod)
 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
 * @SuppressWarnings(PHPMD.Superglobals)
 * @SuppressWarnings(PHPMD.CamelCaseVariableName)
 * @SuppressWarnings(PHPMD.CamelCaseParameterName)
 *
 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-002-a-person-shall-be-in-exactly-the-role-groups-of-the-roles-they-derive
 */
class ContactPersonHandler implements ContactPersonHandlerInterface {
	/**
	 * The catalogue roles, their groups and the default role per organisation type.
	 *
	 * @var RoleGroupMap
	 */
	private readonly RoleGroupMap $roleGroupMap;

	/**
	 * Resolves the email address from the linked Nextcloud contact, when wired.
	 *
	 * @var ContactPersonEmail|null
	 */
	private readonly ?ContactPersonEmail $contactPersonEmail;

	/**
	 * The portal account and first-password link of a new contact, when wired.
	 *
	 * @var PortalSignIn|null
	 */
	private readonly ?PortalSignIn $portalSignIn;

	/**
	 * ContactPersonHandler constructor
	 *
	 * @param IUserManager $_userManager User manager interface.
	 * @param ISecureRandom $_secureRandom Secure random generator.
	 * @param IGroupManager $_groupManager Group manager interface.
	 * @param IAppConfig $_config Config interface.
	 * @param ContainerInterface $_container Container interface.
	 * @param IAppManager $_appManager App manager interface.
	 * @param LoggerInterface $_logger Logger interface.
	 * @param SymfonyEmailService $_emailService Email service.
	 * @param IConfig $config Config interface.
	 * @param ContactPersonCollaborators|null $collaborators The role map, contact email resolver and portal sign-in; null keeps each fallback.
	 *
	 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-002-a-person-shall-be-in-exactly-the-role-groups-of-the-roles-they-derive
	 */
	public function __construct(
		private readonly IUserManager $_userManager,
		private readonly ISecureRandom $_secureRandom,
		private readonly IGroupManager $_groupManager,
		private readonly IAppConfig $_config,
		private readonly ContainerInterface $_container,
		private readonly IAppManager $_appManager,
		private readonly LoggerInterface $_logger,
		private readonly SymfonyEmailService $_emailService,
		private readonly IConfig $config,
		?ContactPersonCollaborators $collaborators = null,
	) {
		$this->roleGroupMap       = $collaborators->roleGroupMap ?? new RoleGroupMap(appConfig: $_config);
		$this->contactPersonEmail = $collaborators?->contactPersonEmail;
		$this->portalSignIn       = $collaborators?->portalSignIn;
	}//end __construct()

	/**
	 * The email address a contact person's account is made for.
	 *
	 * The linked Nextcloud contact's address when an email resolver is wired,
	 * otherwise the address on the record.
	 *
	 * @param array<string, mixed> $contactData The contact person's properties.
	 *
	 * @return string The email address, or '' when there is none.
	 *
	 * @spec openspec/specs/contactpersoon-sync/spec.md
	 */
	private function contactPersonEmail(array $contactData): string {
		if ($this->contactPersonEmail !== null) {
			return $this->contactPersonEmail->forContact(contactData: $contactData);
		}

		return (string)($contactData['email'] ?? $contactData['e-mailadres'] ?? '');
	}//end contactPersonEmail()

	/**
	 * Gets the OpenRegister ObjectService if available
	 *
	 * @return \OCA\OpenRegister\Contract\ObjectServiceInterface|null ObjectService instance or null
	 * @throws \RuntimeException If service is not available
	 */
	private function getObjectService(): ?\OCA\OpenRegister\Contract\ObjectServiceInterface {
		if (in_array('openregister', $this->_appManager->getInstalledApps()) === true) {
			return $this->_container->get('OCA\OpenRegister\Service\ObjectService');
		}

		throw new \RuntimeException('OpenRegister service is not available.');
	}//end getObjectService()

	/**
	 * Generates a username from contact data with fallback strategies
	 *
	 * @param array $contactData The contact data array
	 *
	 * @return string Generated username
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function generateUsernameFromContactData(array $contactData): string {
		// Strategy 1: full email address (PRIORITY). Strategies 2 and 3: name-based candidates.
		$candidates = [$this->emailUsernameCandidate(email: ($contactData['email'] ?? $contactData['e-mailadres'] ?? ''))];
		foreach ([...$candidates, ...$this->nameUsernameCandidates(contactData: $contactData)] as $candidate) {
			if ($candidate !== null && $this->isValidUsername(username: $candidate) === true) {
				return $candidate;
			}
		}

		// Strategy 4: timestamp fallback ('user' plus digits is always a valid username).
		return 'user' . time();
	}//end generateUsernameFromContactData()

	/**
	 * Builds the username candidate from an email address, without subaddressing and invalid characters.
	 *
	 * @param string $email The email address, possibly empty
	 *
	 * @return string|null The candidate, or null when the email has no @
	 */
	private function emailUsernameCandidate(string $email): ?string {
		if (empty($email) === false && strpos($email, '@') !== false) {
			return $this->sanitizeEmailForUsername(email: $email);
		}

		return null;
	}//end emailUsernameCandidate()

	/**
	 * Builds the name-based username candidates: firstname.lastname, then firstnamelastname.
	 *
	 * @param array<string, mixed> $contactData The contact person data
	 *
	 * @return array<int, string> The candidates, empty when a name part is empty
	 */
	private function nameUsernameCandidates(array $contactData): array {
		[$first, $last] = $this->cleanNameParts(voornaam: ($contactData['voornaam'] ?? ''), lastName: ($contactData['achternaam'] ?? ''));
		if ($first === '' || $last === '') {
			return [];
		}

		return [$first . '.' . $last, $first . $last];
	}//end nameUsernameCandidates()

	/**
	 * Validates if a username meets Nextcloud requirements.
	 *
	 * @param string $username The username to validate.
	 *
	 * @return bool True if valid, false otherwise.
	 */
	private function isValidUsername(string $username): bool {
		if (empty($username) === true) {
			return false;
		}

		// Basic validation rules (adjust based on your Nextcloud configuration).
		if (strlen($username) < 3 || strlen($username) > 64) {
			return false;
		}

		// Must start with alphanumeric.
		if (preg_match('/^[a-z0-9]/', $username) === 0) {
			return false;
		}

		// Only allow alphanumeric, dots, underscores, dashes, and @ (matching Nextcloud's allowed chars).
		if (preg_match('/^[a-z0-9._@\-]+$/', $username) === 0) {
			return false;
		}

		return true;
	}//end isValidUsername()

	/**
	 * Sanitizes an email address for use as a Nextcloud username.
	 *
	 * Strips subaddressing (the +tag part) from the local part of the email,
	 * since Nextcloud does not allow + in usernames. For example,
	 * "user+tag@example.com" becomes "user@example.com".
	 *
	 * @param string $email The email address to sanitize.
	 *
	 * @return string The sanitized email suitable for use as a username.
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function sanitizeEmailForUsername(string $email): string {
		$lowered = strtolower(trim($email));

		// Strip subaddressing (+tag) from the local part of the email.
		if (strpos($lowered, '+') !== false && strpos($lowered, '@') !== false) {
			$parts = explode(separator: '@', string: $lowered, limit: 2);
			$localPart = preg_replace(pattern: '/\+.*$/', replacement: '', subject: $parts[0]);
			$lowered = $localPart . '@' . $parts[1];
		}

		// Remove any remaining characters not allowed in Nextcloud usernames.
		$lowered = preg_replace(pattern: '/[^a-z0-9._@\-]/', replacement: '', subject: $lowered);

		return $lowered ?? '';
	}//end sanitizeEmailForUsername()

	/**
	 * Validates an email address for use as a Nextcloud username.
	 * Returns null if valid, or an error message string if invalid.
	 *
	 * If the email contains subaddressing (a +tag), it is stripped before
	 * validation since Nextcloud does not support + in usernames. The
	 * sanitized form will be used as the actual username.
	 *
	 * @param string $email The email address to validate.
	 *
	 * @return string|null Null if valid, error message if invalid.
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	#[Override]
	public function validateEmailForUsername(string $email): ?string {
		if (empty($email) === true) {
			return 'No email address found on the contact person.';
		}

		if (strpos(haystack: $email, needle: '@') === false) {
			return "The email address \"{$email}\" is not a valid email address (missing @).";
		}

		return $this->usernameLengthProblem(email: $email);
	}//end validateEmailForUsername()

	/**
	 * Describes why the sanitized email is too short or too long for a username.
	 *
	 * @param string $email The email address
	 *
	 * @return string|null The problem, or null when the length is fine
	 */
	private function usernameLengthProblem(string $email): ?string {
		// Sanitize the email by stripping subaddressing and removing invalid chars.
		$length = strlen($this->sanitizeEmailForUsername(email: $email));
		if ($length < 3) {
			return "The email address \"{$email}\" is too short to be used as a username (minimum 3 characters).";
		}

		if ($length > 64) {
			return "The email address \"{$email}\" is too long to be used as a username (maximum 64 characters).";
		}

		return null;
	}//end usernameLengthProblem()

	/**
	 * Ensures username is unique by adding counter if needed.
	 *
	 * @param string $username The username to check.
	 *
	 * @return string The unique username.
	 */
	private function ensureUniqueUsername(string $username): string {
		$originalUsername = $username;
		$counter = 1;

		while ($this->_userManager->userExists($username) === true) {
			$username = $originalUsername . $counter;
			$counter++;

			// Safety check to prevent infinite loop.
			if ($counter > 9999) {
				$username = $originalUsername . uniqid();
				break;
			}
		}

		return $username;
	}//end ensureUniqueUsername()

	/**
	 * Creates a user account for a contact person.
	 *
	 * @param object $contactPersonObject The contact person object.
	 * @param bool $isFirstContact Whether this is the first contact.
	 *
	 * @return \OCP\IUser|null The created user or null if failed.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $isFirstContact is a simple role-assignment toggle
	 * @spec                                        openspec/specs/sc-handlers/spec.md
	 */
	#[Override]
	public function createUserAccount(object $contactPersonObject, bool $isFirstContact = false): ?\OCP\IUser {
		try {
			return $this->createFromContact(contactPersonObject: $contactPersonObject, isFirstContact: $isFirstContact);
		} catch (\Exception $e) {
			$data = $contactPersonObject->getObject();
			$failed = ['id' => $contactPersonObject->getId(), 'username' => ($data['username'] ?? 'unknown')];
			$failed['email'] = ($data['email'] ?? $data['e-mailadres'] ?? 'unknown');
			$this->logCreationException(exception: $e, failed: $failed);
			return null;
		}//end try
	}//end createUserAccount()

	/**
	 * Creates or refreshes the user of a contact person.
	 *
	 * @param object $contactPersonObject The contact person object
	 * @param bool   $isFirstContact      Whether this is the first contact
	 *
	 * @return \OCP\IUser|null The user or null when it could not be created
	 */
	private function createFromContact(object $contactPersonObject, bool $isFirstContact): ?\OCP\IUser {
		$startTime = microtime(true);
		$context = $this->startContext(contactPersonObject: $contactPersonObject, isFirstContact: $isFirstContact);
		if (empty($context['email']) === true) {
			$this->_logger->error('❌ USER CREATION FAILED - NO EMAIL', ['app' => 'stackiq', 'contactpersoonId' => $context['contactId']]);
			return null;
		}

		$username = $context['objectData']['username'] ?? '';
		if (empty($username) === true) {
			$username = $this->generateLoggedUsername(objectData: $context['objectData'], context: $context);
		}

		$context += ['username' => $username, 'startTime' => $startTime];
		return ($this->findExistingUser(context: $context) ?? $this->createNewUser(contactPersonObject: $contactPersonObject, context: $context));
	}//end createFromContact()

	/**
	 * Builds the creation context of a contact person and logs the start.
	 *
	 * @param object $contactPersonObject The contact person object
	 * @param bool   $isFirstContact      Whether this is the first contact
	 *
	 * @return array<string, mixed> The creation context
	 */
	private function startContext(object $contactPersonObject, bool $isFirstContact): array {
		$objectData = $contactPersonObject->getObject();
		$context = ['app' => 'stackiq', 'contactId' => $contactPersonObject->getId(), 'isFirstContact' => $isFirstContact];
		$context['email'] = $this->contactPersonEmail(contactData: $objectData);
		$context['organizationUuid'] = ($objectData['organisation'] ?? $objectData['organization'] ?? '');
		$this->_logger->debug('User account creation started', $context);

		return $context + ['objectData' => $objectData];
	}//end startContext()

	/**
	 * Generates a username from the contact data and logs it.
	 *
	 * @param array<string, mixed> $objectData The contact person data
	 * @param array<string, mixed> $context    The log context of the creation
	 *
	 * @return string The generated username
	 */
	private function generateLoggedUsername(array $objectData, array $context): string {
		$this->_logger->info('[USER] Step 1: Generating username', ['contactId' => $context['contactId'], 'email' => $context['email']]);
		$username = $this->generateUsernameFromContactData(contactData: $objectData);
		$this->_logger->critical('📝 USERNAME GENERATED', $context + ['generatedUsername' => $username]);

		return $username;
	}//end generateLoggedUsername()

	/**
	 * Logs an exception thrown while creating a user account.
	 *
	 * @param \Exception           $exception The exception
	 * @param array<string, mixed> $failed    The contact id, email and username
	 *
	 * @return void
	 */
	private function logCreationException(\Exception $exception, array $failed): void {
		$this->_logger->error(
			'💥 USER CREATION EXCEPTION',
			['app' => 'stackiq', 'contactpersoonId' => $failed['id'], 'email' => $failed['email'], 'username' => $failed['username']]
			+ ['exception' => $exception->getMessage(), 'exception_class' => get_class($exception), 'exception_code' => $exception->getCode()]
			+ ['file' => $exception->getFile(), 'line' => $exception->getLine(), 'trace' => $exception->getTraceAsString()]
		);
	}//end logCreationException()

	/**
	 * Finds the user a contact person already has, by email and then by username, and refreshes it.
	 *
	 * @param array<string, mixed> $context The creation context
	 *
	 * @return \OCP\IUser|null The refreshed user, or null when none exists
	 */
	private function findExistingUser(array $context): ?\OCP\IUser {
		$email = $context['email'];
		$this->_logger->info('[USER] Step 2: Checking existing user by email', ['email' => $email]);
		$user = null;
		if ($this->_userManager->userExists($email) === true) {
			$user = $this->_userManager->get($email);
		}

		if (empty($user) === false) {
			$this->_logger->critical('♻️ USER EXISTS BY EMAIL', ['app' => 'stackiq', 'email' => $email, 'contactpersoonId' => $context['contactId']]);
			return $this->refreshExistingUser(user: $user, context: $context + ['done' => '✅ EXISTING USER UPDATED']);
		}

		return $this->findExistingUserByUsername(context: $context);
	}//end findExistingUser()

	/**
	 * Finds the user a contact person already has by username and refreshes it.
	 *
	 * @param array<string, mixed> $context The creation context
	 *
	 * @return \OCP\IUser|null The refreshed user, or null when none exists
	 */
	private function findExistingUserByUsername(array $context): ?\OCP\IUser {
		$this->_logger->info('[USER] Step 3: Checking existing user by username', ['username' => $context['username']]);
		$user = $this->_userManager->get($context['username']);
		if (empty($user) === true) {
			return null;
		}

		$this->_logger->critical(
			'♻️ USER EXISTS BY USERNAME',
			['app' => 'stackiq', 'username' => $context['username'], 'contactpersoonId' => $context['contactId']]
		);
		return $this->refreshExistingUser(user: $user, context: $context + ['done' => '✅ EXISTING USER UPDATED BY USERNAME']);
	}//end findExistingUserByUsername()

	/**
	 * Stores the organisation, names and groups on an existing user and logs the result.
	 *
	 * @param \OCP\IUser           $user    The existing user
	 * @param array<string, mixed> $context The creation context, with the final log message under done
	 *
	 * @return \OCP\IUser The refreshed user
	 */
	private function refreshExistingUser(\OCP\IUser $user, array $context): \OCP\IUser {
		if (empty($context['organizationUuid']) === false) {
			$this->storeUserOrganizationUuid(user: $user, organizationUuid: $context['organizationUuid']);
		}

		$this->storeContactNameFields(user: $user, contactData: $context['objectData']);
		$this->assignUserGroups(user: $user, objectData: $context['objectData'], isFirstContact: $context['isFirstContact']);
		$this->_logger->critical(
			$context['done'],
			['app' => 'stackiq', 'username' => $user->getUID(), 'email' => $context['email'], 'organizationUuid' => $context['organizationUuid']]
		);

		return $user;
	}//end refreshExistingUser()

	/**
	 * Creates a new Nextcloud user for a contact person and sends the welcome email.
	 *
	 * @param object               $contactPersonObject The contact person object
	 * @param array<string, mixed> $context             The creation context
	 *
	 * @return \OCP\IUser|null The created user or null when creation returned nothing
	 */
	private function createNewUser(object $contactPersonObject, array $context): ?\OCP\IUser {
		$username = $context['username'];
		$user = $this->provisionUser(context: $context);
		if ($user === null) {
			return null;
		}

		// Note: filesystem pre-warming via exec() has been removed: it used \OC::$server (fatal on NC 34)
		// and risked a fork bomb from an unauthenticated path. NC sets up the filesystem on first login.
		$context['displayName'] = $this->configureNewUser(user: $user, context: $context);
		$objectData = $this->withUsernameAndRole(user: $user, context: $context);
		$contactPersonObject->setObject($objectData);
		$this->grantPortalAccount(user: $user, organizationUuid: $context['organizationUuid']);
		$this->_logger->info('[USER] Step 7: Sending user creation email', ['username' => $username, 'email' => $context['email']]);
		$this->sendUserCreationEmail(user: $user, objectData: $objectData);
		$this->_logger->critical('🎉 USER ACCOUNT CREATION COMPLETED', $this->completionContext(context: $context));

		return $user;
	}//end createNewUser()

	/**
	 * Creates the Nextcloud user with a random policy password and logs the outcome.
	 *
	 * @param array<string, mixed> $context The creation context
	 *
	 * @return \OCP\IUser|null The created user or null when createUser returned nothing
	 */
	private function provisionUser(array $context): ?\OCP\IUser {
		$log = ['app' => 'stackiq', 'username' => $context['username'], 'email' => $context['email']];
		$this->_logger->critical('🚀 CREATING NEW USER ACCOUNT', $log + ['contactId' => $context['contactId']]);
		$user = $this->_userManager->createUser(uid: $context['username'], password: $this->generatePolicyPassword());
		if (empty($user) === true) {
			$this->_logger->error(
				'❌ USER CREATION RETURNED NULL',
				$log + ['contactpersoonId' => $context['contactId'], 'note' => 'No exception thrown but createUser returned null']
			);
			return null;
		}

		$this->_logger->critical('🎊 NEW USER ACCOUNT CREATED', $log + ['contactId' => $context['contactId'], 'userId' => $user->getUID()]);

		return $user;
	}//end provisionUser()

	/**
	 * Builds the log context of a completed user creation.
	 *
	 * @param array<string, mixed> $context The creation context
	 *
	 * @return array<string, mixed> The log context
	 */
	private function completionContext(array $context): array {
		return [
			'app' => 'stackiq',
			'contactpersoonId' => $context['contactId'],
			'username' => $context['username'],
			'email' => $context['email'],
			'displayName' => $context['displayName'],
			'organizationUuid' => $context['organizationUuid'],
			'creationTime' => (string) round(microtime(true) - $context['startTime'], 3) . 's',
		];
	}//end completionContext()

	/**
	 * Builds a password that satisfies the Nextcloud default policy (10+ chars, upper, lower, digit, special).
	 *
	 * @return string The random password
	 */
	private function generatePolicyPassword(): string {
		$random = $this->_secureRandom;
		return $random->generate(length: 4, characters: ISecureRandom::CHAR_UPPER)
			. $random->generate(length: 4, characters: ISecureRandom::CHAR_LOWER)
			. $random->generate(length: 2, characters: ISecureRandom::CHAR_DIGITS)
			. $random->generate(length: 2, characters: '!@#$%^&*()-_=+[]');
	}//end generatePolicyPassword()

	/**
	 * Sets email, display name, names, organisation and groups on a new user.
	 *
	 * @param \OCP\IUser           $user    The new user
	 * @param array<string, mixed> $context The creation context
	 *
	 * @return string The display name that was set
	 */
	private function configureNewUser(\OCP\IUser $user, array $context): string {
		$objectData = $context['objectData'];
		$this->_logger->info('[USER] Step 4: Setting user details', ['username' => $context['username']]);
		$user->setEMailAddress($context['email']);
		$displayName = $this->getDisplayNameFromContactData(contactData: $objectData);
		$user->setDisplayName($displayName);
		$this->storeContactNameFields(user: $user, contactData: $objectData);
		$this->_logger->critical('📋 USER DETAILS SET', $this->detailsContext(context: $context, displayName: $displayName));
		$this->storeNewUserOrganization(user: $user, context: $context);

		return $displayName;
	}//end configureNewUser()

	/**
	 * Stores the organisation UUID on a new user when the contact person has one.
	 *
	 * @param \OCP\IUser           $user    The new user
	 * @param array<string, mixed> $context The creation context
	 *
	 * @return void
	 */
	private function storeNewUserOrganization(\OCP\IUser $user, array $context): void {
		if (empty($context['organizationUuid']) === false) {
			$log = ['username' => $context['username'], 'organizationUuid' => $context['organizationUuid']];
			$this->_logger->info('[USER] Step 5: Storing organization UUID', $log);
			$this->storeUserOrganizationUuid(user: $user, organizationUuid: $context['organizationUuid']);
		}
	}//end storeNewUserOrganization()

	/**
	 * Builds the log context of the details set on a new user.
	 *
	 * @param array<string, mixed> $context     The creation context
	 * @param string               $displayName The display name
	 *
	 * @return array<string, mixed> The log context
	 */
	private function detailsContext(array $context, string $displayName): array {
		$data = $context['objectData'];
		return [
			'app' => 'stackiq',
			'username' => $context['username'],
			'email' => $context['email'],
			'displayName' => $displayName,
			'firstName' => ($data['voornaam'] ?? ''),
			'middleName' => ($data['tussenvoegsel'] ?? ''),
			'lastName' => ($data['achternaam'] ?? ''),
			'role' => ($data['role'] ?? ''),
		];
	}//end detailsContext()

	/**
	 * Assigns the groups of a new user and returns the contact data with the username and auto-assigned role.
	 *
	 * @param \OCP\IUser           $user    The new user
	 * @param array<string, mixed> $context The creation context
	 *
	 * @return array<string, mixed> The updated contact person data
	 */
	private function withUsernameAndRole(\OCP\IUser $user, array $context): array {
		$username = $context['username'];
		$this->_logger->info('[USER] Step 6: Assigning user groups', ['username' => $username, 'isFirstContact' => $context['isFirstContact']]);
		$assignedRole = $this->assignUserGroups(user: $user, objectData: $context['objectData'], isFirstContact: $context['isFirstContact']);
		// Read the existing roles BEFORE writing username: assigning a key narrows the inferred array shape.
		$objectData = $context['objectData'];
		$currentRoles = ($objectData['roles'] ?? []);
		$objectData['username'] = $username;
		if (empty($assignedRole) === false && (empty($currentRoles) === true || is_array($currentRoles) === false)) {
			$objectData['roles'] = [$assignedRole];
			$this->_logger->info('Auto-populated rollen field on contactpersoon', ['username' => $username, 'assignedRole' => $assignedRole]);
		}

		return $objectData;
	}//end withUsernameAndRole()

	/**
	 * Assigns user groups based on organization type and roles
	 *
	 * @param \OCP\IUser $user The user to assign groups to
	 * @param array $objectData The contact person data
	 * @param bool $isFirstContact Whether this is the first contact for the organization
	 *
	 * @return void
	 */

	/**
	 * Assign user to appropriate groups based on their role and organization.
	 *
	 * Users are NOT added to generic groups or organization-specific groups.
	 * Users are tied to organization entities in OpenRegister instead.
	 *
	 * @param \OCP\IUser $user The user to assign groups to.
	 * @param array $objectData The contactpersoon object data.
	 * @param bool $isFirstContact Whether this is the first contact of the organization.
	 *
	 * @return string
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $isFirstContact is a simple role-assignment toggle
	 */
	private function assignUserGroups(\OCP\IUser $user, array $objectData, bool $isFirstContact = false): string {
		$assignedRole = '';

		try {
			$organizationId = $objectData['organisation'] ?? $objectData['organization'] ?? '';

			// A first contact is NOT added to the organisation admin groups.
			// That automatic assignment was switched off on purpose in commit
			// bc4dc9ea ("users should be assigned groups explicitly via the
			// admin UI"), by making getOrganizationAdminGroups() (now RoleGroupSettings)
			// return an empty list. stackiq#1136 made that getter read the saved
			// list again for the settings page and the export permission, so
			// the assignment is left out here instead of being revived.

			// Assign role based on organization type.
			$assignment   = $this->assignRoleByOrganizationType(user: $user, organizationId: $organizationId);
			$assignedRole = $assignment['assignedRole'];

			// Users are now tied to organisation entities in OpenRegister.
			// No need to add to organization-specific groups.
			$this->logGroupAssignment(
				user: $user,
				assignment: $assignment,
				organizationId: $organizationId,
				isFirstContact: $isFirstContact
			);
		} catch (\Exception $e) {
			$this->_logger->error(
				'Failed to assign user groups: ' . $e->getMessage(),
				[
					'username' => $user->getUID(),
					'exception' => $e,
				]
			);
		}//end try

		return $assignedRole;
	}//end assignUserGroups()

	/**
	 * Log the outcome of a user group assignment.
	 *
	 * @param \OCP\IUser $user           The user that was assigned.
	 * @param array       $assignment     The role assignment result.
	 * @param mixed       $organizationId The organisation the contact belongs to.
	 * @param bool        $isFirstContact Whether this is the first contact of the organization.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $isFirstContact is a simple role-assignment toggle
	 */
	private function logGroupAssignment(\OCP\IUser $user, array $assignment, mixed $organizationId, bool $isFirstContact): void {
		// Users are tied to organisation entities in OpenRegister, so only a first contact gets the admin group name logged.
		$organizationAdminGroupsValue = [];
		if ($isFirstContact === true) {
			$organizationAdminGroupsValue = ['gebruik-beheerder'];
		}

		$this->_logger->info(
			'Successfully assigned user groups based on organization type',
			[
				'username' => $user->getUID(),
				'isFirstContact' => $isFirstContact,
				'organizationAdminGroups' => $organizationAdminGroupsValue,
				'organizationId' => $organizationId,
				'roleGroup' => $assignment['roleGroup'] ?? 'none',
				'organizationType' => $assignment['organizationType'] ?? 'unknown',
				'assignedRollenEnum' => $assignment['assignedRole'],
			]
		);
	}//end logGroupAssignment()

	/**
	 * Put the user in the role group that belongs to the organisation's type.
	 *
	 * @param \OCP\IUser $user           The user.
	 * @param mixed       $organizationId The organisation id (empty when the contact has none).
	 *
	 * @return array{assignedRole: string, roleGroup: mixed, organizationType: mixed} The roles enum value, and the group and
	 *                                                                                type behind it (null without organisation).
	 */
	private function assignRoleByOrganizationType(\OCP\IUser $user, mixed $organizationId): array {
		if (empty($organizationId) === true) {
			return ['assignedRole' => '', 'roleGroup' => null, 'organizationType' => null];
		}

		$organizationType = $this->getOrganizationType(organizationId: (string)$organizationId);
		$roleGroup        = $this->getRoleGroupByOrganizationType(organizationType: $organizationType);
		$result           = ['assignedRole' => '', 'roleGroup' => $roleGroup, 'organizationType' => $organizationType];
		$context          = ['username' => $user->getUID(), 'organizationId' => $organizationId, 'organizationType' => $organizationType];

		if (empty($roleGroup) === true) {
			$this->_logger->warning('No role mapping found for organization type', $context);
			return $result;
		}

		$result['assignedRole'] = $this->applyOrganizationTypeRole(user: $user, context: ($context + ['assignedRole' => $roleGroup]));

		return $result;
	}//end assignRoleByOrganizationType()

	/**
	 * Add the user to the role group of the organisation's type and log the assignment.
	 *
	 * @param \OCP\IUser          $user    The user.
	 * @param array<string, mixed> $context The log context: username, organizationId, organizationType and the
	 *                                      `assignedRole` group name.
	 *
	 * @return string The roles enum value (title case) of the group.
	 */
	private function applyOrganizationTypeRole(\OCP\IUser $user, array $context): string {
		$roleGroup = $context['assignedRole'];
		$this->addUserToGroupWithCheck(user: $user, groupName: $roleGroup, type: 'organization-type-role');

		// Map the lowercase group name to the title-case enum value for the rollen field.
		$enumValue = $this->mapGroupNameToRolesEnum(groupName: $roleGroup);
		$this->_logger->info('Assigned role based on organization type', ($context + ['rollenEnumValue' => $enumValue]));

		return $enumValue;
	}//end applyOrganizationTypeRole()

	/**
	 * Maps a lowercase group name to the title-case rollen enum value
	 *
	 * The contactpersoon schema uses title-case enum values (e.g., "Gebruik-beheerder")
	 * while Nextcloud groups use lowercase (e.g., "gebruik-beheerder").
	 *
	 * @param string $groupName The lowercase group name
	 *
	 * @return string The title-case enum value for the rollen field
	 */
	private function mapGroupNameToRolesEnum(string $groupName): string {
		$mapping = [
			'aanbod-beheerder' => 'Aanbod-beheerder',
			'gebruik-beheerder' => 'Gebruik-beheerder',
			'gebruik-raadpleger' => 'Gebruik-raadpleger',
			'functioneel-beheerder' => 'Functioneel-beheerder',
			'organisatie-beheerder' => 'Organisatie-beheerder',
		];

		return $mapping[strtolower(trim($groupName))] ?? '';
	}//end mapGroupNameToRollenEnum()

	/**
	 * Gets the mapping of allowed roles to group names
	 *
	 * @return array Array mapping role names to group names
	 */
	private function getAllowedRoleGroups(): array {
		return [
			'Aanbod-beheerder' => 'Aanbod-beheerder',
			'Gebruik-beheerder' => 'Gebruik-beheerder',
			'Gebruik-raadpleger' => 'Gebruik-raadpleger',
			'Functioneel-beheerder' => 'Functioneel-beheerder',
			'VNG-raadpleger' => 'VNG-raadpleger',
			'Organisatie-beheerder' => 'Organisatie-beheerder',
			'Ambtenaar' => 'Ambtenaar',
		];
	}//end getAllowedRoleGroups()

	/**
	 * Adds a user to a group, creating the group if it doesn't exist
	 *
	 * @param \OCP\IUser $user The user to add
	 * @param string $groupName The group name
	 * @param string $type The type of group assignment (for logging)
	 *
	 * @return void
	 */
	private function addUserToGroup(\OCP\IUser $user, string $groupName, string $type): void {
		try {
			$group = $this->_groupManager->get($groupName);
			if ($group === null) {
				$group = $this->_groupManager->createGroup($groupName);
				if (empty($group) === false) {
					$this->_logger->info(
						'Created group for user assignment',
						['groupName' => $groupName, 'type' => $type]
					);
				}
			}

			if ($group !== null && $group->inGroup($user) === false) {
				$group->addUser($user);
				$this->_logger->info(
					'Added user to group',
					$this->groupLogContext(user: $user, groupName: $groupName, type: $type)
				);
			}
		} catch (\Exception $e) {
			$this->_logger->error(
				'Failed to add user to group: ' . $e->getMessage(),
				$this->groupLogContext(user: $user, groupName: $groupName, type: $type) + ['exception' => $e]
			);
		}//end try
	}//end addUserToGroup()

	/**
	 * Adds a user to a group only if the group exists, does not create new groups
	 *
	 * @param \OCP\IUser $user The user to add to the group
	 * @param string $groupName The name of the group
	 * @param string $type The type of group assignment for logging
	 *
	 * @return void
	 */
	private function addUserToGroupWithCheck(\OCP\IUser $user, string $groupName, string $type): void {
		try {
			$group = $this->_groupManager->get($groupName);

			if ($group === null) {
				$this->_logger->warning(
					'Group does not exist, skipping user assignment',
					$this->groupLogContext(user: $user, groupName: $groupName, type: $type)
				);
				return;
			}

			if ($group->inGroup($user) === true) {
				$this->_logger->debug(
					'User already in group',
					$this->groupLogContext(user: $user, groupName: $groupName, type: $type)
				);
				return;
			}

			$group->addUser($user);
			$this->_logger->info(
				'Added user to existing group',
				$this->groupLogContext(user: $user, groupName: $groupName, type: $type)
			);
		} catch (\Exception $e) {
			$this->_logger->error(
				'Failed to add user to group with check: ' . $e->getMessage(),
				$this->groupLogContext(user: $user, groupName: $groupName, type: $type) + ['exception' => $e]
			);
		}//end try
	}//end addUserToGroupWithCheck()

	/**
	 * The log context of a group assignment: who, which group and why.
	 *
	 * @param \OCP\IUser $user      The user.
	 * @param string     $groupName The group name.
	 * @param string     $type      The type of group assignment.
	 *
	 * @return array{username: string, groupName: string, type: string}
	 */
	private function groupLogContext(\OCP\IUser $user, string $groupName, string $type): array {
		return ['username' => $user->getUID(), 'groupName' => $groupName, 'type' => $type];
	}//end groupLogContext()

	/**
	 * Updates user groups when contact person data changes
	 * Note: Role assignment is now based on organization type, not individual roles
	 *
	 * @param \OCP\IUser $user The user to update
	 * @param array $contactData The updated contact person data
	 *
	 * @return void
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	#[Override]
	public function updateUserGroupsFromContactData(\OCP\IUser $user, array $contactData): void {
		try {
			$organizationId = ($contactData['organisation'] ?? $contactData['organization'] ?? '');
			if (empty($organizationId) === true) {
				$this->_logger->warning('No organization ID found for user group update', ['username' => $user->getUID()]);
				return;
			}

			$this->updateRoleGroupForOrganization(user: $user, organizationId: (string) $organizationId);
		} catch (\Exception $e) {
			$this->_logger->error('Failed to update user groups from contact data: ' . $e->getMessage(), ['username' => $user->getUID(), 'exception' => $e]);
		}//end try
	}//end updateUserGroupsFromContactData()

	/**
	 * Moves a user to the role group that belongs to the type of its organisation.
	 *
	 * @param \OCP\IUser $user           The user
	 * @param string      $organizationId The organisation id
	 *
	 * @return void
	 */
	private function updateRoleGroupForOrganization(\OCP\IUser $user, string $organizationId): void {
		$organizationType = $this->getOrganizationType(organizationId: $organizationId);
		$newRoleGroup = $this->getRoleGroupByOrganizationType(organizationType: $organizationType);
		$log = ['username' => $user->getUID(), 'organizationId' => $organizationId, 'organizationType' => $organizationType];
		if (empty($newRoleGroup) === true) {
			$this->_logger->warning('No role group mapping found for organization type during update', $log);
			return;
		}

		$this->removeOldRoleGroups(user: $user, keep: $newRoleGroup);
		// Add user to new role group if it exists.
		$this->addUserToGroupWithCheck(user: $user, groupName: $newRoleGroup, type: 'organization-type-role-update');
		$this->_logger->info('Updated user groups based on organization type', $log + ['assignedRole' => $newRoleGroup]);
	}//end updateRoleGroupForOrganization()

	/**
	 * Removes a user from the organisation type role groups other than the one to keep.
	 *
	 * @param \OCP\IUser $user The user
	 * @param string      $keep The role group the user keeps
	 *
	 * @return void
	 */
	private function removeOldRoleGroups(\OCP\IUser $user, string $keep): void {
		foreach (array_diff(['gebruik-beheerder', 'aanbod-beheerder'], [$keep]) as $roleGroup) {
			$group = $this->_groupManager->get($roleGroup);
			if ($group !== null && $group->inGroup($user) === true) {
				$group->removeUser($user);
				$log = ['username' => $user->getUID(), 'groupName' => $roleGroup, 'reason' => 'organization type changed'];
				$this->_logger->info('Removed user from old organization type role group', $log);
			}
		}
	}//end removeOldRoleGroups()

	/*
	 * NO updateUserGroupsFromRoles() HERE.
	 *
	 * It was already `@deprecated`, logged "role assignment now based on
	 * organization type" on every call, ignored both of its `$newRoles` /
	 * `$oldRoles` arguments, and forwarded to
	 * `updateUserGroupsFromContactData()` — the live method. It had no caller,
	 * so the backward compatibility it existed for had no consumer either.
	 * Group membership is a permission fact; a second, role-shaped entry point
	 * into it is a surface, not a convenience.
	 */

	/*
	 * `findContactPersonByUsername()` was REMOVED here.
	 *
	 * It was `private` and had no caller anywhere in the app — phpstan reported
	 * it as unused. It was also broken in a way no caller could have survived:
	 * it invoked `findAll($searchFilters, $registerId, $contactPersonSchemaId)`
	 * POSITIONALLY against a contract whose signature is
	 * `findAll(array $config, bool $_rbac, bool $_multitenancy)`, so the
	 * register id would have landed in `$_rbac` and the schema id in
	 * `$_multitenancy`, and the search would have run unscoped. It also read
	 * `$contactPersonSchemaId === false` on a method that returns `?int`.
	 *
	 * Deleted rather than repaired: reviving it means designing the lookup, and
	 * `ContactpersoonService` already owns username→contactpersoon resolution
	 * through the published contract.
	 */

	/**
	 * Gets the organization group for a given organization ID
	 *
	 * @param string $organizationId The organization ID
	 *
	 * @return \OCP\IGroup|null The organization group or null if not found
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function getOrganizationGroup(string $organizationId): ?\OCP\IGroup {
		try {
			return $this->groupOfOrganization(organizationObject: $this->findOrganizationObject(organizationId: $organizationId));
		} catch (\Exception $e) {
			$this->_logger->error('Failed to get organization group: ' . $e->getMessage(), ['organizationId' => $organizationId, 'exception' => $e]);
			return null;
		}//end try
	}//end getOrganizationGroup()

	/**
	 * Finds the organisatie object with the register and schema context.
	 *
	 * @param string $organizationId The organisation id
	 *
	 * @return object|null The object, or null when OpenRegister or the register configuration is not available
	 */
	private function findOrganizationObject(string $organizationId): ?object {
		$objectService = $this->getObjectService();
		$options = null;
		if ($objectService !== null) {
			$options = $this->organizationFindOptions();
		}

		if ($options === null) {
			return null;
		}

		return $objectService->find(id: $organizationId, options: $options);
	}//end findOrganizationObject()

	/**
	 * Returns the Nextcloud group named on an organisation object.
	 *
	 * @param object|null $organizationObject The organisation object
	 *
	 * @return \OCP\IGroup|null The group, or null when the object has none
	 */
	private function groupOfOrganization(?object $organizationObject): ?\OCP\IGroup {
		if (empty($organizationObject) === true) {
			return null;
		}

		$groupId = ($organizationObject->getObject()['group'] ?? '');
		if (empty($groupId) === true) {
			return null;
		}

		return $this->_groupManager->get($groupId);
	}//end groupOfOrganization()

	/**
	 * Determines if this contact object is the first contact for the organization
	 *
	 * @param object $contactObject The contact object being processed (contactpersoon)
	 * @param array $objectData The contact data
	 *
	 * @return bool True if this is the first contact for the organization
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function isFirstContactForOrganization(object $contactObject, array $objectData): bool {
		// Simplified approach: Default to true so the first contact always gets admin rights.
		// A more sophisticated check can be implemented later if needed to track.
		// whether other contacts already exist for this organization.
		$this->_logger->info(
			'isFirstContactForOrganization: Defaulting to true (simplified)',
			[
				'app' => 'stackiq',
				'contactId' => $contactObject->getId(),
				'contactUuid' => $contactObject->getUuid(),
			]
		);

		return true;
	}//end isFirstContactForOrganization()

	/**
	 * Stores organization UUID in user config for OpenConnector access
	 *
	 * This method stores the organization UUID in the user's 'core' namespace
	 * configuration, making it accessible to other apps like OpenConnector.
	 * It also sets the user's active organisation in OpenRegister so they're
	 * automatically logged into the correct organisation.
	 *
	 * @param IUser $user The user object
	 * @param string|int $organizationUuid The organization UUID (can be string or int)
	 *
	 * @return void
	 */
	private function storeUserOrganizationUuid(IUser $user, string|int $organizationUuid): void {
		try {
			if (empty($organizationUuid) === false) {
				$this->storeOrganizationConfig(user: $user, organizationUuid: $organizationUuid);
			}
		} catch (\Exception $e) {
			$log = ['username' => $user->getUID(), 'organizationUuid' => $organizationUuid, 'organizationUuid_type' => gettype($organizationUuid)];
			$this->_logger->error('Failed to store organization UUID in user config: ' . $e->getMessage(), $log + ['exception' => $e]);
		}//end try
	}//end storeUserOrganizationUuid()

	/**
	 * Stores the organisation UUID in the core config and sets it as the active organisation in OpenRegister.
	 *
	 * @param IUser      $user             The user
	 * @param string|int $organizationUuid The organisation UUID
	 *
	 * @return void
	 */
	private function storeOrganizationConfig(IUser $user, string|int $organizationUuid): void {
		// Convert to string to ensure consistent storage.
		$uuid = (string) $organizationUuid;
		$log = ['username' => $user->getUID(), 'organizationUuid' => $uuid];
		// Store in core config for OpenConnector access.
		$this->config->setUserValue($user->getUID(), 'core', 'organisation', $uuid);
		try {
			$this->config->setUserValue($user->getUID(), 'openregister', 'active_organisation', $uuid);
			$log['organizationUuid_type'] = gettype($organizationUuid);
			$this->_logger->info('Stored organization UUID in user config and set as active organisation', $log);
		} catch (\Exception $e) {
			$log['error'] = $e->getMessage();
			$this->_logger->warning('Failed to set active organisation in OpenRegister config, but core config was successful', $log);
		}//end try
	}//end storeOrganizationConfig()

	/**
	 * Gets a display name from contact data
	 *
	 * @param array $contactData The contact data
	 *
	 * @return string The display name
	 */
	private function getDisplayNameFromContactData(array $contactData): string {
		$parts = array_filter(
			[
				$contactData['voornaam'] ?? '',
				$contactData['tussenvoegsel'] ?? '',
				$contactData['achternaam'] ?? '',
			]
		);

		$fullName = implode(' ', $parts);
		if (empty($fullName) === false) {
			return $fullName;
		}

		return ($contactData['email'] ?? $contactData['e-mailadres'] ?? 'Unknown User');
	}//end getDisplayNameFromContactData()

	/**
	 * Stores contact person name fields in Nextcloud user config
	 *
	 * This method stores the contact person's name fields (firstName, lastName, middleName)
	 * and functie (role) in the Nextcloud user configuration so they can be retrieved
	 * by the /me endpoint in OpenRegister's UserService.
	 *
	 * @param \OCP\IUser $user The user to store fields for
	 * @param array $contactData The contact data containing name fields
	 *
	 * @return void
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function storeContactNameFields(\OCP\IUser $user, array $contactData): void {
		try {
			$names = ['firstName' => ($contactData['voornaam'] ?? ''), 'lastName' => ($contactData['achternaam'] ?? '')];
			$names['middleName'] = ($contactData['tussenvoegsel'] ?? '');
			$role = ($contactData['role'] ?? '');
			// Name fields in the Nextcloud core user config are read by OpenRegister UserService::getCustomNameFields().
			$this->storeNameConfig(user: $user, names: $names);
			$this->storeRoleProperty(user: $user, role: $role);
			$this->syncContactEmail(user: $user, contactData: $contactData);
			$this->_logger->info('Stored contact name fields in user config', ['userId' => $user->getUID(), 'role' => $role] + $names);
		} catch (\Exception $e) {
			$this->_logger->error('Failed to store contact name fields', ['userId' => $user->getUID(), 'error' => $e->getMessage()]);
		}//end try
	}//end storeContactNameFields()

	/**
	 * Stores the non-empty name fields in the core user config.
	 *
	 * @param \OCP\IUser          $user  The user
	 * @param array<string, string> $names The first, middle and last name by config key
	 *
	 * @return void
	 */
	private function storeNameConfig(\OCP\IUser $user, array $names): void {
		foreach ($names as $key => $value) {
			if (empty($value) === false) {
				$this->config->setUserValue($user->getUID(), 'core', $key, $value);
			}
		}
	}//end storeNameConfig()

	/**
	 * Stores the functie as the AccountManager role property, falling back to the user config.
	 *
	 * @param \OCP\IUser $user The user
	 * @param string      $role The functie
	 *
	 * @return void
	 */
	private function storeRoleProperty(\OCP\IUser $user, string $role): void {
		if (empty($role) === true) {
			return;
		}

		try {
			$accountManager = $this->_container->get('OCP\Accounts\IAccountManager');
			$account = $accountManager->getAccount($user);
			// IAccount::getProperty() never returns null: a missing property throws PropertyDoesNotExistException.
			$account->getProperty(\OCP\Accounts\IAccountManager::PROPERTY_ROLE)->setValue($role);
			$accountManager->updateAccount($account);
		} catch (\Exception $e) {
			$this->config->setUserValue($user->getUID(), 'core', 'role', $role);
			$this->logRoleFailure(exception: $e, log: ['userId' => $user->getUID(), 'role' => $role]);
		}//end try
	}//end storeRoleProperty()

	/**
	 * Logs a failed role property update; the role was stored in the user config instead.
	 *
	 * @param \Exception             $exception The failure
	 * @param array<string, string> $log       The user id and functie
	 *
	 * @return void
	 */
	private function logRoleFailure(\Exception $exception, array $log): void {
		$this->_logger->warning('Failed to store functie in AccountManager, stored in user config', $log + ['error' => $exception->getMessage()]);
	}//end logRoleFailure()

	/**
	 * Syncs the contact person's e-mailadres to the user's email property.
	 *
	 * @param \OCP\IUser          $user        The user
	 * @param array<string, mixed> $contactData The contact person data
	 *
	 * @return void
	 */
	private function syncContactEmail(\OCP\IUser $user, array $contactData): void {
		$email = ($contactData['email'] ?? $contactData['e-mailadres'] ?? '');
		if (empty($email) === false && $email !== $user->getEMailAddress()) {
			$user->setEMailAddress($email);
			$this->_logger->info('Updated user email from contactpersoon', ['userId' => $user->getUID(), 'email' => $email]);
		}
	}//end syncContactEmail()

	/**
	 * Handles new contact creation
	 *
	 * @param object $contactObject The contact object
	 *
	 * @return void
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function handleNewContact(object $contactObject): void {
		$this->processLogged(contactObject: $contactObject, event: 'new contact');
	}//end handleNewContact()

	/**
	 * Handles contact update
	 *
	 * @param object $contactObject The contact object
	 *
	 * @return void
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function handleContactUpdate(object $contactObject): void {
		$this->processLogged(contactObject: $contactObject, event: 'contact update');
	}//end handleContactUpdate()

	/**
	 * Process a created or updated contact, logging the event; never throws.
	 *
	 * @param object $contactObject The contact object
	 * @param string $event         What happened to it, for the log ('new contact', 'contact update').
	 *
	 * @return void
	 */
	private function processLogged(object $contactObject, string $event): void {
		try {
			$this->_logger->info('Handling ' . $event, ['objectId' => $contactObject->getId()]);
			$this->processContactpersoon(contactPersonObject: $contactObject);
		} catch (\Exception $e) {
			$this->_logger->error('Failed to handle ' . $event . ': ' . $e->getMessage(), ['objectId' => $contactObject->getId(), 'exception' => $e]);
		}
	}//end processLogged()

	/**
	 * Handles contact deletion
	 *
	 * @param object $contactObject The contact object
	 *
	 * @return void
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function handleContactDeletion(object $contactObject): void {
		try {
			$this->_logger->info('Handling contact deletion', ['objectId' => $contactObject->getId()]);
			// Get the contact data before deletion.
			$username = ($contactObject->getObject()['username'] ?? '');
			if (empty($username) === false) {
				$this->disableDeletedContactUser(username: $username, contactObject: $contactObject);
			}
		} catch (\Exception $e) {
			$this->_logger->error('Failed to handle contact deletion: ' . $e->getMessage(), ['objectId' => $contactObject->getId(), 'exception' => $e]);
		}//end try
	}//end handleContactDeletion()

	/**
	 * Disables the user of a deleted contact person and sends the suspension email.
	 *
	 * @param string $username      The username
	 * @param object $contactObject The deleted contact person object
	 *
	 * @return void
	 */
	private function disableDeletedContactUser(string $username, object $contactObject): void {
		$user = $this->_userManager->get($username);
		if (empty($user) === true) {
			return;
		}

		// The user is disabled, not deleted.
		$user->setEnabled(false);
		$this->_logger->info('User account disabled due to contact deletion', ['username' => $username, 'contactId' => $contactObject->getId()]);
		// Send account suspension notification email.
		$this->sendAccountSuspensionEmail(user: $user);
	}//end disableDeletedContactUser()

	/**
	 * Assigns beheerder role to a user
	 *
	 * @param object $contactPersonObject The contactpersoon object
	 * @param string $username The username
	 * @param string $organizationUuid The organization UUID
	 *
	 * @return void
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function assignBeheerderRole(object $contactPersonObject, string $username, string $organizationUuid): void {
		try {
			$currentRoles = $this->addMaintainerRoleToObject(contactPersonObject: $contactPersonObject);

			if ($currentRoles !== null) {
				$this->_logger->info(
					'Beheerder role added to contactpersoon object, but not saved to prevent event loops',
					[
						'username' => $username,
						'organizationUuid' => $organizationUuid,
						'updatedRoles' => $currentRoles,
						'objectId' => $contactPersonObject->getId(),
					]
				);

				$this->addUserToMaintainerGroup(username: $username);

				$this->_logger->info(
					'Assigned beheerder role to first user in organization',
					[
						'username' => $username,
						'organization' => $organizationUuid,
						'newRoles' => $currentRoles,
					]
				);
			}//end if
		} catch (\Exception $e) {
			$this->_logger->error(
				'Failed to assign beheerder role: ' . $e->getMessage(),
				[
					'username' => $username,
					'organization' => $organizationUuid,
					'exception' => $e,
				]
			);
		}//end try
	}//end assignBeheerderRole()

	/**
	 * Add the maintainer role to the object's roles without saving (saving would loop events).
	 *
	 * @param object $contactPersonObject The contactpersoon object
	 *
	 * @return array<int, mixed>|null The new roles, or null when the role was already present
	 */
	private function addMaintainerRoleToObject(object $contactPersonObject): ?array {
		$objectData = $contactPersonObject->getObject();
		$currentRoles = $objectData['roles'] ?? [];

		if (is_array($currentRoles) === false) {
			$currentRoles = [];
		}

		if (in_array('maintainer', array_map('strtolower', $currentRoles)) === true) {
			return null;
		}

		$currentRoles[] = 'maintainer';
		$objectData['roles'] = $currentRoles;
		$contactPersonObject->setObject($objectData);

		return $currentRoles;
	}//end addMaintainerRoleToObject()

	/**
	 * Add a user to the maintainer (beheerder) group, creating the group when it is missing.
	 *
	 * @param string $username The username.
	 *
	 * @return void
	 */
	private function addUserToMaintainerGroup(string $username): void {
		$maintainerGroup = $this->_groupManager->get('maintainer');
		if ($maintainerGroup === null) {
			$maintainerGroup = $this->_groupManager->createGroup('maintainer');
		}

		if (empty($maintainerGroup) === true) {
			return;
		}

		$user = $this->_userManager->get($username);
		if ($user !== null && $maintainerGroup->inGroup($user) === false) {
			$maintainerGroup->addUser($user);
		}
	}//end addUserToMaintainerGroup()

	/**
	 * Sets a user's manager in Nextcloud
	 *
	 * @param string $username The username
	 * @param string $managerUsername The manager's username
	 *
	 * @return void
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function setUserManager(string $username, string $managerUsername): void {
		$log = ['username' => $username, 'manager' => $managerUsername];
		try {
			if ($this->bothUsersExist(log: $log) === false) {
				return;
			}

			// There is no built-in manager field in Nextcloud, so a user preference is used.
			$this->config->setUserValue($username, 'stackiq', 'manager', $managerUsername);
			$this->_logger->info('Set user manager', $log);
		} catch (\Exception $e) {
			$this->_logger->error('Failed to set user manager: ' . $e->getMessage(), $log + ['exception' => $e]);
		}//end try
	}//end setUserManager()

	/**
	 * Whether the user and the manager both exist; logs a warning when one is missing.
	 *
	 * @param array<string, string> $log The username and manager username
	 *
	 * @return bool True when both exist
	 */
	private function bothUsersExist(array $log): bool {
		// `=== null`, not `=== false`: IUserManager::get() returns ?IUser and signals "no such user" with null.
		$user = $this->_userManager->get($log['username']);
		$manager = $this->_userManager->get($log['manager']);
		if ($user !== null && $manager !== null) {
			return true;
		}

		$exists = ['userExists' => $user !== null, 'managerExists' => $manager !== null];
		$this->_logger->warning('Cannot set manager - user or manager not found', $log + $exists);

		return false;
	}//end bothUsersExist()

	/**
	 * Gets a user's manager
	 *
	 * @param string $username The username
	 *
	 * @return string|null The manager's username or null if not set
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function getUserManager(string $username): ?string {
		try {
			$manager = $this->config->getUserValue($username, 'stackiq', 'manager', '');
			if (empty($manager) === false) {
				return $manager;
			}

			return null;
		} catch (\Exception $e) {
			$this->_logger->error('Failed to get user manager: ' . $e->getMessage(), ['username' => $username, 'exception' => $e]);
			return null;
		}//end try
	}//end getUserManager()

	/**
	 * Give a new contact a portal account on the sign-in portal, scoped to
	 * their organisation. A refusal is logged by PortalSignIn and never stops
	 * the account creation.
	 *
	 * @param IUser $user             The new user.
	 * @param mixed $organizationUuid The contact's organisation; anything but a uuid string gives no account.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/email-delivery/spec.md#requirement-a-contact-gets-a-portal-account-on-the-sign-in-portal-req-013
	 */
	private function grantPortalAccount(IUser $user, mixed $organizationUuid): void {
		if ($this->portalSignIn === null || is_string($organizationUuid) === false || $organizationUuid === '' || $this->portalSignIn->portal() === '') {
			return;
		}

		$this->portalSignIn->grantAccount(
			user: $user,
			organisationUuid: $organizationUuid,
			organisationType: $this->getOrganizationType(organizationId: $organizationUuid)
		);
	}//end grantPortalAccount()

	/**
	 * Gets the organization type for a given organization ID
	 *
	 * @param string $organizationId The organization ID
	 *
	 * @return string The organization type or empty string if not found
	 */
	private function getOrganizationType(string $organizationId): string {
		try {
			$this->_logger->info('Getting organization type', ['organizationId' => $organizationId]);
			$organizationObject = $this->findVoorzieningenObject(organizationId: $organizationId);
			if (empty($organizationObject) === true) {
				$this->_logger->warning('Organization not found', ['organizationId' => $organizationId]);
				return '';
			}

			// Not lowercased here: getRoleGroupByOrganizationType handles that.

			return $this->typeOfOrganization(organizationObject: $organizationObject, organizationId: $organizationId);
		} catch (\Exception $e) {
			// "Object not found" is expected for NC org UUIDs without a matching register organisatie object; the caller handles ''.
			$log = ['organizationId' => $organizationId];
			$this->_logger->warning('Could not determine organization type (org may not be synced yet): ' . $e->getMessage(), $log);
			return '';
		}//end try
	}//end getOrganizationType()

	/**
	 * Reads and logs the type of an organisatie object.
	 *
	 * @param object $organizationObject The organisatie object
	 * @param string $organizationId     The organisation id
	 *
	 * @return string The type, empty when it has none
	 */
	private function typeOfOrganization(object $organizationObject, string $organizationId): string {
		$type = ($organizationObject->getObject()['type'] ?? '');
		$this->_logger->info('Found organization type', ['organizationId' => $organizationId, 'type' => $type, 'normalizedType' => strtolower($type)]);

		return $type;
	}//end typeOfOrganization()

	/**
	 * Finds the organisatie object in the voorzieningen register, without RBAC or multitenancy filtering.
	 *
	 * @param string $organizationId The organisation id
	 *
	 * @return object|null The object, or null when it is not found
	 */
	private function findVoorzieningenObject(string $organizationId): ?object {
		$objectService = $this->getObjectService();
		$config = $this->_container->get(RegisterConfigReaderInterface::class)->getVoorzieningenConfig();
		$options = new ObjectFindOptions(register: ($config['register'] ?? ''), schema: ($config['organisatie_schema'] ?? ''));

		return $objectService->find(id: $organizationId, options: $options, _rbac: false, _multitenancy: false);
	}//end findVoorzieningenObject()

	/**
	 * Maps organization type to role group based on business rules
	 *
	 * Reads the organisation type's default role from RoleGroupMap, keyed on
	 * the stored English enum (Municipality, Supplier, Collaboration,
	 * Community) and editable in the admin role mapping. #520 translated the
	 * enum while this map kept the Dutch keys, so only Community matched
	 * (stackiq#1137); the map now lives in one place for every path.
	 *
	 * @param string $organizationType The organization type (case-insensitive)
	 *
	 * @return string The role group name or empty string if no mapping exists
	 *
	 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-002-a-person-shall-be-in-exactly-the-role-groups-of-the-roles-they-derive
	 */
	private function getRoleGroupByOrganizationType(string $organizationType): string {
		$role = $this->roleGroupMap->defaultRoleForOrganisationType(organisationType: $organizationType);
		if ($role === null) {
			return '';
		}

		return (string) $this->roleGroupMap->roleGroup(role: $role);
	}//end getRoleGroupByOrganizationType()

	/**
	 * Sends user creation email
	 *
	 * @param \OCP\IUser $user The created user
	 * @param array $objectData The contact person data
	 *
	 * @return void
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 * @spec openspec/specs/email-delivery/spec.md#requirement-a-new-contacts-mail-leads-to-the-portal-sign-in-and-a-first-password-req-012
	 */
	private function sendUserCreationEmail(\OCP\IUser $user, array $objectData): void {
		$who = ['username' => $user->getUID(), 'email' => $user->getEMailAddress()];
		try {
			$this->_logger->info('Sending user creation email', $who);
			$organizationData = $this->loadOrganizationDataForEmail(objectData: $objectData);
			if ($organizationData === null) {
				return;
			}

			$success = $this->_emailService->sendUserCreationEmail($this->emailUserData(user: $user, objectData: $objectData), $organizationData);
			$this->logEmailOutcome(success: $success, who: $who);
		} catch (\Exception $e) {
			$this->_logger->error('Exception sending user creation email: ' . $e->getMessage(), $who + ['exception' => $e]);
		}//end try
	}//end sendUserCreationEmail()

	/**
	 * Logs whether the user creation email was sent.
	 *
	 * @param mixed                $success Whether sending succeeded
	 * @param array<string, mixed> $who     The username and email
	 *
	 * @return void
	 */
	private function logEmailOutcome(mixed $success, array $who): void {
		if ($success === true) {
			$this->_logger->info('User creation email sent successfully', $who);
		}

		if ($success !== true) {
			$this->_logger->warning('Failed to send user creation email', $who);
		}
	}//end logEmailOutcome()

	/**
	 * Builds the user data for the user creation email.
	 *
	 * @param \OCP\IUser          $user       The new user
	 * @param array<string, mixed> $objectData The contact person data
	 *
	 * @return array<string, mixed> The email user data
	 */
	private function emailUserData(\OCP\IUser $user, array $objectData): array {
		$userData = ['username' => $user->getUID(), 'email' => $user->getEMailAddress(), 'displayName' => $user->getDisplayName()];
		$userData += ['voornaam' => ($objectData['voornaam'] ?? ''), 'achternaam' => ($objectData['achternaam'] ?? '')];

		return $userData + ['roles' => ($objectData['roles'] ?? []), 'passwordResetUrl' => ($this->portalSignIn?->firstPasswordUrl(user: $user) ?? '')];
	}//end emailUserData()

	/**
	 * Loads the organisation data shown in the user creation email.
	 *
	 * @param array<string, mixed> $objectData The contact person data
	 *
	 * @return array<string, mixed>|null The organisation data (empty when none), or null when the register or schema is not configured
	 */
	private function loadOrganizationDataForEmail(array $objectData): ?array {
		$organizationId = ($objectData['organisation'] ?? $objectData['organization'] ?? '');
		if (empty($organizationId) === true) {
			return [];
		}

		try {
			$options = $this->organizationFindOptions();
			if ($options === null) {
				return null;
			}

			return $this->logOrganizationData(organizationId: $organizationId, found: $this->getObjectService()->find(id: $organizationId, options: $options));
		} catch (\Exception $e) {
			return $this->organizationFailure(exception: $e, organizationId: $organizationId);
		}//end try
	}//end loadOrganizationDataForEmail()

	/**
	 * Logs a failed organisation lookup for the email and returns no organisation data.
	 *
	 * @param \Exception $exception      The failure
	 * @param string     $organizationId The organisation id
	 *
	 * @return array<string, mixed> Always empty
	 */
	private function organizationFailure(\Exception $exception, string $organizationId): array {
		$this->_logger->warning('Failed to get organization data for email: ' . $exception->getMessage(), ['organizationId' => $organizationId]);

		return [];
	}//end organizationFailure()

	/**
	 * Builds the find options of the organisation schema, or null when register or schema is not configured.
	 *
	 * @return ObjectFindOptions|null The find options
	 */
	private function organizationFindOptions(): ?ObjectFindOptions {
		$settings = $this->_container->get(RegisterConfigReaderInterface::class);
		$registerId = $settings->getRegisterIdForObjectType('organization');
		$schemaId = $settings->getSchemaIdForObjectType('organization');
		if ($registerId === null || $schemaId === false) {
			$this->_logger->warning('Register or schema ID not configured for organisatie');
			return null;
		}

		return new ObjectFindOptions(register: $registerId, schema: $schemaId);
	}//end organizationFindOptions()

	/**
	 * Logs the organisation data retrieved for the email and returns it.
	 *
	 * @param string      $organizationId The organisation id
	 * @param object|null $found          The found organisation object
	 *
	 * @return array<string, mixed> The organisation data, empty when not found
	 */
	private function logOrganizationData(string $organizationId, ?object $found): array {
		if (empty($found) === true) {
			return [];
		}

		$data = $found->getObject();
		$this->_logger->info(
			'Retrieved organization data for email',
			['organizationId' => $organizationId, 'organizationUuid' => ($data['id'] ?? 'NOT_SET'), 'organizationName' => ($data['name'] ?? 'NOT_SET')]
		);

		return $data;
	}//end logOrganizationData()

	/**
	 * Processes a contactpersoon object to create an inactive user
	 *
	 * If the contactpersoon object doesn't have a username or user,
	 * this method will create an inactive user account and set the username property.
	 *
	 * @param object $contactPersonObject The contactpersoon object to process
	 * @param bool $isUpdate Whether this is an update operation (defaults to false)
	 *
	 * @return bool True if processing was successful
	 * @throws \Exception If processing fails
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $isUpdate is a simple create-vs-update toggle
	 * @spec                                        openspec/specs/sc-handlers/spec.md
	 */
	public function processContactpersoon(object $contactPersonObject, bool $isUpdate = false): bool {
		try {
			$this->_logger->info('Processing contactpersoon object', ['objectId' => $contactPersonObject->getId(), 'isUpdate' => $isUpdate]);
			$username = ($contactPersonObject->getObject()['username'] ?? '');
			if (empty($username) === true) {
				$this->_logger->info('Username not found or empty, creating inactive user account');
				return $this->provisionInactiveContact(contactPersonObject: $contactPersonObject, isUpdate: $isUpdate);
			}

			return $this->processExistingContact(contactPersonObject: $contactPersonObject, username: $username);
		} catch (\Exception $e) {
			$this->logProcessFailure(exception: $e, contactPersonObject: $contactPersonObject);
			throw $e;
		}//end try
	}//end processContactpersoon()

	/**
	 * Processes a contact person that already has a username: only its organisation membership is ensured.
	 *
	 * @param object $contactPersonObject The contact person object
	 * @param string $username            The existing username
	 *
	 * @return bool Always true
	 */
	private function processExistingContact(object $contactPersonObject, string $username): bool {
		$this->_logger->info('Username already exists, contactpersoon processed', ['username' => $username, 'objectId' => $contactPersonObject->getId()]);
		// Ensure contactpersoon is added to organization (even for existing users).
		$this->ensureContactpersoonInOrganization(contactPersonObject: $contactPersonObject);

		return true;
	}//end processExistingContact()

	/**
	 * Logs a failure while processing a contact person.
	 *
	 * @param \Exception $exception           The failure
	 * @param object     $contactPersonObject The contact person object
	 *
	 * @return void
	 */
	private function logProcessFailure(\Exception $exception, object $contactPersonObject): void {
		$this->_logger->error(
			'Failed to process contactpersoon object: ' . $exception->getMessage(),
			['exception' => $exception, 'objectId' => ($contactPersonObject->getId() ?? 'unknown')]
		);
	}//end logProcessFailure()

	/**
	 * Gives a contact person without username an inactive user account and links it to its organisation.
	 *
	 * @param object $contactPersonObject The contact person object
	 * @param bool   $isUpdate            Whether this is an update
	 *
	 * @return bool Always true
	 * @throws \Exception When the user account cannot be created
	 */
	private function provisionInactiveContact(object $contactPersonObject, bool $isUpdate): bool {
		$objectData = $contactPersonObject->getObject();
		$username = $this->generateUsernameFromContactData(contactData: $objectData);
		// For updates, an existing user avoids the expensive isFirstContactForOrganization check.
		if ($isUpdate === true && empty($this->_userManager->get($username)) === false) {
			return $this->adoptExistingUser(contactPersonObject: $contactPersonObject, username: $username);
		}

		$user = $this->createUserOrFail(contactPersonObject: $contactPersonObject, objectData: $objectData);
		$this->setUserInactive(username: $user->getUID());
		$this->recordUsername(contactPersonObject: $contactPersonObject, username: $username);
		$this->ensureContactpersoonInOrganization(contactPersonObject: $contactPersonObject);

		return $this->addContactToOrganizationEntity(contactPersonObject: $contactPersonObject, username: $username);
	}//end provisionInactiveContact()

	/**
	 * Links a contact person to the user that already exists for its generated username.
	 *
	 * @param object $contactPersonObject The contact person object
	 * @param string $username            The existing username
	 *
	 * @return bool Always true
	 */
	private function adoptExistingUser(object $contactPersonObject, string $username): bool {
		$this->_logger->info(
			'Found existing user during update, skipping expensive first contact check',
			['username' => $username, 'objectId' => $contactPersonObject->getId()]
		);
		$this->recordUsername(contactPersonObject: $contactPersonObject, username: $username);
		$this->ensureContactpersoonInOrganization(contactPersonObject: $contactPersonObject);

		return true;
	}//end adoptExistingUser()

	/**
	 * Creates the user account of a contact person, after determining whether it is the organisation's first contact.
	 *
	 * @param object               $contactPersonObject The contact person object
	 * @param array<string, mixed> $objectData          The contact person data
	 *
	 * @return \OCP\IUser The created user
	 * @throws \Exception When the user account cannot be created
	 */
	private function createUserOrFail(object $contactPersonObject, array $objectData): \OCP\IUser {
		$isFirst = $this->isFirstContactForOrganization(contactObject: $contactPersonObject, objectData: $objectData);

		$user = $this->createUserAccount(contactPersonObject: $contactPersonObject, isFirstContact: $isFirst);

		return ($user ?? throw new \Exception('Failed to create user account'));
	}//end createUserOrFail()

	/**
	 * Sets the username on the contact person object, without saving it (saving would cause event loops).
	 *
	 * @param object $contactPersonObject The contact person object
	 * @param string $username            The username
	 *
	 * @return void
	 */
	private function recordUsername(object $contactPersonObject, string $username): void {
		$objectData = $contactPersonObject->getObject();
		$objectData['username'] = $username;
		$contactPersonObject->setObject($objectData);
		$this->_logger->info(
			'Username added to contactpersoon, not saved to prevent event loops',
			['username' => $username, 'objectId' => $contactPersonObject->getId()]
		);
	}//end recordUsername()

	/**
	 * Adds the user to the organisation entity (OpenRegister entity, not object) and logs the result.
	 *
	 * @param object $contactPersonObject The contact person object
	 * @param string $username            The username
	 *
	 * @return bool Always true
	 */
	private function addContactToOrganizationEntity(object $contactPersonObject, string $username): bool {
		$objectData = $contactPersonObject->getObject();
		$organizationUuid = ($objectData['organisation'] ?? $objectData['organization'] ?? '');
		$this->addUserToOrganizationEntity(contactPersonObject: $contactPersonObject, username: $username, orgUuidOverride: $organizationUuid);
		$this->_logger->info(
			'Successfully created inactive user and updated contactpersoon',
			['username' => $username, 'objectId' => $contactPersonObject->getId()]
		);

		return true;
	}//end addContactToOrganizationEntity()

	/**
	 * Sets a user account to inactive
	 *
	 * @param string $username The username to set as inactive
	 *
	 * @return bool True if successful
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function setUserInactive(string $username): bool {
		return $this->setUserEnabled(username: $username, enabled: false);
	}//end setUserInactive()

	/**
	 * Sets a user account to active
	 *
	 * @param string $username The username to set as active
	 *
	 * @return bool True if successful
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function setUserActive(string $username): bool {
		return $this->setUserEnabled(username: $username, enabled: true);
	}//end setUserActive()

	/**
	 * Enable or disable a user account, logging the outcome; never throws.
	 *
	 * @param string $username The username.
	 * @param bool   $enabled  True to set the account active, false for inactive.
	 *
	 * @return bool True if successful
	 */
	private function setUserEnabled(string $username, bool $enabled): bool {
		$state = ['inactive', 'active'][(int) $enabled];
		try {
			$user = $this->_userManager->get($username);
			if (empty($user) === true) {
				$this->_logger->warning('User not found when trying to set ' . $state, ['username' => $username]);
				return false;
			}

			$user->setEnabled($enabled);
			$this->_logger->info('Set user account to ' . $state, ['username' => $username]);
			return true;
		} catch (\Exception $e) {
			$this->_logger->error('Failed to set user ' . $state . ': ' . $e->getMessage(), ['username' => $username, 'exception' => $e]);
			return false;
		}//end try
	}//end setUserEnabled()

	/**
	 * Handles contactpersoon updates, particularly role changes
	 *
	 * @param object $contactPersonObject The updated contactpersoon object
	 * @param object $oldContactPersonObject The previous contactpersoon object
	 *
	 * @return void
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function handleContactpersoonUpdate(object $contactPersonObject, object $oldContactPersonObject): void {
		try {
			$this->_logger->info('Handling contactpersoon update', ['objectId' => $contactPersonObject->getId()]);
			// Process the updated contactpersoon.
			$this->processContactpersoon(contactPersonObject: $contactPersonObject);
			// Check for role changes and update groups accordingly.
			$this->refreshGroupsOnChange(contactPersonObject: $contactPersonObject, oldContactPersonObject: $oldContactPersonObject);
		} catch (\Exception $e) {
			$log = ['objectId' => $contactPersonObject->getId(), 'exception' => $e];
			$this->_logger->error('Failed to handle contactpersoon update: ' . $e->getMessage(), $log);
		}//end try
	}//end handleContactpersoonUpdate()

	/**
	 * Updates the user groups when the roles or the organisation of a contact person changed.
	 *
	 * @param object $contactPersonObject    The updated contact person
	 * @param object $oldContactPersonObject The contact person before the update
	 *
	 * @return void
	 */
	private function refreshGroupsOnChange(object $contactPersonObject, object $oldContactPersonObject): void {
		$newData = $contactPersonObject->getObject();
		$oldData = $oldContactPersonObject->getObject();
		$change = ['oldRoles' => $this->rolesOf(data: $oldData), 'newRoles' => $this->rolesOf(data: $newData)];
		$change += ['oldOrganization' => ($oldData['organisation'] ?? $oldData['organization'] ?? '')];
		$change += ['newOrganization' => ($newData['organisation'] ?? $newData['organization'] ?? '')];
		// Roles or organization changed (organization type determines role assignment).
		$unchanged = ($change['newRoles'] === $change['oldRoles'] && $change['oldOrganization'] === $change['newOrganization']);
		$user = $this->changedContactUser(unchanged: $unchanged, username: ($newData['username'] ?? ''));
		if ($user === null) {
			return;
		}

		$log = ['contactpersoonId' => $contactPersonObject->getId(), 'username' => $newData['username']] + $change;
		$this->_logger->info('Contact person data changed, updating user groups based on organization type', $log);
		// Update user groups based on organization type (roles are now ignored).
		$this->updateUserGroupsFromContactData(user: $user, contactData: $newData);
	}//end refreshGroupsOnChange()

	/**
	 * Returns the user of a changed contact person.
	 *
	 * @param bool   $unchanged Whether roles and organisation are unchanged
	 * @param string $username  The username, possibly empty
	 *
	 * @return \OCP\IUser|null The user, or null when nothing changed or the user is unknown
	 */
	private function changedContactUser(bool $unchanged, string $username): ?\OCP\IUser {
		if ($unchanged === true) {
			return null;
		}

		return $this->existingUserByName(username: $username);
	}//end changedContactUser()

	/**
	 * Returns the existing user with this username.
	 *
	 * @param string $username The username, possibly empty
	 *
	 * @return \OCP\IUser|null The user, or null when the username is empty or unknown
	 */
	private function existingUserByName(string $username): ?\OCP\IUser {
		if (empty($username) === true) {
			return null;
		}

		$user = $this->_userManager->get($username);
		if (empty($user) === true) {
			return null;
		}

		return $user;
	}//end existingUserByName()

	/**
	 * Returns the roles of a contact person as an array.
	 *
	 * @param array<string, mixed> $data The contact person data
	 *
	 * @return array<int, mixed> The roles
	 */
	private function rolesOf(array $data): array {
		$roles = ($data['roles'] ?? []);
		if (is_array($roles) === true) {
			return $roles;
		}

		return [$roles];
	}//end rolesOf()

	/**
	 * Sends account suspension notification email
	 *
	 * @param \OCP\IUser $user The suspended user
	 *
	 * @return void
	 */
	private function sendAccountSuspensionEmail(\OCP\IUser $user): void {
		$who = ['username' => $user->getUID(), 'email' => $user->getEMailAddress()];
		try {
			$this->_logger->info('Sending account suspension email', $who);
			// The email service has no specific suspension email method yet; this can be extended later if needed.
			$this->_logger->info('Account suspension email would be sent here', $who + ['displayName' => $user->getDisplayName()]);
		} catch (\Exception $e) {
			$this->_logger->error('Exception sending account suspension email: ' . $e->getMessage(), $who + ['exception' => $e]);
		}//end try
	}//end sendAccountSuspensionEmail()

	/**
	 * Checks if a contactpersoon username is in the organization's users list
	 *
	 * @param object $contactPersonObject The contactpersoon object
	 *
	 * @return bool True if the user should be added to the organization
	 * @spec   openspec/specs/sc-handlers/spec.md
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function shouldAddContactpersoonToOrganization(object $contactPersonObject): bool {
		try {
			$objectData = $contactPersonObject->getObject();
			$context = ['username' => ($objectData['username'] ?? ''), 'organizationUuid' => ($objectData['organisation'] ?? '')];
			if (empty($context['username']) === true || empty($context['organizationUuid']) === true) {
				return false;
			}

			return $this->organizationLacksUser(context: $context);
		} catch (\Exception $e) {
			$log = ['objectId' => $contactPersonObject->getId(), 'exception' => $e->getMessage()];
			$this->_logger->error('ContactPersonHandler: Failed to check if contactpersoon should be added to organization: ' . $e->getMessage(), $log);
			return false;
		}//end try
	}//end shouldAddContactpersoonToOrganization()

	/**
	 * Whether the organisation of a contact person does not list its username yet.
	 *
	 * @param array<string, mixed> $context The username and organisation uuid
	 *
	 * @return bool True when the username should be added
	 */
	private function organizationLacksUser(array $context): bool {
		$lookup = $this->organizationLookup();
		if ($lookup === null) {
			return false;
		}

		try {
			$organizationObject = $lookup['service']->find(id: $context['organizationUuid'], options: $lookup['options']);

			return $this->userMissingFromUsers(context: $context, users: ($organizationObject->getObject()['users'] ?? []));
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			// Organization doesn't exist, so we can't add the user.
			$this->_logger->warning('ContactPersonHandler: Organization not found for contactpersoon', $context);
			return false;
		}//end try
	}//end organizationLacksUser()

	/**
	 * Returns the object service and the find options of the organisation schema, without logging.
	 *
	 * @return array<string, mixed>|null The service and options, or null when either is not available
	 */
	private function organizationLookup(): ?array {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return null;
		}

		$settings = $this->_container->get(RegisterConfigReaderInterface::class);
		$registerId = $settings->getRegisterIdForObjectType('organization');
		$schemaId = $settings->getSchemaIdForObjectType('organization');
		if ($registerId === null || $schemaId === false) {
			return null;
		}

		return ['service' => $objectService, 'options' => new ObjectFindOptions(register: $registerId, schema: $schemaId)];
	}//end organizationLookup()

	/**
	 * Whether the username is missing from the users list of an organisation, logging when it should be added.
	 *
	 * @param array<string, mixed> $context The username and organisation uuid
	 * @param mixed                $users   The users list of the organisation
	 *
	 * @return bool True when the users list is an array without the username
	 */
	private function userMissingFromUsers(array $context, mixed $users): bool {
		if (is_array($users) === false || in_array($context['username'], $users) === true) {
			return false;
		}

		$this->_logger->info('ContactPersonHandler: Contactpersoon should be added to organization', $context + ['currentUsers' => $users]);

		return true;
	}//end userMissingFromUsers()

	/**
	 * Adds a contactpersoon username to the organization's users list
	 *
	 * @param object $contactPersonObject The contactpersoon object
	 *
	 * @return bool True if the user was successfully added
	 * @spec   openspec/specs/sc-handlers/spec.md
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function addContactpersoonToOrganization(object $contactPersonObject): bool {
		try {
			$objectData = $contactPersonObject->getObject();
			$context = ['username' => ($objectData['username'] ?? ''), 'organizationUuid' => ($objectData['organisation'] ?? '')];
			if (empty($context['username']) === true || empty($context['organizationUuid']) === true) {
				$this->_logger->warning('ContactPersonHandler: Cannot add contactpersoon to organization - missing username or organization', $context);
				return false;
			}

			return $this->appendUserToOrganization(context: $context);
		} catch (\Exception $e) {
			$this->logAddToOrganizationFailure(exception: $e, contactPersonObject: $contactPersonObject);
			return false;
		}//end try
	}//end addContactpersoonToOrganization()

	/**
	 * Builds the file, line and trace log context of an exception.
	 *
	 * @param \Exception $exception The exception
	 *
	 * @return array<string, mixed> The log context
	 */
	private function traceContext(\Exception $exception): array {
		return ['file' => $exception->getFile(), 'line' => $exception->getLine(), 'trace' => $exception->getTraceAsString()];
	}//end traceContext()

	/**
	 * Logs a failure while adding a contact person to its organisation.
	 *
	 * @param \Exception $exception           The failure
	 * @param object     $contactPersonObject The contact person object
	 *
	 * @return void
	 */
	private function logAddToOrganizationFailure(\Exception $exception, object $contactPersonObject): void {
		$this->_logger->error(
			'ContactPersonHandler: Failed to add contact person to organization: ' . $exception->getMessage(),
			['objectId' => $contactPersonObject->getId(), 'exception' => $exception->getMessage()] + $this->traceContext(exception: $exception)
		);
	}//end logAddToOrganizationFailure()

	/**
	 * Finds the organisation of a contact person and adds the username to its users.
	 *
	 * @param array<string, mixed> $context The username and organisation uuid
	 *
	 * @return bool True when the user is in the organisation afterwards
	 */
	private function appendUserToOrganization(array $context): bool {
		$context = $this->withOrganizationIds(context: $context);
		if ($context === null) {
			return false;
		}

		try {
			$options = new ObjectFindOptions(register: $context['register'], schema: $context['schema']);
			$organizationObject = $context['service']->find(id: $context['organizationUuid'], options: $options);
			return $this->addUsernameToOrganizationUsers(context: $context, organizationObject: $organizationObject);
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			return $this->organizationNotFound(context: $context);
		}//end try
	}//end appendUserToOrganization()

	/**
	 * Logs that the organisation of a contact person does not exist.
	 *
	 * @param array<string, mixed> $context The username and organisation uuid
	 *
	 * @return bool Always false
	 */
	private function organizationNotFound(array $context): bool {
		$log = ['username' => $context['username'], 'organizationUuid' => $context['organizationUuid']];
		$this->_logger->error('ContactPersonHandler: Organization not found for contactpersoon', $log);

		return false;
	}//end organizationNotFound()

	/**
	 * Adds the object service and the register and schema ids of the organisation type to the context.
	 *
	 * @param array<string, mixed> $context The context
	 *
	 * @return array<string, mixed>|null The extended context, or null when the service or ids are not available
	 */
	private function withOrganizationIds(array $context): ?array {
		$context['service'] = $this->getObjectService();
		if ($context['service'] === null) {
			$this->_logger->error('ContactPersonHandler: OpenRegister ObjectService not available');
			return null;
		}

		$settings = $this->_container->get(RegisterConfigReaderInterface::class);
		$context += ['register' => $settings->getRegisterIdForObjectType('organization'), 'schema' => $settings->getSchemaIdForObjectType('organization')];
		if ($context['register'] === null || $context['schema'] === false) {
			$this->_logger->error('ContactPersonHandler: Register or schema not configured for organisatie');
			return null;
		}

		return $context;
	}//end withOrganizationIds()

	/**
	 * Returns the users list of an organisation, empty when it is not an array.
	 *
	 * @param array<string, mixed> $organizationData The organisation data
	 *
	 * @return array<int, mixed> The users
	 */
	private function usersOf(array $organizationData): array {
		$users = ($organizationData['users'] ?? []);
		if (is_array($users) === true) {
			return $users;
		}

		return [];
	}//end usersOf()

	/**
	 * Adds the username to the users list of an organisation object and saves it when it was not there yet.
	 *
	 * @param array<string, mixed> $context            The username, organisation uuid, object service and ids
	 * @param object               $organizationObject The organisation object
	 *
	 * @return bool Always true
	 */
	private function addUsernameToOrganizationUsers(array $context, object $organizationObject): bool {
		$log = ['username' => $context['username'], 'organizationUuid' => $context['organizationUuid']];
		$organizationData = $organizationObject->getObject();
		$users = $this->usersOf(organizationData: $organizationData);
		if (in_array($context['username'], $users) === true) {
			$this->_logger->debug('ContactPersonHandler: Contactpersoon already in organization', $log);
			return true;
		}

		$organizationData['users'] = [...$users, $context['username']];
		$this->saveOrganizationData(context: $context, organizationData: $organizationData);
		$log['updatedUsers'] = $organizationData['users'];
		$this->_logger->info('ContactPersonHandler: Successfully added contactpersoon to organization', $log);

		return true;
	}//end addUsernameToOrganizationUsers()

	/**
	 * Saves the organisation data under its UUID.
	 *
	 * @param array<string, mixed> $context          The object service, ids and organisation uuid
	 * @param array<string, mixed> $organizationData The organisation data
	 *
	 * @return void
	 */
	private function saveOrganizationData(array $context, array $organizationData): void {
		$target = new ObjectFindTarget(register: $context['register'], schema: $context['schema']);
		$context['service']->saveObject($organizationData, new ObjectSaveOptions(target: $target, uuid: $context['organizationUuid']));
	}//end saveOrganizationData()

	/**
	 * Ensures contactpersoon is added to organization after user creation/update
	 *
	 * @param object $contactPersonObject The contactpersoon object
	 *
	 * @return void
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function ensureContactpersoonInOrganization(object $contactPersonObject): void {
		$log = ['objectId' => $contactPersonObject->getId()];
		try {
			$this->_logger->info('ContactPersonHandler: Ensuring contactpersoon is in organization', $log);
			// Check if user should be added to organization.
			if ($this->shouldAddContactpersoonToOrganization(contactPersonObject: $contactPersonObject) === false) {
				$this->_logger->debug('ContactPersonHandler: Contactpersoon already in organization or no action needed', $log);
				return;
			}

			// Add user to organization.
			$result = $this->addContactpersoonToOrganization(contactPersonObject: $contactPersonObject);
			$this->logEnsureResult(added: $result, log: $log);
		} catch (\Exception $e) {
			$log += ['exception' => $e->getMessage()] + $this->traceContext(exception: $e);
			$this->_logger->error('ContactPersonHandler: Failed to ensure contactpersoon in organization: ' . $e->getMessage(), $log);
		}//end try
	}//end ensureContactpersoonInOrganization()

	/**
	 * Logs whether a contact person was added to its organisation.
	 *
	 * @param bool                 $added Whether adding succeeded
	 * @param array<string, mixed> $log   The log context
	 *
	 * @return void
	 */
	private function logEnsureResult(bool $added, array $log): void {
		if ($added === true) {
			$this->_logger->info('ContactPersonHandler: Successfully ensured contactpersoon in organization', $log);
			return;
		}

		$this->_logger->warning('ContactPersonHandler: Failed to add contact person to organization', $log);
	}//end logEnsureResult()

	/**
	 * Adds a user to the organization entity (OpenRegister entity, not object)
	 *
	 * This method ensures that an organization entity exists in OpenRegister's database
	 * before adding the user to it. If the entity doesn't exist, it will be created
	 * from the organization object data.
	 *
	 * @param object $contactPersonObject The contactpersoon object
	 * @param string $username The username to add
	 * @param string|null $orgUuidOverride Optional organization UUID to use instead of extracting from object
	 *                                     (useful when organisatie field was removed from object data)
	 *
	 * @return void
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	#[Override]
	public function addUserToOrganizationEntity(
		object $contactPersonObject,
		string $username,
		?string $orgUuidOverride = null,
	): void {
		try {
			$objectData = $contactPersonObject->getObject();
			// Use override if provided (useful when organisatie field was removed from object).
			$organizationUuid = $orgUuidOverride ?? $objectData['organisation'] ?? $objectData['organization'] ?? '';
			$log = [
				'objectId' => $contactPersonObject->getId(),
				'username' => $username,
			];

			if (empty($organizationUuid) === true) {
				$this->_logger->warning('ContactPersonHandler: No organization reference found for contact person', $log);
				return;
			}

			$log['organizationUuid'] = $organizationUuid;
			$this->_logger->info('ContactPersonHandler: Adding user to organization entity', $log);
			$this->addUserToOrganisationEntityOf(log: $log);
		} catch (\Exception $e) {
			$this->_logger->error(
				'ContactPersonHandler: Exception in addUserToOrganizationEntity',
				[
					'objectId' => $contactPersonObject->getId(),
					'username' => $username,
					'error' => $e->getMessage(),
				]
			);
		}//end try
	}//end addUserToOrganizationEntity()

	/**
	 * Adds the user to the organisation entity the log context names, creating the entity when it is missing.
	 *
	 * @param array{objectId: mixed, username: string, organizationUuid: string} $log The contact person's id, the username and the organisation uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/sc-handlers/spec.md
	 */
	private function addUserToOrganisationEntityOf(array $log): void {
		try {
			$organisation = $this->organisationEntityFor(organizationUuid: $log['organizationUuid']);
			if ($organisation !== null) {
				$this->addUserTo(organisation: $organisation, log: $log);
			}
		} catch (\Exception $e) {
			$context = [...$log, 'error' => $e->getMessage(), 'trace' => $e->getTraceAsString()];
			$this->_logger->error('ContactPersonHandler: Failed to add user to organization entity', $context);
		}
	}//end addUserToOrganisationEntityOf()

	/**
	 * Adds the username of the log context to an organisation entity's users, once.
	 *
	 * @param object                                                            $organisation The organisation entity.
	 * @param array{objectId: mixed, username: string, organizationUuid: string} $log          The log context of the contact person.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/sc-handlers/spec.md
	 */
	private function addUserTo(object $organisation, array $log): void {
		$currentUsers = $organisation->getUsers() ?? [];
		if (in_array($log['username'], $currentUsers) === true) {
			$this->_logger->info('ContactPersonHandler: User already in organization entity', $log);
			return;
		}

		$currentUsers[] = $log['username'];
		$organisation->setUsers($currentUsers);
		$this->organisationMapper()->update($organisation);
		$this->_logger->info('ContactPersonHandler: Successfully added user to organization entity', [...$log, 'totalUsers' => count($currentUsers)]);
	}//end addUserTo()

	/**
	 * The organisation entity of a uuid, created from the organisation object when it does not exist yet.
	 *
	 * @param string $organizationUuid The organisation uuid.
	 *
	 * @return object|null The organisation entity, or null when none could be created.
	 *
	 * @spec openspec/specs/sc-handlers/spec.md
	 */
	private function organisationEntityFor(string $organizationUuid): ?object {
		try {
			$organisation = $this->organisationMapper()->findByUuid($organizationUuid);
			$context = ['organizationUuid' => $organizationUuid, 'organizationName' => $organisation->getName()];
			$this->_logger->info('ContactPersonHandler: Found existing organization entity', $context);
			return $organisation;
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			$this->_logger->info('ContactPersonHandler: Organization entity not found, creating it', ['organizationUuid' => $organizationUuid]);
		}

		$organisation = $this->ensureOrganizationEntity(organizationUuid: $organizationUuid);
		// The reason there is none is logged by ensureOrganizationEntity().
		if ($organisation === null) {
			$this->_logger->info('ContactPersonHandler: No organization entity, user not added', ['organizationUuid' => $organizationUuid]);
		}

		return $organisation;
	}//end organisationEntityFor()

	/**
	 * OpenRegister's organisation mapper.
	 *
	 * @return object The mapper.
	 *
	 * @spec openspec/specs/sc-handlers/spec.md
	 */
	private function organisationMapper(): object {
		return $this->_container->get('OCA\\OpenRegister\\Db\\OrganisationMapper');
	}//end organisationMapper()

	/**
	 * Ensures an organization entity exists in OpenRegister
	 *
	 * If the organization entity doesn't exist, this method creates it from
	 * the organization object data in the voorzieningen register.
	 *
	 * @param string $organizationUuid The organization UUID
	 *
	 * @return \OCA\OpenRegister\Db\Organisation|null The organization entity or null on failure
	 */
	private function ensureOrganizationEntity(string $organizationUuid): ?\OCA\OpenRegister\Db\Organisation {
		try {
			// First check if an entity with this UUID already exists (defensive double-check).
			return $this->findOrCreateOrganizationEntity(organizationUuid: $organizationUuid);
		} catch (\Exception $e) {
			if (is_a($e, OrganisationSlug::CONFLICT_EXCEPTION) === true) {
				$this->logSlugConflict(organizationUuid: $organizationUuid, existingUuid: null);
				return null;
			}

			$this->_logger->error(
				'ContactPersonHandler: Failed to ensure organization entity',
				['organizationUuid' => $organizationUuid, 'error' => $e->getMessage()] + $this->traceContext(exception: $e)
			);
			return null;
		}//end try
	}//end ensureOrganizationEntity()

	/**
	 * Returns the organisation entity with this UUID, creating it when it does not exist yet.
	 *
	 * @param string $organizationUuid The organisation UUID
	 *
	 * @return \OCA\OpenRegister\Db\Organisation|null The entity, or null when it cannot be created
	 */
	private function findOrCreateOrganizationEntity(string $organizationUuid): ?\OCA\OpenRegister\Db\Organisation {
		return ($this->findOrganizationEntity(organizationUuid: $organizationUuid) ?? $this->createOrganizationEntity(organizationUuid: $organizationUuid));
	}//end findOrCreateOrganizationEntity()

	/**
	 * Finds the organisation entity with this UUID.
	 *
	 * @param string $organizationUuid The organisation UUID
	 *
	 * @return \OCA\OpenRegister\Db\Organisation|null The entity, or null when it does not exist yet
	 */
	private function findOrganizationEntity(string $organizationUuid): ?\OCA\OpenRegister\Db\Organisation {
		try {
			$existing = $this->_container->get('OCA\\OpenRegister\\Db\\OrganisationMapper')->findByUuid($organizationUuid);
			$this->_logger->info(
				'ContactPersonHandler: Organization entity already exists (found by UUID)',
				['organizationUuid' => $organizationUuid, 'organizationName' => $existing->getName()]
			);
			return $existing;
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			// Expected: continue to create.
			return null;
		}
	}//end findOrganizationEntity()

	/**
	 * Reads the organisation object data from OpenRegister.
	 *
	 * @param string $organizationUuid The organisation UUID
	 *
	 * @return array<string, mixed>|null The data, or null when the object is not found
	 */
	private function readOrganizationObjectData(string $organizationUuid): ?array {
		$organizationObject = $this->findVoorzieningenObject(organizationId: $organizationUuid);
		if ($organizationObject === null) {
			$this->_logger->error('ContactPersonHandler: Organization object not found in OpenRegister', ['organizationUuid' => $organizationUuid]);
			return null;
		}

		return $organizationObject->getObject();
	}//end readOrganizationObjectData()

	/**
	 * Creates the organisation entity from the organisatie object, unless another organisation has its slug.
	 *
	 * @param string $organizationUuid The organisation UUID
	 *
	 * @return \OCA\OpenRegister\Db\Organisation|null The created entity, or null when not found or conflicting
	 */
	private function createOrganizationEntity(string $organizationUuid): ?\OCA\OpenRegister\Db\Organisation {
		$organizationData = $this->readOrganizationObjectData(organizationUuid: $organizationUuid);
		if ($organizationData === null) {
			return null;
		}

		$organizationName = ($organizationData['name'] ?? 'Unknown Organization');
		if ($this->slugIsTaken(organizationUuid: $organizationUuid, organizationName: $organizationName) === true) {
			return null;
		}

		return $this->persistOrganisation(organizationUuid: $organizationUuid, organizationData: $organizationData);
	}//end createOrganizationEntity()

	/**
	 * Creates the organisation entity with the given UUID, without adding the current (admin) user.
	 *
	 * @param string               $organizationUuid The organisation UUID
	 * @param array<string, mixed> $organizationData The organisatie object data
	 *
	 * @return \OCA\OpenRegister\Db\Organisation The created entity
	 */
	private function persistOrganisation(string $organizationUuid, array $organizationData): \OCA\OpenRegister\Db\Organisation {
		$name = ($organizationData['name'] ?? 'Unknown Organization');
		$log = ['organizationUuid' => $organizationUuid, 'organizationName' => $name];
		$this->_logger->info('ContactPersonHandler: Creating organization entity from object data', $log);
		$description = ($organizationData['description'] ?? $organizationData['longDescription'] ?? '');
		$details = new NewOrganisation(name: $name, description: $description, uuid: $organizationUuid);
		$organisation = $this->_container->get(
			'OCA\\OpenRegister\\Service\\OrganisationService')->createOrganisation(details: $details,
			addCurrentUser: false
		);
		$this->_logger->info('ContactPersonHandler: Successfully created organization entity', $log + ['organizationId' => $organisation->getId()]);

		return $organisation;
	}//end persistOrganisation()

	/**
	 * Whether another organisation already has the slug of this name; such an organisation is never taken over.
	 *
	 * @param string $organizationUuid The organisation UUID
	 * @param string $organizationName The organisation name
	 *
	 * @return bool True when the slug is taken (the conflict is logged)
	 */
	private function slugIsTaken(string $organizationUuid, string $organizationName): bool {
		try {
			$mapper = $this->_container->get('OCA\\OpenRegister\\Db\\OrganisationMapper');
			$existingBySlug = $mapper->findBySlug((new OrganisationSlug())->fromName(name: $organizationName));
			$this->logSlugConflict(organizationUuid: $organizationUuid, existingUuid: $existingBySlug->getUuid());
			return true;
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			// No organisation has this slug: create one.
			return false;
		}
	}//end slugIsTaken()

	/**
	 * Log an organisatie left without an entity because its name's slug is taken.
	 *
	 * @param string      $organizationUuid The organisatie uuid.
	 * @param string|null $existingUuid     The uuid of the organisation holding the slug, when known.
	 *
	 * @return void
	 */
	private function logSlugConflict(string $organizationUuid, ?string $existingUuid): void {
		$this->_logger->warning(
			'ContactPersonHandler: an organisation with this name already exists; the organisatie is left unlinked for an administrator',
			[
				'organizationUuid' => $organizationUuid,
				'existingOrganisationUuid' => $existingUuid,
			]
		);
	}//end logSlugConflict()

	/**
	 * Strips spaces and non-alphanumeric characters from voornaam/achternaam
	 * and lowercases the result so they can be safely concatenated into a
	 * Nextcloud-compatible username candidate.
	 *
	 * Extracted from {@see generateUsernameFromContactData()} as part of task
	 * 7.6 so the two name-based candidate strategies share the cleaning step.
	 *
	 * @param string $voornaam The raw first name.
	 * @param string $lastName The raw last name.
	 *
	 * @return array{0: string, 1: string} The cleaned pair (empty strings when
	 *                                     no usable characters remain).
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-7
	 */
	private function cleanNameParts(string $voornaam, string $lastName): array {
		if ($voornaam === '' || $lastName === '') {
			return ['', ''];
		}

		$cleanVoornaam = (string)preg_replace('/[^a-z0-9]/', '', strtolower($voornaam));
		$cleanLastName = (string)preg_replace('/[^a-z0-9]/', '', strtolower($lastName));

		return [$cleanVoornaam, $cleanLastName];
	}//end cleanNameParts()
}//end class
