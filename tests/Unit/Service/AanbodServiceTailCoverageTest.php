<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\AanbodService;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The query filters and the unconfigured lookup of AanbodService.
 */
#[CoversClass(\OCA\Stackiq\Service\AanbodService::class)]
final class AanbodServiceTailCoverageTest extends TestCase {
	/** @var LoggerInterface&MockObject */
	private LoggerInterface&MockObject $logger;

	/**
	 * The service over the given voorzieningen configuration.
	 *
	 * @param array<string, mixed> $config The voorzieningen configuration.
	 *
	 * @return AanbodService
	 */
	private function service(array $config): AanbodService {
		$this->logger = $this->createMock(LoggerInterface::class);
		$settings     = $this->createMock(RegisterConfigReaderInterface::class);
		$settings->method('getVoorzieningenConfig')->willReturn($config);

		return new AanbodService(
			config: $this->createMock(IAppConfig::class),
			appManager: $this->createMock(IAppManager::class),
			container: $this->createMock(ContainerInterface::class),
			logger: $this->logger,
			settingsService: $settings,
			userSession: $this->createMock(IUserSession::class)
		);
	}//end service()

	/**
	 * Offset and page options are carried into the query as integers; non-numeric ones are dropped.
	 *
	 * @return void
	 */
	public function testOffsetAndPageAreAddedAsIntegers(): void {
		$service = $this->service(config: []);
		$filters = new \ReflectionMethod($service, 'addQueryFilters');

		self::assertSame(
			['x' => 1, '_offset' => 20, '_page' => 3],
			$filters->invoke($service, ['x' => 1], ['offset' => '20', '_page' => '3'])
		);
		self::assertSame(
			['_offset' => 5],
			$filters->invoke($service, [], ['_offset' => 5, '_page' => 'two'])
		);
	}//end testOffsetAndPageAreAddedAsIntegers()

	/**
	 * The unprefixed limit option is accepted as an integer, the prefixed one wins.
	 *
	 * @return void
	 */
	public function testLimitAcceptsBothSpellings(): void {
		$service = $this->service(config: []);
		$filters = new \ReflectionMethod($service, 'addQueryFilters');

		self::assertSame(['_limit' => 7], $filters->invoke($service, [], ['limit' => '7']));
		self::assertSame(['_limit' => 9], $filters->invoke($service, [], ['_limit' => 9, 'limit' => 7]));
	}//end testLimitAcceptsBothSpellings()

	/**
	 * Without a register the aanbod object is not looked up and the gap is logged.
	 *
	 * @return void
	 */
	public function testNoRegisterFindsNoAanbodObject(): void {
		$service = $this->service(config: ['register' => null]);
		$this->logger->expects(self::once())->method('warning')->with('Cannot find aanbod object: no register configured');
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects(self::never())->method(self::anything());

		$find = new \ReflectionMethod($service, 'findAanbodObject');

		self::assertNull($find->invoke($service, $objects, 'aanbod-1'));
	}//end testNoRegisterFindsNoAanbodObject()
}//end class
