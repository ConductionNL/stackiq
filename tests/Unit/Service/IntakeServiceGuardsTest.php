<?php

/**
 * IntakeService::submit(): what an anonymous registration is refused for
 * before anything is stored, and what happens when storing fails.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/open-data-publishing/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\IntakeService;
use OCA\Stackiq\Service\ObjectTypeTarget;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Refusals and failures of the anonymous intake.
 */
#[CoversClass(IntakeService::class)]
#[UsesClass(ObjectTypeTarget::class)]
final class IntakeServiceGuardsTest extends TestCase {

	/**
	 * Logged warnings and errors as [level, message].
	 *
	 * @var list<array{0: string, 1: string}>
	 */
	private array $logged = [];

	/**
	 * Build the service.
	 *
	 * @param ObjectServiceInterface|null $objects    The object service, null when the container has none.
	 * @param bool                        $configured Whether the intake register and schema are configured.
	 *
	 * @return IntakeService
	 */
	private function service(?ObjectServiceInterface $objects, bool $configured = true): IntakeService {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($objects): object {
				if ($objects === null) {
					throw new \RuntimeException('OpenRegister is not enabled');
				}

				return $objects;
			}
		);

		$locator = $this->createMock(ObjectTypeLocatorInterface::class);
		$locator->method('getRegisterIdForObjectType')->willReturn($configured === true ? 3 : null);
		$locator->method('getSchemaIdForObjectType')->willReturn(8);

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message) use ($level): void {
					$this->logged[] = [$level, $message];
				}
			);
		}

		return new IntakeService($container, $locator, $logger);
	}

	/**
	 * The refusal for a reason.
	 *
	 * @param string $reason The reason.
	 *
	 * @return array<string, mixed>
	 */
	private static function refused(string $reason): array {
		return ['ok' => false, 'reason' => $reason, 'uuid' => null, 'status' => null];
	}

	/**
	 * An empty payload and one with too many fields are refused unseen.
	 *
	 * @return void
	 */
	public function testEmptyAndOversizedPayloadsAreRefused(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('saveObject');
		$service = $this->service($objects);

		$tooMany = ['name' => 'Gemeente Zuidwaard'];
		for ($i = 0; $i < IntakeService::MAX_FIELDS; $i++) {
			$tooMany['field' . $i] = 'x';
		}

		$this->assertSame(self::refused('empty payload'), $service->submit([]));
		$this->assertSame(self::refused('too many fields'), $service->submit($tooMany));
		$this->assertNull($service->validate(array_slice($tooMany, 0, IntakeService::MAX_FIELDS, true)));
	}

	/**
	 * Without the intake register or schema nothing is stored.
	 *
	 * @return void
	 */
	public function testWithoutAConfiguredTargetNothingIsStored(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('saveObject');

		$this->assertSame(
			self::refused('intake register/schema not configured'),
			$this->service($objects, configured: false)->submit(['name' => 'Gemeente Zuidwaard'])
		);
	}

	/**
	 * Without OpenRegister the registration is refused and the cause logged.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheRegistrationIsRefused(): void {
		$this->assertSame(self::refused('ObjectService unavailable'), $this->service(null)->submit(['name' => 'Gemeente Zuidwaard']));
		$this->assertSame([['error', 'IntakeService: ObjectService unavailable']], $this->logged);
	}

	/**
	 * A failing duplicate check lets the registration through; a failing save
	 * refuses it and is logged.
	 *
	 * @return void
	 */
	public function testAFailingDuplicateCheckAllowsAndAFailingSaveRefuses(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjects')->willThrowException(new \RuntimeException('index offline'));
		$objects->expects($this->once())->method('saveObject')->willThrowException(new \RuntimeException('disk full'));

		$result = $this->service($objects)->submit(['name' => 'Gemeente Zuidwaard', 'kvkNumber' => '12345678']);

		$this->assertSame(self::refused('could not store registration'), $result);
		$this->assertContains(['warning', 'IntakeService: duplicate check failed (allowing)'], $this->logged);
		$this->assertSame(['error', 'IntakeService: submit failed'], $this->logged[array_key_last($this->logged)]);
	}
}
