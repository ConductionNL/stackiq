<?php

/**
 * Tests for SbomImportService::userCanReadModule(), the module access check
 * the SBOM upload controller uses: the module must resolve for the acting
 * user under RBAC and multitenancy, and an unconfigured app refuses.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/sbom-import/spec.md#requirement-uploaded-sbom-files-are-bounded-in-size-and-json-only
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Stackiq\Service\ProgressTracker;
use OCA\Stackiq\Service\SbomImportService;
use OCA\Stackiq\Service\SbomObjectStore;
use OCA\Stackiq\Service\SbomParserService;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins the module access check of the SBOM import.
 *
 * @covers \OCA\Stackiq\Service\SbomImportService
 */
#[UsesClass(SbomObjectStore::class)]
final class SbomImportModuleAccessTest extends TestCase {

	/**
	 * Every find() call as [id, options, rbac, multitenancy].
	 *
	 * @var array<int, array{0: string, 1: ObjectFindOptions, 2: bool, 3: bool}>
	 */
	private array $finds = [];

	/**
	 * Build the service.
	 *
	 * @param array<string, mixed>             $config         The voorzieningen config.
	 * @param int|null                         $moduleSchemaId The module schema id.
	 * @param ObjectEntityInterface|null|false $found          What find() returns; false for no object service.
	 *
	 * @return SbomImportService
	 */
	private function service(array $config, ?int $moduleSchemaId, ObjectEntityInterface|null|false $found): SbomImportService {
		$container = $this->createMock(ContainerInterface::class);
		if ($found === false) {
			$container->method('get')->willThrowException(new \RuntimeException('OpenRegister disabled'));
		} else {
			$objectService = $this->createMock(ObjectServiceInterface::class);
			$objectService->method('find')->willReturnCallback(
				function (string $id, ObjectFindOptions $options, bool $_rbac, bool $_multitenancy) use ($found) {
					$this->finds[] = [$id, $options, $_rbac, $_multitenancy];
					return $found;
				}
			);
			$container->method('get')->with(ObjectServiceInterface::class)->willReturn($objectService);
		}

		$settings = $this->createMock(RegisterConfigReaderInterface::class);
		$settings->method('getVoorzieningenConfig')->willReturn($config);
		$settings->method('getSchemaIdForObjectType')->with('module')->willReturn($moduleSchemaId);

		return new SbomImportService(
			$container,
			$settings,
			new SbomParserService(),
			$this->createMock(ProgressTracker::class),
			$this->createMock(LoggerInterface::class),
		);
	}//end service()

	/**
	 * A module that resolves for the acting user may be read, looked up with
	 * RBAC and multitenancy on in the configured register and module schema.
	 *
	 * @return void
	 */
	public function testAModuleThatResolvesUnderRbacMayBeRead(): void {
		$module = $this->createMock(ObjectEntityInterface::class);

		$this->assertTrue($this->service(['register' => '26'], 31, $module)->userCanReadModule('m-1'));

		$this->assertCount(1, $this->finds);
		[$id, $options, $rbac, $multitenancy] = $this->finds[0];
		$this->assertSame('m-1', $id);
		$this->assertSame(26, $options->register);
		$this->assertSame(31, $options->schema);
		$this->assertTrue($rbac);
		$this->assertTrue($multitenancy);
	}//end testAModuleThatResolvesUnderRbacMayBeRead()

	/**
	 * A module the acting user cannot see may not be read.
	 *
	 * @return void
	 */
	public function testAModuleThatDoesNotResolveMayNotBeRead(): void {
		$this->assertFalse($this->service(['register' => '26'], 31, null)->userCanReadModule('m-1'));
	}//end testAModuleThatDoesNotResolveMayNotBeRead()

	/**
	 * Without OpenRegister, a register or a module schema the check refuses
	 * without looking anything up.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredAppRefuses(): void {
		$module = $this->createMock(ObjectEntityInterface::class);

		$this->assertFalse($this->service(['register' => '26'], 31, false)->userCanReadModule('m-1'));
		$this->assertFalse($this->service([], 31, $module)->userCanReadModule('m-1'));
		$this->assertFalse($this->service(['register' => '26'], null, $module)->userCanReadModule('m-1'));
		$this->assertSame([], $this->finds);
	}//end testAnUnconfiguredAppRefuses()
}//end class
