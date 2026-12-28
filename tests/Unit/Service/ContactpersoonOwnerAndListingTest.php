<?php

/**
 * Tests for ContactpersoonService's owner update and its per-organisation
 * listing: which owner and organisation a contact person object gets, how it
 * is saved, and which query lists an organisation's contact persons.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/contactpersoon-sync/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\ContactpersoonService;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\Stackiq\ContactPersonHandler;
use OCA\Stackiq\Service\Stackiq\GroupHandler;
use OCA\Stackiq\Service\Stackiq\HierarchyHandler;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins updateContactPersonObjectOwner() and getContactPersonsForOrganization().
 */
#[CoversClass(\OCA\Stackiq\Service\ContactpersoonService::class)]
final class ContactpersoonOwnerAndListingTest extends TestCase {

	/**
	 * The voorzieningen config the settings report.
	 *
	 * @var array<string, mixed>
	 */
	private array $config = ['register' => '26', 'contactpersoon_schema' => '45'];

	/**
	 * Whether OpenRegister is enabled.
	 *
	 * @var boolean
	 */
	private bool $openRegisterEnabled = true;

	/**
	 * OpenRegister's object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * The accounts that exist, by uid.
	 *
	 * @var array<string, IUser>
	 */
	private array $users = [];

	/**
	 * Set up the object service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
	}//end setUp()

	/**
	 * Build the service.
	 *
	 * @return ContactpersoonService
	 */
	private function service(): ContactpersoonService {
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturnCallback(fn (string $uid): ?IUser => $this->users[$uid] ?? null);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($userManager) {
				if ($id === 'OCP\IUserManager') {
					return $userManager;
				}

				$this->assertSame('OCA\OpenRegister\Service\ObjectService', $id);
				return $this->objectService;
			}
		);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForUser')->with('openregister')->willReturnCallback(fn (): bool => $this->openRegisterEnabled);

		$settings = $this->createMock(RegisterConfigReaderInterface::class);
		$settings->method('getVoorzieningenConfig')->willReturnCallback(fn (): array => $this->config);

