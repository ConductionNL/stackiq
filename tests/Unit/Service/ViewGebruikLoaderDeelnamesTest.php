<?php

/**
 * Deelnames and owned usage loading for view enrichment: scoping, failure paths.
 *
 * @category Tests
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/deelnames-gebruik/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use Exception;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\ViewGebruikLoader;
use OCA\Stackiq\Service\ViewModuleExpander;
use OCA\Stackiq\Service\ViewOpenRegisterAccess;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Covers ViewGebruikLoader for the deelnames scenarios.
 */
#[CoversClass(\OCA\Stackiq\Service\ViewGebruikLoader::class)]
#[UsesClass(\OCA\Stackiq\Service\ViewModuleExpander::class)]
#[UsesClass(\OCA\Stackiq\Service\ViewOpenRegisterAccess::class)]
#[UsesClass(\OCA\Stackiq\Service\SearchBounds::class)]
class ViewGebruikLoaderDeelnamesTest extends TestCase {

	/**
	 * Each searchObjects() call: [query, rbac, multitenancy].
	 *
	 * @var array<int, array>
	 */
	private array $searches = [];

	/**
	 * The levels and messages logged.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $logged = [];

	/**
	 * Build a loader. `$rows` is returned by the search, or thrown when it is an Exception.
	 *
	 * @param array|Exception $rows         The search answer.
	 * @param array           $config       The voorzieningen config.
	 * @param string|null     $organisation The active organisation uuid.
	 *
	 * @return ViewGebruikLoader
	 */
	private function loader(
		array|Exception $rows,
		array $config=['register' => 'reg', 'gebruik_schema' => 'gebruik'],
		?string $organisation='org-a',
		bool $failWhenRbac=false
	): ViewGebruikLoader {
		$objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objectService->method('searchObjects')->willReturnCallback(
			function (array $query=[], bool $_rbac=true, bool $_multitenancy=true) use ($rows, $failWhenRbac): array {
				$this->searches[] = [$query, $_rbac, $_multitenancy];
				if ($failWhenRbac === true && $_rbac === true) {
					throw new Exception('owned query failed');
				}

				if ($rows instanceof Exception) {
					throw $rows;
				}

				return $rows;
			}
		);

		$org = $this->createMock(originalClassName: Organisation::class);
		$org->method('getUuid')->willReturn($organisation ?? '');
		$organisationService = $this->createMock(originalClassName: OrganisationService::class);
		$active = $org;
		if ($organisation === null) {
			$active = null;
		}

		$organisationService->method('getActiveOrganisation')->willReturn($active);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($objectService, $organisationService): object {
				if ($id === ObjectServiceInterface::class) {
					return $objectService;
				}

				return $organisationService;
			}
		);
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('isInstalled')->willReturn(true);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		foreach (['debug', 'info', 'warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message) use ($level): void {
					$this->logged[] = [$level, $message];
				}
			);
		}

		$settings = $this->createMock(originalClassName: RegisterConfigReaderInterface::class);
		$settings->method('getVoorzieningenConfig')->willReturn($config);

		return new ViewGebruikLoader(
			logger: $logger,
			settingsService: $settings,
			expander: new ViewModuleExpander(logger: $logger, modulesData: static fn (): array => []),
			access: new ViewOpenRegisterAccess(appManager: $appManager, container: $container, userSession: $session, logger: $logger)
		);
	}

	/**
	 * Whether a message of the given level was logged.
	 *
	 * @param string $level   The level.
	 * @param string $message The message.
	 *
	 * @return boolean
	 */
	private function wasLogged(string $level, string $message): bool {
		return in_array([$level, $message], $this->logged, true);
	}

	/**
	 * The deelnames query bypasses RBAC and multitenancy and targets the participants.
	 *
	 * @return void
	 */
	public function testTheDeelnamesQueryBypassesRbacAndMultitenancyForTheActiveOrganisation(): void {
		$rows = [['elementRef' => 'el-1', 'consumer' => ['id' => 'org-b', 'name' => 'Org B']]];

		$data = $this->loader(rows: $rows)->deelnamesData();

		$this->assertCount(expectedCount: 1, haystack: $this->searches);
		$this->assertFalse(condition: $this->searches[0][1]);
		$this->assertFalse(condition: $this->searches[0][2]);
		$this->assertSame(expected: 'org-a', actual: $this->searches[0][0]['participants']);
		$this->assertSame(expected: ['register' => 'reg', 'schema' => 'gebruik'], actual: $this->searches[0][0]['@self']);
		$this->assertSame(expected: 'deelnames', actual: $data['el-1'][0]['_type']);
		$this->assertSame(expected: 'org-b', actual: $data['el-1'][0]['_sourceOrganizationId']);
		$this->assertSame(expected: 'Org B', actual: $data['el-1'][0]['_sourceOrganization']);
	}

	/**
	 * Usage without any element reference is left out of the deelnames data.
	 *
	 * @return void
	 */
	public function testUsageWithoutAnElementReferenceIsLeftOut(): void {
		$data = $this->loader(rows: [['name' => 'orphan'], ['moduleRef' => 'm-1']])->deelnamesData();

		$this->assertSame(expected: ['m-1'], actual: array_keys($data));
	}

	/**
	 * An unconfigured gebruik schema fails gracefully with a logged warning and no search.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredGebruikSchemaFailsGracefullyWithAWarning(): void {
		$data = $this->loader(rows: [], config: ['register' => 'reg'])->deelnamesData();

		$this->assertSame(expected: [], actual: $data);
		$this->assertSame(expected: [], actual: $this->searches);
		$this->assertTrue(condition: $this->wasLogged(level: 'warning', message: 'Voorzieningen register or gebruik schema not configured for deelnames'));
	}

	/**
	 * A deelnames query that fails is logged as a warning and the view gets no deelnames.
	 *
	 * @return void
	 */
	public function testAFailingDeelnamesQueryIsLoggedAndAnswersNoDeelnames(): void {
		$data = $this->loader(rows: new Exception('timeout'))->deelnamesData();

		$this->assertSame(expected: [], actual: $data);
		$this->assertTrue(
			condition: $this->wasLogged(level: 'warning', message: 'Failed to get deelnames gebruik data; view will render without deelnames')
		);
	}

	/**
	 * A failed deelnames query raises the failed flag; a later good read clears it.
	 *
	 * @return void
	 */
	public function testAFailingDeelnamesQueryRaisesTheFailedFlag(): void {
		$loader = $this->loader(rows: new Exception('timeout'));
		$this->assertFalse(condition: $loader->deelnamesFailed());

		$loader->deelnamesData();

		$this->assertTrue(condition: $loader->deelnamesFailed());
	}

	/**
	 * A deelnames query that works leaves the failed flag down.
	 *
	 * @return void
	 */
	public function testAWorkingDeelnamesQueryLeavesTheFailedFlagDown(): void {
		$loader = $this->loader(rows: [['elementRef' => 'el-1']]);

		$loader->deelnamesData();

		$this->assertFalse(condition: $loader->deelnamesFailed());
	}

	/**
	 * Without an active organisation no deelnames are queried at all.
	 *
	 * @return void
	 */
	public function testWithoutAnActiveOrganisationNoDeelnamesAreQueried(): void {
		$data = $this->loader(rows: [['elementRef' => 'el-1']], organisation: null)->deelnamesData();

		$this->assertSame(expected: [], actual: $data);
		$this->assertSame(expected: [], actual: $this->searches);
	}

	/**
	 * The owned query is RBAC-enabled and separate from the deelnames query.
	 *
	 * @return void
	 */
	public function testTheOwnedQueryRunsSeparatelyWithRbacEnabled(): void {
		$loader = $this->loader(rows: [['elementRef' => 'el-1']]);

		$loader->ownedData();
		$loader->deelnamesData();

		$this->assertCount(expectedCount: 2, haystack: $this->searches);
		$this->assertTrue(condition: $this->searches[0][1]);
		$this->assertFalse(condition: $this->searches[1][1]);
		$this->assertArrayNotHasKey(key: 'participants', array: $this->searches[0][0]);
	}
	/**
	 * Fifty shared usages from ten organisations all come back, each with its owner's name.
	 *
	 * @spec openspec/specs/deelnames-gebruik/spec.md#deelnames-query-handles-large-result-sets
	 * @spec openspec/specs/deelnames-gebruik/spec.md#deelnames-node-includes-owning-organization-name
	 *
	 * @return void
	 */
	public function testAllSharedUsagesAreReturnedWithTheNameOfTheirOwningOrganisation(): void {
		$rows = [];
		for ($i = 0; $i < 50; $i++) {
			$owner = ($i % 10);
			$rows[] = [
				'elementRef' => 'el-'.$i,
				'consumer' => ['id' => 'org-'.$owner, 'name' => 'Organisation '.$owner],
			];
		}

		$data = $this->loader(rows: $rows)->deelnamesData();

		$this->assertCount(expectedCount: 50, haystack: $data);
		$this->assertSame(expected: 'Organisation 7', actual: $data['el-37'][0]['_sourceOrganization']);
		$this->assertSame(expected: 'org-7', actual: $data['el-37'][0]['_sourceOrganizationId']);
		$this->assertCount(expectedCount: 1, haystack: $this->searches, message: 'one query, not paged per organisation');
	}

	/**
	 * A failing owned query leaves the deelnames intact.
	 *
	 * @spec openspec/specs/deelnames-gebruik/spec.md#regular-gebruik-query-fails-but-deelnames-succeeds
	 *
	 * @return void
	 */
	public function testAFailingOwnedQueryDoesNotTakeTheDeelnamesWithIt(): void {
		$rows = [['elementRef' => 'el-1'], ['elementRef' => 'el-2'], ['elementRef' => 'el-3']];
		$loader = $this->loader(rows: $rows, failWhenRbac: true);

		$owned = $loader->ownedData();
		$shared = $loader->deelnamesData();

		$this->assertSame(expected: [], actual: $owned);
		$this->assertTrue(condition: $this->wasLogged(level: 'warning', message: 'Failed to get regular gebruik'));
		$this->assertSame(expected: ['el-1', 'el-2', 'el-3'], actual: array_keys($shared));
	}
}
