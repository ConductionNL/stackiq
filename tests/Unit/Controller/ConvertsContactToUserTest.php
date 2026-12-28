<?php

/**
 * Unit tests for the ConvertsContactToUser trait: the failure answer, the group
 * check that depends on the organisation, and the linking of the new user.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use OCA\Stackiq\Controller\ConvertsContactToUser;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ConvertsContactToUser.
 */
#[CoversTrait(\OCA\Stackiq\Controller\ConvertsContactToUser::class)]
final class ConvertsContactToUserTest extends TestCase {

	/**
	 * Build a host controller whose handler records its calls.
	 *
	 * @return object The host with public wrappers.
	 */
	private function host(): object {
		return new class {
			use ConvertsContactToUser {
				convertFailure as public;
				linkConvertedUser as public;
				ensureConvertedUserGroups as public;
			}

			public array $handlerCalls = [];
			public object $logger;
			public object $contactPersonHandler;

			public function __construct() {
				$this->logger               = new class {
					public function info(string $m, array $c=[]): void {
					}
				};
				$host                       = $this;
				$this->contactPersonHandler = new class($host) {
					public function __construct(private object $host) {
					}

					public function addUserToOrganizationEntity(object $contactPersonObject, string $username, mixed $orgUuidOverride): void {
						$this->host->handlerCalls[] = ['org', $username, $orgUuidOverride];
					}

					public function updateUserGroupsFromContactData(object $user, array $contactData): void {
						$this->host->handlerCalls[] = ['groups', $user->getUID()];
					}
				};
			}

			public function normaliseContactDataForPersist(array $contactData): array {
				return $contactData + ['normalised' => true];
			}
		};
	}

	/**
	 * A contactpersoon double carrying object data.
	 *
	 * @param array $data The object data.
	 *
	 * @return object The entity.
	 */
	private function contact(array $data): object {
		return new class($data) {
			public function __construct(private array $data) {
			}

			public function getObject(): array {
				return $this->data;
			}

			public function getUuid(): string {
				return 'c1';
			}
		};
	}

	/**
	 * The failure answer carries success false, the message and the status.
	 *
	 * @return void
	 */
	public function testConvertFailureCarriesMessageAndStatus(): void {
		$response = $this->host()->convertFailure('nope', 422);

		self::assertSame(422, $response->getStatus());
		self::assertSame(['success' => false, 'message' => 'nope'], $response->getData());
	}

	/**
	 * A contact naming an organisation gets its groups refreshed and the id returned.
	 *
	 * @return void
	 */
	public function testOrganisationTriggersGroupUpdate(): void {
		$host = $this->host();
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('jan');

		$id = $host->ensureConvertedUserGroups($this->contact(['organization' => 'org-1']), $user);

		self::assertSame('org-1', $id);
		self::assertSame([['groups', 'jan']], $host->handlerCalls);
	}

	/**
	 * The British spelling is read too, and a contact without one skips the group update.
	 *
	 * @return void
	 */
	public function testBritishSpellingIsReadAndNoOrganisationSkipsGroups(): void {
		$host = $this->host();
		$user = $this->createMock(IUser::class);

		self::assertSame('org-2', $host->ensureConvertedUserGroups($this->contact(['organisation' => 'org-2']), $user));
		$host->handlerCalls = [];
		self::assertSame('', $host->ensureConvertedUserGroups($this->contact(['achternaam' => 'x']), $user));
		self::assertSame([], $host->handlerCalls);
	}

	/**
	 * Linking adds the user to the organisation entity and returns the data with the username, normalised.
	 *
	 * @return void
	 */
	public function testLinkAddsUserToOrganisationAndReturnsNormalisedData(): void {
		$host = $this->host();
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('jan');

		$data = $host->linkConvertedUser($this->contact(['organization' => 'org-1', 'achternaam' => 'Jansen']), $user);

		self::assertSame('jan', $data['username']);
		self::assertSame('Jansen', $data['achternaam']);
		self::assertTrue($data['normalised']);
		self::assertContains(['org', 'jan', 'org-1'], $host->handlerCalls);
	}
}
