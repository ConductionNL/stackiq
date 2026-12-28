<?php

/**
 * Tests for the failure paths of ContactpersoonService the other suites leave
 * open: a bulk lookup that cannot start, a username save that fails, and an
 * object service that cannot be resolved.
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

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\ContactpersoonService;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\Stackiq\ContactPersonHandler;
use OCA\Stackiq\Service\Stackiq\GroupHandler;
use OCA\Stackiq\Service\Stackiq\HierarchyHandler;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins how ContactpersoonService behaves when its collaborators fail.
 */
#[CoversClass(\OCA\Stackiq\Service\ContactpersoonService::class)]
#[CoversClass(\OCA\Stackiq\Service\Contactpersoon\BulkUserInfo::class)]
final class ContactpersoonFailurePathsTest extends TestCase {

	/**
	 * The error messages logged.
	 *
	 * @var array<int, string>
	 */
	private array $errors = [];

	/**
	 * Build the service around this container.
	 *
	 * @param ContainerInterface $container The DI container.
	 *
	 * @return ContactpersoonService
	 */
	private function service(ContainerInterface $container): ContactpersoonService {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willReturnCallback(
			function (string|\Stringable $message): void {
				$this->errors[] = (string)$message;
			}
		);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForUser')->willReturn(true);

		$settings = $this->createMock(RegisterConfigReaderInterface::class);
		$settings->method('getVoorzieningenConfig')->willReturn(['register' => '26', 'contactpersoon_schema' => '45']);

		return new ContactpersoonService(
			$this->createMock(ContactPersonHandler::class),
			$this->createMock(GroupHandler::class),
			$this->createMock(HierarchyHandler::class),
			$logger,
			$container,
			$appManager,
			$this->createMock(IAppConfig::class),
			$settings,
		);
	}//end service()

	/**
	 * A bulk lookup that cannot reach the user manager is logged and rethrown.
	 *
	 * @return void
	 */
	public function testABulkLookupWithoutTheUserManagerIsRethrown(): void {
		$failure = new \RuntimeException('user manager unavailable');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCP\IUserManager')->willThrowException($failure);

		try {
			$this->service($container)->getBulkUserInfo(['c-1']);
			$this->fail('The failure was swallowed');
		} catch (\RuntimeException $e) {
			$this->assertSame($failure, $e);
		}

		$this->assertSame(['ContactpersoonService: Failed to get bulk user info'], $this->errors);
	}//end testABulkLookupWithoutTheUserManagerIsRethrown()

	/**
	 * An object service that cannot be resolved is logged and leaves the list empty.
	 *
	 * @return void
	 */
	public function testAnUnresolvableObjectServiceGivesAnEmptyList(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('not registered'));

		$this->assertSame([], $this->service($container)->getContactPersonsForOrganization('o-1'));
		$this->assertSame(['ContactpersoonService: Failed to get ObjectService: not registered'], $this->errors);
	}//end testAnUnresolvableObjectServiceGivesAnEmptyList()

	/**
	 * A username save that fails is logged, not thrown, after the username was set on the object.
	 *
	 * @return void
	 */
	public function testAFailingUsernameSaveIsLoggedNotThrown(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->expects($this->once())->method('saveObject')->willThrowException(new \RuntimeException('locked'));
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		$contact = new class {
			/**
			 * @var array<string, mixed>
			 */
			public array $object = ['voornaam' => 'Anna'];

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
			 * @return int
			 */
			public function getId(): int {
				return 7;
			}

			/**
			 * @return string
			 */
			public function getUuid(): string {
				return 'c-1';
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

		(new \ReflectionMethod(ContactpersoonService::class, 'updateContactPersonUsername'))
			->invoke($this->service($container), $contact, 'anna');

		$this->assertSame(['voornaam' => 'Anna', 'username' => 'anna'], $contact->object);
		$this->assertSame(['ContactpersoonService: Failed to update contactpersoon username'], $this->errors);
	}//end testAFailingUsernameSaveIsLoggedNotThrown()
}//end class
