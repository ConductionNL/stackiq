<?php

/**
 * Tests for AangebodenGebruikService::getGebruiksWhereDeelnemers(): the
 * gebruik the acting organisation takes part in, marked with where it came
 * from, and what a failing search or a missing configuration answers.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/aangeboden-gebruik-api/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\Stackiq\Service\AangebodenGebruikService;
use OCA\Stackiq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins what the deelnemers listing answers.
 */
#[CoversClass(\OCA\Stackiq\Service\AangebodenGebruikService::class)]
#[UsesClass(\OCA\Stackiq\Service\OpenRegisterLookup::class)]
#[UsesClass(\OCA\Stackiq\Service\SearchBounds::class)]
final class AangebodenGebruikDeelnemersTest extends TestCase {

	private const ACTING_ORG = 'org-acting';

	/**
	 * The queries sent to the object service.
	 *
	 * @var array<int, array>
	 */
	private array $queries = [];

	/**
	 * Every warning and error as [level, message, error].
	 *
	 * @var array<int, array{0: string, 1: string, 2: mixed}>
	 */
	private array $logged = [];

	/**
	 * Build the service.
	 *
	 * @param array<int, mixed>     $rows   The rows the search answers.
	 * @param \Exception|null       $search Thrown by the search, when set.
	 * @param array<string, string> $config The voorzieningen config.
	 *
	 * @return AangebodenGebruikService
	 */
	private function service(
		array $rows = [],
		?\Exception $search = null,
		array $config = ['register' => 'reg-1', 'gebruik_schema' => 'schema-gebruik'],
	): AangebodenGebruikService {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn(['openregister']);
		$appManager->method('isInstalled')->willReturn(true);

		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('searchObjects')->willReturnCallback(
			function (array $query) use ($rows, $search): array {
				$this->queries[] = $query;
				if ($search !== null) {
					throw $search;
				}

				return $rows;
			}
		);

		$organisation = new Organisation();
		$organisation->setUuid(self::ACTING_ORG);
		$organisationService = $this->createMock(OrganisationService::class);
		$organisationService->method('getActiveOrganisation')->willReturn($organisation);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id) => $id === 'OCA\OpenRegister\Service\OrganisationService' ? $organisationService : $objectService
		);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getVoorzieningenConfig')->willReturn($config);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('acting-user');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message, array $context = []) use ($level): void {
					$this->logged[] = [$level, $message, $context['error'] ?? null];
				}
			);
		}

		return new AangebodenGebruikService(
			config: $this->createMock(IAppConfig::class),
			appManager: $appManager,
			container: $container,
			logger: $logger,
			settingsService: $settings,
			userSession: $userSession
		);
	}//end service()

	/**
	 * Array and entity rows come back as arrays marked with the filter and the schema.
	 *
	 * @return void
	 */
	public function testRowsAreMarkedWithTheFilterAndTheSchema(): void {
		$entity = new class implements \JsonSerializable {
			/**
			 * The object data.
			 *
			 * @return array
			 */
			public function jsonSerialize(): array {
				return ['id' => 'g2'];
			}
		};

		$result = $this->service(rows: [['id' => 'g1'], $entity])->getGebruiksWhereDeelnemers(['_limit' => 50]);

		$this->assertSame(
			[
				'success' => true,
				'gebruiks' => [
					['id' => 'g1', '_filter_type' => 'participants', '_schema_id' => 'schema-gebruik'],
					['id' => 'g2', '_filter_type' => 'participants', '_schema_id' => 'schema-gebruik'],
				],
				'count' => 2,
				'filter_type' => 'participants',
				'organisation' => self::ACTING_ORG,
			],
			$result
		);
		$this->assertSame(self::ACTING_ORG, $this->queries[0]['participants']);
		$this->assertSame(['register' => 'reg-1', 'schema' => 'schema-gebruik'], $this->queries[0]['@self']);
		$this->assertSame([], $this->logged);
	}//end testRowsAreMarkedWithTheFilterAndTheSchema()

	/**
	 * A failing search is logged per schema and leaves an empty, successful listing.
	 *
	 * @return void
	 */
	public function testAFailingSearchIsLoggedAndListsNothing(): void {
		$result = $this->service(search: new \RuntimeException('search broke'))->getGebruiksWhereDeelnemers();

		$this->assertTrue($result['success']);
		$this->assertSame([], $result['gebruiks']);
		$this->assertSame(0, $result['count']);
		$this->assertSame([['warning', 'Failed to get deelnemers gebruiks from schema', 'search broke']], $this->logged);
	}//end testAFailingSearchIsLoggedAndListsNothing()

	/**
	 * A missing gebruik configuration answers a failure and is logged.
	 *
	 * @return void
	 */
	public function testAMissingConfigurationAnswersAFailure(): void {
		$result = $this->service(config: [])->getGebruiksWhereDeelnemers();

		$this->assertFalse($result['success']);
		$this->assertStringStartsWith('Failed to retrieve gebruiks: ', $result['error']);
		$this->assertSame([], $result['gebruiks']);
		$this->assertSame(0, $result['count']);
		$this->assertSame([], $this->queries);
		$this->assertContains('Failed to get deelnemers gebruiks', array_column($this->logged, 1));
	}//end testAMissingConfigurationAnswersAFailure()
}//end class
