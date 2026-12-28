<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\Stackiq\OrganisationRecordLookup;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Looking up an organisation record: not configured, absent, found, and no OpenRegister.
 */
#[CoversClass(\OCA\Stackiq\Service\Stackiq\OrganisationRecordLookup::class)]
final class OrganisationRecordLookupTest extends TestCase {

	/**
	 * Build the lookup over mocks.
	 *
	 * @param array<int, string>   $apps     The installed apps.
	 * @param int|null                $register The configured register id.
	 * @param int|null                $schema   The configured schema id.
	 * @param object|null             $found    What the object service returns.
	 * @param LoggerInterface|null    $logger   The logger.
	 *
	 * @return OrganisationRecordLookup
	 */
	private function lookup(array $apps, ?int $register, ?int $schema, ?object $found, ?LoggerInterface $logger=null): OrganisationRecordLookup {
		$reader = $this->createMock(RegisterConfigReaderInterface::class);
		$reader->method('getRegisterIdForObjectType')->willReturn($register);
		$reader->method('getSchemaIdForObjectType')->willReturn($schema);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($found);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => $id === RegisterConfigReaderInterface::class ? $reader : $objects
		);
		$apps_ = $this->createMock(IAppManager::class);
		$apps_->method('getInstalledApps')->willReturn($apps);

		return new OrganisationRecordLookup($container, $apps_, $logger ?? $this->createMock(LoggerInterface::class));
	}//end lookup()

	/**
	 * Without OpenRegister the lookup refuses.
	 *
	 * @return void
	 */
	public function testItThrowsWithoutOpenRegister(): void {
		$this->expectException(RuntimeException::class);
		$this->lookup([], 1, 2, null)->find('uuid');
	}//end testItThrowsWithoutOpenRegister()

	/**
	 * An unconfigured register or schema logs a warning and returns null.
	 *
	 * @return void
	 */
	public function testItReturnsNullWhenNotConfigured(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning');

		self::assertNull($this->lookup(['openregister'], null, 2, null, $logger)->find('uuid'));
	}//end testItReturnsNullWhenNotConfigured()

	/**
	 * A configured register with no schema is just as unconfigured.
	 *
	 * @return void
	 */
	public function testItReturnsNullWhenOnlyTheSchemaIsMissing(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning');

		self::assertNull($this->lookup(['openregister'], 1, null, null, $logger)->find('uuid'));
	}//end testItReturnsNullWhenOnlyTheSchemaIsMissing()

	/**
	 * An absent record gives null.
	 *
	 * @return void
	 */
	public function testItReturnsNullWhenTheRecordIsAbsent(): void {
		self::assertNull($this->lookup(['openregister'], 1, 2, null)->find('uuid'));
	}//end testItReturnsNullWhenTheRecordIsAbsent()

	/**
	 * A found record gives its object array.
	 *
	 * @return void
	 */
	public function testItReturnsTheObjectOfTheFoundRecord(): void {
		$found = $this->createMock(ObjectEntityInterface::class);
		$found->method('getObject')->willReturn(['name' => 'Gemeente']);

		self::assertSame(['name' => 'Gemeente'], $this->lookup(['openregister'], 1, 2, $found)->find('uuid'));
	}//end testItReturnsTheObjectOfTheFoundRecord()
}//end class
