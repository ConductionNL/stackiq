<?php

/**
 * Unit tests for the outermost failure handling of SettingsService's
 * cleanup, object counts and object statistics endpoints.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/settings-service/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCA\Stackiq\Service\Settings\EmailSettings;
use OCA\Stackiq\Service\Settings\RoleGroupSettings;
use OCA\Stackiq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\AbstractLogger;
use RuntimeException;

/**
 * A failure that escapes the inner handlers (here: a logger that cannot
 * write) is still answered as a structured failure, never thrown.
 */
#[CoversClass(\OCA\Stackiq\Service\SettingsService::class)]
#[UsesClass(\OCA\Stackiq\Service\Settings\SettingsObjectCounts::class)]
final class SettingsServiceOuterFailureTest extends TestCase {

	/**
	 * Every line the logger accepted, as [level, message].
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $logged = [];

	/**
	 * The service over a logger that throws on every line of the given
	 * levels, except lines whose message starts with one of $accepted.
	 *
	 * @param list<string> $failingLevels The levels that throw.
	 * @param list<string> $accepted      Message prefixes that are still written.
	 *
	 * @return SettingsService
	 */
	private function service(array $failingLevels, array $accepted): SettingsService {
		$logged = &$this->logged;
		$logger = new class($logged, $failingLevels, $accepted) extends AbstractLogger {
			/**
			 * Build the logger.
			 *
			 * @param array $logged        The shared log.
			 * @param array $failingLevels The levels that throw.
			 * @param array $accepted      Message prefixes still written.
			 */
			public function __construct(private array &$logged, private array $failingLevels, private array $accepted) {
			}

			/**
			 * Record a line, or fail.
			 *
			 * @param mixed              $level   The level.
			 * @param string|\Stringable $message The message.
			 * @param array              $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|\Stringable $message, array $context=[]): void {
				foreach ($this->accepted as $prefix) {
					if (str_starts_with((string) $message, $prefix) === true) {
						$this->logged[] = [(string) $level, (string) $message];
						return;
					}
				}

				if (in_array((string) $level, $this->failingLevels, true) === true) {
					throw new RuntimeException('log down');
				}

				$this->logged[] = [(string) $level, (string) $message];
			}
		};

		$catalogue = $this->createMock(CatalogueLocator::class);
		$catalogue->method('getObjectService')->willReturn(null);
		$catalogue->method('getVoorzieningenConfig')->willReturn([]);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no archimate'));

		return new SettingsService(
			catalogue: $catalogue,
			config: $this->createMock(IAppConfig::class),
			request: $this->createMock(IRequest::class),
			roleGroupSettings: $this->createMock(RoleGroupSettings::class),
			container: $container,
			appManager: $this->createMock(IAppManager::class),
			logger: $logger,
			groupManager: $this->createMock(IGroupManager::class),
			l10n: $this->createMock(IL10N::class),
			emailSettings: $this->createMock(EmailSettings::class)
		);
	}//end service()

	/**
	 * A cleanup that fails outside the per-key deletes is reported as failed.
	 *
	 * @return void
	 */
	public function testACleanupThatCannotFinishIsReportedAsFailed(): void {
		$result = $this->service(failingLevels: ['info'], accepted: [])->cleanupOldConfiguration();

		$this->assertFalse($result['success']);
		$this->assertCount(60, $result['cleaned']);
		$this->assertSame(['Cleanup failed: log down'], $result['errors']);
		$this->assertSame([['error', 'Old configuration cleanup failed']], $this->logged);
	}//end testACleanupThatCannotFinishIsReportedAsFailed()

	/**
	 * Object counts that fail past the per-register handlers answer a failure.
	 *
	 * @return void
	 */
	public function testObjectCountsThatFailAnswerAFailure(): void {
		$result = $this->service(failingLevels: ['error'], accepted: ['Failed to get object counts'])->getObjectsCounts();

		$this->assertSame(['success' => false, 'message' => 'Failed to get object counts: log down'], $result);
		$this->assertContains(['error', 'Failed to get object counts'], $this->logged);
	}//end testObjectCountsThatFailAnswerAFailure()

	/**
	 * Object statistics that fail past the per-register handlers answer a failure.
	 *
	 * @return void
	 */
	public function testObjectStatisticsThatFailAnswerAFailure(): void {
		$result = $this->service(failingLevels: ['error'], accepted: ['Failed to get object statistics'])->getObjectsStatistics();

		$this->assertSame(['success' => false, 'message' => 'Failed to get object statistics: log down'], $result);
		$this->assertContains(['error', 'Failed to get object statistics'], $this->logged);
	}//end testObjectStatisticsThatFailAnswerAFailure()
}//end class
