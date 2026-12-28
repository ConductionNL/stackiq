<?php

/**
 * Tests for AttestationRoundAccess.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-001-an-information-manager-starts-a-confirmation-round-for-a-scope
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\AttestationRoundAccess;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Who may start a confirmation round for an organisation.
 */
#[CoversClass(\OCA\Stackiq\Service\AttestationRoundAccess::class)]
class AttestationRoundAccessTest extends TestCase {

	/**
	 * A maintainer who is a member of the organisation may start its round.
	 *
	 * OpenRegister's Organisation reads its uuid through Entity::__call, so
	 * `getUuid` is not a declared method: method_exists() says false while the
	 * call works. The membership must be read the way the entity answers it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-001-an-information-manager-starts-a-confirmation-round-for-a-scope
	 */
	public function testAMemberMaintainerMayStartTheirOrganisationsRound(): void {
		$organisations = [$this->magicOrganisation(uuid: 'org-2'), $this->magicOrganisation(uuid: 'org-1')];
		$access        = $this->access(isAdmin: false, isMaintainer: true, organisations: $organisations);

		self::assertTrue(condition: $access->mayStart(user: $this->user(), organisationUuid: 'org-1'));
	}//end testAMemberMaintainerMayStartTheirOrganisationsRound()

	/**
	 * A maintainer of another organisation may not.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-001-an-information-manager-starts-a-confirmation-round-for-a-scope
	 */
	public function testAMaintainerOfAnotherOrganisationMayNot(): void {
		$access = $this->access(isAdmin: false, isMaintainer: true, organisations: [$this->magicOrganisation(uuid: 'org-2'), 'not-an-entity']);

		self::assertFalse(condition: $access->mayStart(user: $this->user(), organisationUuid: 'org-1'));
	}//end testAMaintainerOfAnotherOrganisationMayNot()

	/**
	 * Admins may always, non-maintainers never, an empty uuid never, unreadable memberships never.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-001-an-information-manager-starts-a-confirmation-round-for-a-scope
	 */
	public function testTheOtherGates(): void {
		$member = [$this->magicOrganisation(uuid: 'org-1')];
		$user   = $this->user();

		$admin = $this->access(isAdmin: true, isMaintainer: false, organisations: []);
		self::assertTrue(condition: $admin->mayStart(user: $user, organisationUuid: 'org-1'));

		$notMaintainer = $this->access(isAdmin: false, isMaintainer: false, organisations: $member);
		self::assertFalse(condition: $notMaintainer->mayStart(user: $user, organisationUuid: 'org-1'));

		$noUuid = $this->access(isAdmin: true, isMaintainer: true, organisations: $member);
		self::assertFalse(condition: $noUuid->mayStart(user: $user, organisationUuid: ''));

		$unreadable = $this->access(isAdmin: false, isMaintainer: true, organisations: null);
		self::assertFalse(condition: $unreadable->mayStart(user: $user, organisationUuid: 'org-1'));
	}//end testTheOtherGates()

	/**
	 * Memberships that come back as something other than a list are no membership.
	 *
	 * @return void
	 */
	public function testANonIterableMembershipAnswerIsNoMembership(): void {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);
		$groups->method('isInGroup')->willReturn(true);

		$service = new class() {
			/**
			 * @return string Not a list.
			 */
			public function getUserOrganisations(): string {
				return 'org-1';
			}
		};

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects($this->once())->method('get')
			->with('OCA\OpenRegister\Service\OrganisationService')
			->willReturn($service);

		$access = new AttestationRoundAccess(groupManager: $groups, container: $container, logger: new NullLogger());
		self::assertFalse(condition: $access->mayStart(user: $this->user(), organisationUuid: 'org-1'));
	}//end testANonIterableMembershipAnswerIsNoMembership()

	/**
	 * The access check over fake group and organisation services.
	 *
	 * @param bool                  $isAdmin       Whether the caller is an admin.
	 * @param bool                  $isMaintainer  Whether the caller is in the maintainer group.
	 * @param array<int, mixed>|null $organisations The caller's organisations, or null when unreadable.
	 *
	 * @return AttestationRoundAccess The access check.
	 */
	private function access(bool $isAdmin, bool $isMaintainer, ?array $organisations): AttestationRoundAccess {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturn($isAdmin);
		$groups->method('isInGroup')->willReturn($isMaintainer);

		$service = new class($organisations) {
			/**
			 * @param array<int, mixed>|null $organisations The organisations, or null to throw.
			 */
			public function __construct(private ?array $organisations) {
			}

			/**
			 * @return array<int, mixed> The organisations.
			 */
			public function getUserOrganisations(): array {
				if ($this->organisations === null) {
					throw new RuntimeException('memberships unreadable');
				}

				return $this->organisations;
			}
		};

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($service);

		return new AttestationRoundAccess(groupManager: $groups, container: $container, logger: new NullLogger());
	}//end access()

	/**
	 * An organisation whose getters are magic, as OpenRegister's Entity serves them.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return object The organisation.
	 */
	private function magicOrganisation(string $uuid): object {
		return new class($uuid) {
			/**
			 * @param string $uuid The uuid.
			 */
			public function __construct(protected string $uuid) {
			}

			/**
			 * Serve getX() for a declared property, like Entity::__call.
			 *
			 * @param string            $name      The method.
			 * @param array<int, mixed> $arguments The arguments.
			 *
			 * @return mixed The property value.
			 */
			public function __call(string $name, array $arguments): mixed {
				$property = lcfirst(substr($name, 3));
				if (str_starts_with($name, 'get') === true && property_exists($this, $property) === true) {
					return $this->$property;
				}

				throw new \BadMethodCallException($name);
			}
		};
	}//end magicOrganisation()

	/**
	 * The caller.
	 *
	 * @return IUser The user.
	 */
	private function user(): IUser {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('maintainer-1');
		return $user;
	}//end user()
}//end class
