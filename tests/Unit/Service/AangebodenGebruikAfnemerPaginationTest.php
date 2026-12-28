<?php

/**
 * Tests for the paging of AangebodenGebruikService::getGebruiksWhereAfnemer():
 * the offered gebruik is fetched in one batch, the rows the acting
 * organisation already took over are dropped, and the rest is paged by
 * page or offset with next and previous links.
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
 * Pins how the afnemer listing filters and pages.
 */
#[CoversClass(\OCA\Stackiq\Service\AangebodenGebruikService::class)]
#[UsesClass(\OCA\Stackiq\Service\OpenRegisterLookup::class)]
final class AangebodenGebruikAfnemerPaginationTest extends TestCase {

	private const ACTING_ORG = 'org-acting';

	private const AFNEMER_PATH = '/index.php/apps/stackiq/api/aangeboden-gebruik/afnemer';

	/**
	 * The queries sent to the object service.
	 *
	 * @var array<int, array>
	 */
	private array $queries = [];

	/**
	 * Build the service over this search answer.
	 *
	 * @param array<int, mixed> $rows The rows the search answers.
	 *
	 * @return AangebodenGebruikService
	 */
	private function service(array $rows): AangebodenGebruikService {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn(['openregister']);
		$appManager->method('isInstalled')->willReturn(true);

		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('searchObjectsPaginated')->willReturnCallback(
			function (array $query) use ($rows): array {
				$this->queries[] = $query;
				return ['results' => $rows, 'total' => count($rows), 'page' => 1, 'pages' => 1, 'next' => 'stale'];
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
		$settings->method('getVoorzieningenConfig')->willReturn(['register' => 'reg-1', 'gebruik_schema' => 'schema-gebruik']);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('acting-user');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		return new AangebodenGebruikService(
			config: $this->createMock(IAppConfig::class),
			appManager: $appManager,
			container: $container,
			logger: $this->createMock(LoggerInterface::class),
			settingsService: $settings,
			userSession: $userSession
		);
	}//end service()

	/**
	 * One offered row owned by this organisation.
	 *
	 * @param string $id    The row id.
	 * @param string $owner The owning organisation.
	 *
	 * @return array<string, mixed>
	 */
	private static function row(string $id, string $owner = 'org-supplier'): array {
		return ['id' => $id, '@self' => ['organisation' => $owner]];
	}//end row()

	/**
	 * Six offered rows, one of them already taken over by the acting organisation.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function offered(): array {
		return [
			self::row('g1'),
			self::row('g2'),
			self::row('g3', self::ACTING_ORG),
			self::row('g4'),
			self::row('g5'),
			self::row('g6'),
		];
	}//end offered()

	/**
	 * The ids of the rows in a result.
	 *
	 * @param array $result The listing.
	 *
	 * @return array<int, string>
	 */
	private static function ids(array $result): array {
		return array_map(fn ($row): string => is_array($row) === true ? $row['id'] : $row->getObject()['id'], $result['results']);
	}//end ids()

	/**
	 * A middle page drops the taken-over row, pages the rest and links both ways.
	 *
	 * @return void
	 */
	public function testAMiddlePageLinksToTheNextAndPreviousPage(): void {
		$result = $this->service(self::offered())->getGebruiksWhereAfnemer(['_limit' => 2, '_page' => 2]);

		$this->assertSame(['g4', 'g5'], self::ids($result));
		$this->assertSame(5, $result['total']);
		$this->assertSame(3, $result['pages']);
		$this->assertSame(2, $result['page']);
		$this->assertSame(2, $result['offset']);
		$this->assertSame(self::AFNEMER_PATH.'?_limit=2&_source=database&page=3', $result['next']);
		$this->assertSame(self::AFNEMER_PATH.'?_limit=2&_source=database&page=1', $result['previous']);
		$this->assertSame(self::ACTING_ORG, $this->queries[0]['consumer']);
	}//end testAMiddlePageLinksToTheNextAndPreviousPage()

	/**
	 * An explicit offset wins over the page and sets the page it falls on; the last page has no next link.
	 *
	 * @return void
	 */
	public function testAnOffsetSetsThePageAndTheLastPageHasNoNextLink(): void {
		$result = $this->service(self::offered())->getGebruiksWhereAfnemer(['_limit' => 2, '_page' => 1, '_offset' => 4]);

		$this->assertSame(['g6'], self::ids($result));
		$this->assertSame(3, $result['page']);
		$this->assertSame(4, $result['offset']);
		$this->assertArrayNotHasKey('next', $result);
		$this->assertSame(self::AFNEMER_PATH.'?_limit=2&_source=database&page=2', $result['previous']);
	}//end testAnOffsetSetsThePageAndTheLastPageHasNoNextLink()

	/**
	 * An entity row is read through its object; one taken over by the acting organisation is dropped too.
	 *
	 * @return void
	 */
	public function testEntityRowsAreFilteredByTheirObject(): void {
		$entity = fn (array $data): object => new class ($data) {
			/**
			 * Constructor.
			 *
			 * @param array $data The object data.
			 */
			public function __construct(private array $data) {
			}

			/**
			 * The object data.
			 *
			 * @return array
			 */
			public function getObject(): array {
				return $this->data;
			}
		};

		$result = $this->service([$entity(self::row('e1')), $entity(self::row('e2', self::ACTING_ORG))])->getGebruiksWhereAfnemer();

		$this->assertSame(['e1'], self::ids($result));
		$this->assertSame(1, $result['total']);
		$this->assertSame(1, $result['page']);
		$this->assertArrayNotHasKey('next', $result);
		$this->assertArrayNotHasKey('previous', $result);
	}//end testEntityRowsAreFilteredByTheirObject()
}//end class
