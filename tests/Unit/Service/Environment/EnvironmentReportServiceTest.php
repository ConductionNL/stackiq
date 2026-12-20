<?php

/**
 * EnvironmentReportService: the admin token path, the kind lookup and the app
 * list check of a version report.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\Environment\EnvironmentReportService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Paths of EnvironmentReportService the controller tests do not reach.
 */
#[CoversClass(EnvironmentReportService::class)]
class EnvironmentReportServiceTest extends TestCase {

	private const ENV = '0b9a7c3e-1f2d-4e5a-8b6c-7d8e9f0a1b2c';

	/**
	 * Values the app config holds.
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	/**
	 * The rbac flag of every find() call.
	 *
	 * @var list<bool>
	 */
	private array $rbac = [];

	/**
	 * A service whose object service answers find() with $find.
	 *
	 * @param \Closure $find Answers find(); receives nothing.
	 *
	 * @return EnvironmentReportService
	 */
	private function service(\Closure $find): EnvironmentReportService {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			function (...$args) use ($find) {
				$this->rbac[] = $args['_rbac'] ?? $args[2];
				return $find();
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$config = $this->createMock(IAppConfig::class);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->stored[$key] = $value;
				return true;
			}
		);
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->stored[$key] ?? $default)
		);

		return new EnvironmentReportService(container: $container, appConfig: $config);
	}

	/**
	 * A stored environment row.
	 *
	 * @param array<string, mixed> $row The object.
	 *
	 * @return ObjectEntityInterface
	 */
	private function row(array $row): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn($row);

		return $entity;
	}

	/**
	 * The admin path reads the environment without RBAC and issues a token
	 * that resolves back to the environment.
	 *
	 * @return void
	 */
	public function testAnAdminTokenIsIssuedWithoutRbacAndResolves(): void {
		$service = $this->service(find: fn () => $this->row(row: ['kind' => 'instance']));

		$token = $service->issueTokenAsAdmin(environment: self::ENV);

		$this->assertIsString($token);
		$this->assertSame([false], $this->rbac);
		$this->assertSame(self::ENV, $service->environmentOf(token: $token));
	}

	/**
	 * The user path reads with RBAC, and a hosted environment gets no token.
	 *
	 * @return void
	 */
	public function testAHostedEnvironmentGetsNoToken(): void {
		$service = $this->service(find: fn () => $this->row(row: ['kind' => 'hosted']));

		$this->assertNull($service->issueToken(environment: self::ENV));
		$this->assertSame([true], $this->rbac);
		$this->assertSame([], $this->stored);
	}

	/**
	 * The kind is the stored text, and null when the row is unreadable or holds no text.
	 *
	 * @return void
	 */
	public function testTheKindOfAnEnvironment(): void {
		$this->assertSame('self-hosted', $this->service(find: fn () => $this->row(row: ['kind' => 'self-hosted']))->kindOf(environment: self::ENV));
		$this->assertNull($this->service(find: fn () => $this->row(row: ['kind' => 3]))->kindOf(environment: self::ENV));
		$this->assertNull($this->service(find: fn () => null)->kindOf(environment: self::ENV));
		$this->assertNull(
			$this->service(
				find: static function () {
					throw new \RuntimeException('OpenRegister down');
				}
			)->kindOf(environment: self::ENV)
		);
	}

	/**
	 * An app entry that is not an object is refused like a malformed one.
	 *
	 * @return void
	 */
	public function testAnAppThatIsNotAnObjectIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('each app needs an id, a version');
		EnvironmentReportService::clean(nextcloudVersion: '31.0.4', apps: ['stackiq']);
	}
}
