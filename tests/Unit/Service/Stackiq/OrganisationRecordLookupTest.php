<?php

/**
 * Unit tests for OrganisationRecordLookup
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service\Stackiq
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Stackiq;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\Stackiq\OrganisationRecordLookup;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Finds organisation records in OpenRegister by UUID.
 *
 * @covers \OCA\Stackiq\Service\Stackiq\OrganisationRecordLookup
 */
final class OrganisationRecordLookupTest extends TestCase {

	/**
	 * Build the lookup over the given collaborators.
	 *
	 * @param array<int, string>          $apps     Installed app ids.
	 * @param array{0: ?int, 1: ?int}     $ids      Register and schema id for organisations.
	 * @param ObjectServiceInterface|null $objects  The object service, when OpenRegister is installed.
	 * @param LoggerInterface|null        $logger   The logger.
	 *
	 * @return OrganisationRecordLookup The lookup.
	 */
	private function lookup(array $apps, array $ids, ?ObjectServiceInterface $objects, ?LoggerInterface $logger=null): OrganisationRecordLookup {
		$config = $this->createMock(RegisterConfigReaderInterface::class);
		$config->method('getRegisterIdForObjectType')->with('organization')->willReturn($ids[0]);
		$config->method('getSchemaIdForObjectType')->with('organization')->willReturn($ids[1]);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): mixed => $id === RegisterConfigReaderInterface::class ? $config : $objects
		);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn($apps);

		return new OrganisationRecordLookup($container, $appManager, $logger ?? $this->createMock(LoggerInterface::class));
	}//end lookup()

	/**
	 * A found organisation returns its object data.
	 *
	 * @return void
	 */
	public function testFindReturnsTheObjectData(): void {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn(['name' => 'Gemeente Test']);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects(self::once())->method('find')->willReturn($entity);

		$lookup = $this->lookup(['openregister'], [3, 4], $objects);

		self::assertSame(['name' => 'Gemeente Test'], $lookup->find('uuid-1'));
	}//end testFindReturnsTheObjectData()

	/**
	 * An unknown organisation returns null.
	 *
	 * @return void
	 */
	public function testFindReturnsNullWhenTheOrganisationIsAbsent(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn(null);

		self::assertNull($this->lookup(['openregister'], [3, 4], $objects)->find('missing'));
	}//end testFindReturnsNullWhenTheOrganisationIsAbsent()

	/**
	 * A missing register or schema id logs a warning and returns null without querying.
	 *
	 * @return void
	 */
	public function testFindReturnsNullAndWarnsWithoutConfiguredIds(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects(self::never())->method('find');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning');

		self::assertNull($this->lookup(['openregister'], [null, 4], $objects, $logger)->find('uuid-1'));
	}//end testFindReturnsNullAndWarnsWithoutConfiguredIds()

	/**
	 * Without OpenRegister installed the lookup refuses.
	 *
	 * @return void
	 */
	public function testFindThrowsWhenOpenRegisterIsNotInstalled(): void {
		$this->expectException(RuntimeException::class);

		$this->lookup(['files'], [3, 4], null)->find('uuid-1');
	}//end testFindThrowsWhenOpenRegisterIsNotInstalled()
}//end class
