<?php

/**
 * Tests for the organizations folder tree of an ArchiMate import when the AMEF
 * configuration names no organisation schema (a fresh install).
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Service\OrganisationService;
use OCA\Stackiq\Service\ArchiMate\ArchiMateImportScope;
use OCA\Stackiq\Service\ArchiMateImportService;
use OCA\Stackiq\Service\ProgressTracker;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins that a missing organisation schema leaves out only the folder tree.
 */
#[CoversClass(\OCA\Stackiq\Service\ArchiMateImportService::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\ArchiMateImportScope::class)]
final class ArchiMateImportOrganisationTreeTest extends TestCase {

	/**
	 * Every warning logged.
	 *
	 * @var array<int, string>
	 */
	private array $warnings = [];

	/**
	 * Run the non-view sections with the given organisation schema id.
	 *
	 * @param int|null $orgSchemaId The configured organisation schema id.
	 *
	 * @return array The objects the import would store.
	 */
	private function objects(?int $orgSchemaId): array {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string|\Stringable $message, array $context = []): void {
				$this->warnings[] = (string) $message;
			}
		);

		$service = new ArchiMateImportService(
			config: $this->createMock(IAppConfig::class),
			userSession: $this->createMock(IUserSession::class),
			appManager: $this->createMock(IAppManager::class),
			container: $this->createMock(ContainerInterface::class),
			logger: $logger,
			settingsService: $this->createMock(ObjectTypeLocatorInterface::class),
			organisationService: $this->createMock(OrganisationService::class),
			dbConnection: $this->createMock(IDBConnection::class),
			progressTracker: $this->createMock(ProgressTracker::class)
		);

		$cache = new \ReflectionProperty(ArchiMateImportService::class, 'cachedConfig');
		$cache->setAccessible(true);
		$cache->setValue(
			$service,
			[
				'userId' => 'admin',
				'organisation' => 'default',
				'registerId' => 4,
				'schemaIds' => ['organization' => $orgSchemaId],
			]
		);

		$method = new \ReflectionMethod(ArchiMateImportService::class, 'bulkProcessNonViewSections');
		$method->setAccessible(true);

		return $method->invoke(
			$service,
			['organizations' => ['item' => [['label' => 'Applicaties']]]],
			new ArchiMateImportScope(modelIdentifier: 'id-model-1', propDefMap: [])
		);
	}//end objects()

	/**
	 * Without an organisation schema the import goes on without the tree and warns.
	 *
	 * @return void
	 */
	public function testWithoutAnOrganisationSchemaTheTreeIsLeftOutWithAWarning(): void {
		$objects = $this->objects(orgSchemaId: null);

		$this->assertSame([], $objects);
		$this->assertCount(1, $this->warnings);
		$this->assertStringContainsString('no organisation schema', $this->warnings[0]);
	}//end testWithoutAnOrganisationSchemaTheTreeIsLeftOutWithAWarning()

	/**
	 * With an organisation schema the tree is one object in that schema.
	 *
	 * @return void
	 */
	public function testWithAnOrganisationSchemaTheTreeIsOneObject(): void {
		$objects = $this->objects(orgSchemaId: 7);

		$this->assertCount(1, $objects);
		$this->assertSame(7, $objects[0]['@self']['schema']);
		$this->assertSame('org-model-1', $objects[0]['@self']['id']);
		$this->assertSame('Organizations', $objects[0]['name']);
		$this->assertSame([], $this->warnings);
	}//end testWithAnOrganisationSchemaTheTreeIsOneObject()
}//end class
