<?php

/**
 * AanbodService::getAanbod(): which schemas are searched for the acting
 * organisation, what is left out, and how the combined list is paged.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\Stackiq\Service\AanbodService;
use OCA\Stackiq\Service\EmptyListing;
use OCA\Stackiq\Service\OpenRegisterLookup;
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
 * Paging of the combined aanbod list.
 */
#[CoversClass(AanbodService::class)]
#[UsesClass(OpenRegisterLookup::class)]
#[UsesClass(EmptyListing::class)]
final class AanbodServicePagingTest extends TestCase {

	private const ORG = 'org-acting';

	/**
	 * Objects per schema, in the order OpenRegister returns them.
	 *
	 * @var array<string, list<array<string, mixed>|object>>
	 */
	private array $objects = [];

	/**
	 * Schemas whose search throws.
	 *
	 * @var list<string>
	 */
	private array $failing = [];

	/**
	 * The queries sent to OpenRegister.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $queries = [];

	/**
	 * Logged warnings and errors as [level, message].
	 *
	 * @var list<array{0: string, 1: string}>
	 */
	private array $logged = [];

	/**
	 * Build the service over the given voorzieningen config.
	 *
	 * @param array<string, string> $config The voorzieningen config.
	 *
	 * @return AanbodService
	 */
	private function service(array $config): AanbodService {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('searchObjectsPaginated')->willReturnCallback(
			function (array $query, bool $_rbac, bool $_multitenancy): array {
				$this->assertFalse($_rbac);
				$this->assertFalse($_multitenancy);
				$this->queries[] = $query;
				$schema          = $query['@self']['schema'];
				if (in_array($schema, $this->failing, true) === true) {
					throw new \RuntimeException('search failed for ' . $schema);
				}

				// OpenRegister pages the way its own query asks.
				$limit  = ($query['_limit'] ?? 20);
				$offset = ($query['_offset'] ?? ((($query['_page'] ?? 1) - 1) * $limit));
				return ['results' => array_slice($this->objects[$schema] ?? [], $offset, $limit)];
			}
		);

		$organisation = new Organisation();
		$organisation->setUuid(self::ORG);
		$organisations = $this->createMock(OrganisationService::class);
		$organisations->method('getActiveOrganisation')->willReturn($organisation);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => $id === 'OCA\OpenRegister\Service\OrganisationService' ? $organisations : $objectService
		);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn(['openregister']);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getVoorzieningenConfig')->willReturn($config);

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($this->createMock(IUser::class));

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message) use ($level): void {
					$this->logged[] = [$level, $message];
				}
			);
		}

		return new AanbodService(
			config: $this->createMock(IAppConfig::class),
			appManager: $appManager,
			container: $container,
			logger: $logger,
			settingsService: $settings,
			userSession: $userSession
		);
	}

	/**
	 * Objects with the given ids, owned by another organisation.
	 *
	 * @param string ...$ids The ids.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function offered(string ...$ids): array {
		return array_map(static fn (string $id): array => ['id' => $id, '@self' => ['organisation' => 'org-other']], $ids);
	}

	/**
	 * The ids of a result list.
	 *
	 * @param array<string, mixed> $result The getAanbod() result.
	 *
	 * @return list<string>
	 */
	private static function ids(array $result): array {
		return array_column($result['results'], 'id');
	}

	/**
	 * Page two of the combined list holds the objects after page one, whatever
	 * schema they come from: every schema is searched from its start up to the
	 * end of the page, and the page is cut once, from the combined list.
	 *
	 * @return void
	 */
	public function testALaterPageHoldsTheObjectsAfterTheFirstPage(): void {
		$this->objects = [
			'schema-usage'  => self::offered('u1', 'u2', 'u3'),
			'schema-module' => self::offered('m1', 'm2', 'm3'),
		];
		$service = $this->service(['register' => 'reg-1', 'gebruik_schema' => 'schema-usage', 'module_schema' => 'schema-module']);

		$first  = $service->getAanbod(['_limit' => 2, '_page' => 1]);
		$second = $service->getAanbod(['_limit' => 2, '_page' => 2]);

		$this->assertSame(['u1', 'u2'], self::ids($first));
		$this->assertSame(['u3', 'm1'], self::ids($second));
		$this->assertSame(['page' => 2, 'limit' => 2, 'offset' => 2], array_intersect_key($second, ['page' => 0, 'limit' => 0, 'offset' => 0]));
		$this->assertSame(
			[
				['@self' => ['register' => 'reg-1', 'schema' => 'schema-usage'], 'consumer' => self::ORG, '_limit' => 4],
				['@self' => ['register' => 'reg-1', 'schema' => 'schema-module'], 'provider' => self::ORG, '_limit' => 4],
			],
			array_slice($this->queries, 2)
		);
	}

	/**
	 * An explicit offset wins over the page, and the searches reach that far.
	 *
	 * @return void
	 */
	public function testAnOffsetWinsOverThePage(): void {
		$this->objects = ['schema-usage' => self::offered('u1', 'u2', 'u3', 'u4', 'u5')];
		$service       = $this->service(['register' => 'reg-1', 'gebruik_schema' => 'schema-usage']);

		$result = $service->getAanbod(['limit' => 2, '_page' => 1, '_offset' => 3, '_source' => 'database']);

		$this->assertSame(['u4', 'u5'], self::ids($result));
		$this->assertSame(3, $result['offset']);
		$this->assertSame(
			[['@self' => ['register' => 'reg-1', 'schema' => 'schema-usage'], 'consumer' => self::ORG, '_limit' => 5, '_source' => 'database']],
			$this->queries
		);
	}

	/**
	 * Usage is matched on its consumer, the other types on their provider; each
	 * object is tagged with its type, entities are serialised with their @self,
	 * and objects the acting organisation already owns are left out.
	 *
	 * @return void
	 */
	public function testEveryTypeIsSearchedTaggedAndOwnObjectsAreLeftOut(): void {
		$entity = new class implements \JsonSerializable {
			/**
			 * @return array<string, mixed> The object with its @self.
			 */
			public function jsonSerialize(): array {
				return ['id' => 'c1', '@self' => ['organisation' => null]];
			}
		};
		$this->objects = [
			'schema-usage'      => self::offered('u1'),
			'schema-connection' => [$entity],
			'schema-module'     => [['id' => 'own', '@self' => ['organisation' => self::ORG]], ...self::offered('m1')],
			'schema-service'    => self::offered('s1'),
		];
		$service = $this->service(
			[
				'register'         => 'reg-1',
				'gebruik_schema'   => 'schema-usage',
				'koppeling_schema' => 'schema-connection',
				'module_schema'    => 'schema-module',
				'dienst_schema'    => 'schema-service',
			]
		);

		$result = $service->getAanbod();

		$this->assertSame(['u1', 'c1', 'm1', 's1'], self::ids($result));
		$this->assertSame(['usage', 'connection', 'module', 'catalogService'], array_column($result['results'], '_aanbod_type'));
		$this->assertSame(4, $result['total']);
		$this->assertSame(['consumer', 'provider', 'provider', 'provider'], array_map(static fn (array $q): string => array_keys($q)[1], $this->queries));
		$this->assertSame([20, 20, 20, 20], array_column($this->queries, '_limit'));
	}

	/**
	 * A schema whose search fails is logged and skipped; the others still answer.
	 *
	 * @return void
	 */
	public function testAFailingSchemaIsSkipped(): void {
		$this->objects = ['schema-usage' => self::offered('u1'), 'schema-module' => self::offered('m1')];
		$this->failing = ['schema-usage'];
		$service       = $this->service(['register' => 'reg-1', 'gebruik_schema' => 'schema-usage', 'module_schema' => 'schema-module']);

		$result = $service->getAanbod();

		$this->assertSame(['m1'], self::ids($result));
		$this->assertSame([['warning', 'Failed to get aanbod objects from schema']], $this->logged);
	}

	/**
	 * Without a configured register nothing is searched and the empty page
	 * carries the error.
	 *
	 * @return void
	 */
	public function testWithoutARegisterTheEmptyPageCarriesTheError(): void {
		$result = $this->service(['gebruik_schema' => 'schema-usage'])->getAanbod();

		$this->assertSame([], $this->queries);
		$this->assertSame([], $result['results']);
		$this->assertSame('Failed to retrieve aanbod: Voorzieningen register not configured', $result['error']);
		$this->assertSame([['error', 'Failed to get aanbod objects']], $this->logged);
	}
}
