<?php

/**
 * Unit tests for the reading half of EnvironmentSummaryService
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service\Environment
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

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\Environment\EnvironmentSummaryService;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * summary() reads the four collections through OpenRegister and composes them.
 *
 * @covers \OCA\Stackiq\Service\Environment\EnvironmentSummaryService
 * @uses   \OCA\Stackiq\Service\SearchSelection
 * @uses   \OCA\Stackiq\Service\Environment\EnvironmentFreshness
 * @uses   \OCA\Stackiq\Service\Environment\EnvironmentHealthService
 */
final class EnvironmentSummaryServiceReadTest extends TestCase {

	/**
	 * Build the service over an object service answering per schema slug.
	 *
	 * @param array<string, mixed> $bySchema  The answer per schema slug.
	 * @param list<string>         $requested Receives each schema slug asked for.
	 *
	 * @return EnvironmentSummaryService The service.
	 */
	private function service(array $bySchema, array &$requested): EnvironmentSummaryService {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjectsBySlug')->willReturnCallback(
			static function (string $registerSlug, string $schemaSlug) use ($bySchema, &$requested) {
				$requested[] = $registerSlug . '/' . $schemaSlug;

				return $bySchema[$schemaSlug] ?? [];
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectServiceInterface::class)->willReturn($objects);

		return new EnvironmentSummaryService($container);
	}//end service()

	/**
	 * Only active hosted environments get their availability days read; entity rows and plain arrays both count.
	 *
	 * @return void
	 */
	public function testSummaryReadsDaysOnlyForActiveHostedEnvironments(): void {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn(['kind' => 'production', 'status' => 'active']);
		$entity->method('getUuid')->willReturn('env-1');

		$requested = [];
		$service   = $this->service(
			[
				'clientEnvironment' => ['results' => [$entity, ['id' => 'env-2', 'kind' => 'self-hosted'], ['id' => 'env-3', 'kind' => 'test', 'status' => 'retired'], 'noise']],
			],
			$requested
		);

		$summary = $service->summary(new DateTimeImmutable('2026-12-18T12:00:00Z'));

		self::assertSame(
			[
				'stackiq/clientEnvironment',
				'stackiq/availabilityDay',
				'stackiq/maintenanceWindow',
				'stackiq/environmentEvent',
			],
			$requested
		);
		self::assertSame(2, $summary['environments']['total']);
		self::assertArrayHasKey('uptime30d', $summary);
		self::assertArrayHasKey('upcomingWindows', $summary);
	}//end testSummaryReadsDaysOnlyForActiveHostedEnvironments()

	/**
	 * A count answer instead of rows reads as no rows.
	 *
	 * @return void
	 */
	public function testSummaryTreatsANonArrayAnswerAsEmpty(): void {
		$requested = [];
		$service   = $this->service(['clientEnvironment' => 5], $requested);

		$summary = $service->summary(new DateTimeImmutable('2026-12-18T12:00:00Z'));

		self::assertSame(0, $summary['environments']['total']);
		self::assertSame(['stackiq/clientEnvironment', 'stackiq/maintenanceWindow', 'stackiq/environmentEvent'], $requested);
	}//end testSummaryTreatsANonArrayAnswerAsEmpty()
}//end class
