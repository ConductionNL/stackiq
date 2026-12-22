<?php

/**
 * OrganisationWithContacts tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/method-decomposition/tasks.md#task-6
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\OrganisationWithContacts;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The read of an organisation with its contactpersonen extended.
 */
class OrganisationWithContactsTest extends TestCase {
	/**
	 * The arguments ObjectService::find() received.
	 *
	 * @var array<string, mixed>
	 */
	public array $call = [];

	/**
	 * The organisation is read from the configured register and schema, with contactpersonen, without RBAC or multitenancy.
	 *
	 * @return void
	 */
	public function testReadsTheConfiguredOrganisationWithItsContacts(): void {
		$test = $this;
		$objects = new class($test) {
			/**
			 * Constructor.
			 *
			 * @param OrganisationWithContactsTest $test The test that records the call.
			 */
			public function __construct(private OrganisationWithContactsTest $test) {
			}

			/**
			 * Record the call and answer an organisation.
			 *
			 * @param string $id            The uuid.
			 * @param mixed  $options       The find options.
			 * @param bool   $_rbac         Whether RBAC applies.
			 * @param bool   $_multitenancy Whether multitenancy applies.
			 *
			 * @return array<string, string>
			 */
			public function find(string $id, mixed $options, bool $_rbac=true, bool $_multitenancy=true): array {
				$this->test->call = [$id, $options->register, $options->schema, $options->extend, $_rbac, $_multitenancy];
				return ['found' => $id];
			}
		};
		$container = $this->containerServing(objects: $objects);
		$settings = $this->createMock(RegisterConfigReaderInterface::class);
		$settings->method('getVoorzieningenConfig')->willReturn(['register' => '7', 'organisatie_schema' => '21']);

		$found = (new OrganisationWithContacts(container: $container, settings: $settings))->find(objectId: 'org-1');

		$this->assertSame(['found' => 'org-1'], $found);
		$this->assertSame(['org-1', '7', '21', ['contactpersonen'], false, false], $this->call);
	}//end testReadsTheConfiguredOrganisationWithItsContacts()

	/**
	 * Without a configured register or schema the read still goes out, with empty ids.
	 *
	 * @return void
	 */
	public function testAMissingConfigurationReadsWithEmptyIds(): void {
		$test = $this;
		$objects = new class($test) {
			/**
			 * Constructor.
			 *
			 * @param OrganisationWithContactsTest $test The test that records the call.
			 */
			public function __construct(private OrganisationWithContactsTest $test) {
			}

			/**
			 * Record the register and schema.
			 *
			 * @param string $id            The uuid.
			 * @param mixed  $options       The find options.
			 * @param bool   $_rbac         Whether RBAC applies.
			 * @param bool   $_multitenancy Whether multitenancy applies.
			 *
			 * @return null
			 */
			public function find(string $id, mixed $options, bool $_rbac=true, bool $_multitenancy=true): mixed {
				$this->test->call = [$options->register, $options->schema];
				return null;
			}
		};
		$container = $this->containerServing(objects: $objects);
		$settings = $this->createMock(RegisterConfigReaderInterface::class);
		$settings->method('getVoorzieningenConfig')->willReturn([]);

		$this->assertNull((new OrganisationWithContacts(container: $container, settings: $settings))->find(objectId: 'org-2'));
		$this->assertSame(['', ''], $this->call);
	}//end testAMissingConfigurationReadsWithEmptyIds()

	/**
	 * A container that serves the object service and an app manager that has OpenRegister installed or not.
	 *
	 * @param object $objects   The object service.
	 * @param bool   $installed Whether OpenRegister is installed.
	 *
	 * @return ContainerInterface The container.
	 */
	private function containerServing(object $objects, bool $installed = true): ContainerInterface {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->with('openregister')->willReturn($installed);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => ($id === IAppManager::class) ? $appManager : $objects
		);

		return $container;
	}//end containerServing()

	/**
	 * Without OpenRegister installed nothing is read.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterNothingIsRead(): void {
		$container = $this->containerServing(objects: new \stdClass(), installed: false);

		$this->expectExceptionMessage('OpenRegister app is not installed');
		(new OrganisationWithContacts(container: $container, settings: $this->createMock(RegisterConfigReaderInterface::class)))->find(objectId: 'org-3');
	}//end testWithoutOpenRegisterNothingIsRead()
}
