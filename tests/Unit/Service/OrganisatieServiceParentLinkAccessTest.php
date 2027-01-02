<?php

/**
 * Test for the parent link rollback of OrganisatieService.
 *
 * Pins that a parent link which would remove the creator's access to the new
 * organisation is rolled back and reported.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/organisatie-service/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Service\Organisation\NewOrganisation;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\Stackiq\Service\OrganisatieService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;

/**
 * Tests for the parent link that would remove the creator's access.
 */
class OrganisatieServiceParentLinkAccessTest extends TestCase {

	/**
	 * Build the service with a creator who has, or has not, access after the link.
	 *
	 * @param bool  $hasAccess Whether hasAccessToOrganisation answers true.
	 * @param array $saved     Receives [uuid, parent] for each save.
	 * @param array $logs      Receives [level, message] for each log line.
	 *
	 * @return OrganisatieService The service.
	 */
	private function buildService(bool $hasAccess, array &$saved, array &$logs): OrganisatieService {
		$active = new Organisation();
		$active->setUuid('parent-1');
		$organisations = $this->createMock(OrganisationService::class);
		$organisations->method('getActiveOrganisation')->willReturn($active);
		$organisations->method('hasAccessToOrganisation')->willReturn($hasAccess);
		$organisations->method('createOrganisation')->willReturnCallback(
			static function (NewOrganisation $details): Organisation {
				$entity = new Organisation();
				$entity->setUuid($details->uuid);
				$entity->setActive(true);
				return $entity;
			}
		);
		$mapper = $this->createMock(OrganisationMapper::class);
		$mapper->method('save')->willReturnCallback(
			static function (Organisation $org) use (&$saved): Organisation {
				$saved[] = [$org->getUuid(), $org->getParent()];
				return $org;
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => $id === 'OCA\\OpenRegister\\Db\\OrganisationMapper' ? $mapper : $organisations
		);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isEnabledForUser')->willReturn(true);
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['info', 'error', 'debug', 'warning'] as $level) {
			$logger->method($level)->willReturnCallback(
				static function (string $message) use (&$logs, $level): void {
					$logs[] = [$level, $message];
				}
			);
		}

		$reflection = new ReflectionClass(OrganisatieService::class);
		$service    = $reflection->newInstanceWithoutConstructor();
		foreach (['container' => $container, 'logger' => $logger, 'appManager' => $apps] as $name => $value) {
			$reflection->getProperty($name)->setValue($service, $value);
		}

		return $service;
	}//end buildService()

	/**
	 * A link that removes the creator's access is undone, saved and reported.
	 *
	 * @return void
	 */
	public function testALinkThatRemovesCreatorAccessIsRolledBack(): void {
		$saved   = [];
		$logs    = [];
		$service = $this->buildService(hasAccess: false, saved: $saved, logs: $logs);

		$result = $service->createOrganisationInOpenRegister(['id' => 'child-1', 'name' => 'Team B', 'type' => 'Team', 'status' => 'actief']);

		$this->assertNull($result->getParent());
		$this->assertSame([['child-1', 'parent-1'], ['child-1', null]], $saved);
		$this->assertNotNull($service->getParentLinkWarning());
		$this->assertContains(['warning', 'OrganisatieService: Parent link would remove the creator\'s access, rolled back'], $logs);
		$this->assertNotContains(['info', 'OrganisatieService: Linked organisation to parent'], $logs);
	}//end testALinkThatRemovesCreatorAccessIsRolledBack()

	/**
	 * A link that keeps the creator's access stays, without a warning.
	 *
	 * @return void
	 */
	public function testALinkThatKeepsCreatorAccessStays(): void {
		$saved   = [];
		$logs    = [];
		$service = $this->buildService(hasAccess: true, saved: $saved, logs: $logs);

		$result = $service->createOrganisationInOpenRegister(['id' => 'child-1', 'name' => 'Team B', 'type' => 'Team', 'status' => 'actief']);

		$this->assertSame('parent-1', $result->getParent());
		$this->assertSame([['child-1', 'parent-1']], $saved);
		$this->assertNull($service->getParentLinkWarning());
	}//end testALinkThatKeepsCreatorAccessStays()
}//end class