		return new ContactpersoonService(
			$this->createMock(ContactPersonHandler::class),
			$this->createMock(GroupHandler::class),
			$this->createMock(HierarchyHandler::class),
			$this->createMock(LoggerInterface::class),
			$container,
			$appManager,
			$this->createMock(IAppConfig::class),
			$settings,
		);
	}//end service()

	/**
	 * A contact person object that records what is set on it.
	 *
	 * @param array<string, mixed> $object The object data.
	 *
	 * @return object
	 */
	private function contact(array $object): object {
		return new class($object) {
			/**
			 * @var string|null
			 */
			public ?string $owner = null;

			/**
			 * @var string|null
			 */
			public ?string $organisation = null;

			/**
			 * @param array<string, mixed> $object The object data.
			 */
			public function __construct(public array $object) {
			}

			/**
			 * @return string
			 */
			public function getUuid(): string {
				return 'c-1';
			}

			/**
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return $this->object;
			}

			/**
			 * @param array<string, mixed> $object The object data.
			 *
			 * @return void
			 */
			public function setObject(array $object): void {
				$this->object = $object;
			}

			/**
			 * @param string $owner The owner.
			 *
			 * @return void
			 */
			public function setOwner(string $owner): void {
				$this->owner = $owner;
			}

			/**
			 * @param string $organisation The organisation.
			 *
			 * @return void
			 */
			public function setOrganisation(string $organisation): void {
				$this->organisation = $organisation;
			}

			/**
			 * @return string
			 */
			public function getRegister(): string {
				return '26';
			}

			/**
			 * @return string
			 */
			public function getSchema(): string {
				return '45';
			}
		};
	}//end contact()

	/**
	 * Run the private owner update.
	 *
	 * @param object $contact The contact person object.
	 * @param string $uid     The account uid.
	 *
	 * @return void
	 */
	private function updateOwner(object $contact, string $uid): void {
		$method = new \ReflectionMethod(ContactpersoonService::class, 'updateContactPersonObjectOwner');
		$method->invoke($this->service(), $contact, $uid);
	}//end updateOwner()

	/**
	 * The owner and organisation are set on the entity and in @self, the
	 * object's numeric strings are normalised, and it is saved silently,
	 * unvalidated, as the account.
	 *
	 * @return void
	 */
	public function testTheOwnerAndOrganisationAreSetAndSavedAsTheAccount(): void {
		$anna = $this->createMock(IUser::class);
		$this->users = ['anna' => $anna];
		$contact = $this->contact(['voornaam' => 'Anna', 'telefoonnummer' => 612345678, 'organisation' => 'o-1']);

		$saved = null;
		$options = null;
		$this->objectService->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $given) use (&$saved, &$options) {
				// Assert outside: the service catches every exception, a failed assertion included.
				$saved = $object;
				$options = $given;
				return $this->createMock(ObjectEntityInterface::class);
			}
		);

		$this->updateOwner($contact, 'anna');

		$this->assertSame('anna', $contact->owner);
		$this->assertSame('o-1', $contact->organisation);
		$this->assertSame(['owner' => 'anna', 'organisation' => 'o-1'], $contact->object['@self']);
		$this->assertSame('612345678', $contact->object['telefoonnummer']);
		$this->assertSame(['organisation' => 'o-1'], $saved['@self']);
		$this->assertSame('c-1', $options->uuid);
		$this->assertSame('26', $options->target->register);
		$this->assertSame('45', $options->target->schema);
		$this->assertTrue($options->policy->silent);
		$this->assertFalse($options->policy->validation);
		$this->assertSame($anna, $options->actor->currentUser);
		$this->assertSame('Anna', $saved['voornaam']);
	}//end testTheOwnerAndOrganisationAreSetAndSavedAsTheAccount()

	/**
	 * Without an organisation only the owner is set, and without an account
	 * nothing is saved.
	 *
	 * @return void
	 */
	public function testWithoutOrganisationOrAccountOnlyTheEntityChanges(): void {
		$contact = $this->contact(['voornaam' => 'Bram', '@self' => ['created' => '2026-01-01']]);
		$this->objectService->expects($this->never())->method('saveObject');

		$this->updateOwner($contact, 'bram');

		$this->assertSame('bram', $contact->owner);
		$this->assertNull($contact->organisation);
		$this->assertSame(['created' => '2026-01-01', 'owner' => 'bram'], $contact->object['@self']);
	}//end testWithoutOrganisationOrAccountOnlyTheEntityChanges()

	/**
	 * The legacy `organization` spelling is read too.
	 *
	 * @return void
	 */
	public function testTheLegacyOrganizationSpellingIsRead(): void {
		$contact = $this->contact(['organization' => 'o-2']);

		$this->updateOwner($contact, 'cor');

		$this->assertSame('o-2', $contact->organisation);
	}//end testTheLegacyOrganizationSpellingIsRead()

	/**
	 * Without the voorzieningen config the object is left alone.
	 *
	 * @return void
	 */
	public function testWithoutTheConfigTheObjectIsLeftAlone(): void {
		$this->config = ['register' => '26'];
		$contact = $this->contact(['organisation' => 'o-1']);
		$this->objectService->expects($this->never())->method('saveObject');

		$this->updateOwner($contact, 'anna');

		$this->assertNull($contact->owner);
		$this->assertArrayNotHasKey('@self', $contact->object);
	}//end testWithoutTheConfigTheObjectIsLeftAlone()

	/**
	 * A failing save is logged, not thrown.
	 *
	 * @return void
	 */
	public function testAFailingSaveIsNotThrown(): void {
		$this->users = ['anna' => $this->createMock(IUser::class)];
		$this->objectService->method('saveObject')->willThrowException(new \RuntimeException('refused'));
		$contact = $this->contact(['organisation' => 'o-1']);

		$this->updateOwner($contact, 'anna');

		$this->assertSame('anna', $contact->owner);
	}//end testAFailingSaveIsNotThrown()

	/**
	 * An organisation's contact persons are searched in the contact schema by organisation.
	 *
	 * @return void
	 */
	public function testAnOrganisationsContactPersonsAreSearchedByOrganisation(): void {
		$this->objectService->expects($this->once())->method('searchObjects')
			->with(['@self' => ['register' => 26, 'schema' => 45], 'organisation' => 'o-1', '_limit' => 500])
			->willReturn([['id' => 'c-1']]);

		$this->assertSame([['id' => 'c-1']], $this->service()->getContactPersonsForOrganization('o-1'));
	}//end testAnOrganisationsContactPersonsAreSearchedByOrganisation()

	/**
	 * Without OpenRegister, without config, or on a failing search the list is empty.
	 *
	 * @return void
	 */
	public function testTheListIsEmptyWhenItCannotBeSearched(): void {
		$this->openRegisterEnabled = false;
		$this->assertSame([], $this->service()->getContactPersonsForOrganization('o-1'));

		$this->openRegisterEnabled = true;
		$this->config = ['register' => '26'];
		$this->assertSame([], $this->service()->getContactPersonsForOrganization('o-1'));

		$this->config = ['register' => '26', 'contactpersoon_schema' => '45'];
		$this->objectService->method('searchObjects')->willThrowException(new \RuntimeException('index down'));
		$this->assertSame([], $this->service()->getContactPersonsForOrganization('o-1'));
	}//end testTheListIsEmptyWhenItCannotBeSearched()
}//end class
