<?php

/**
 * Tests for copying an application's publication fields onto its versions.
 *
 * Covers the mirror rule (ModuleVersionMirror), the paging state of a copy run
 * (ModuleVersionCopyRun) and the writer (ModuleVersionMirrorWriter).
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\ModuleVersionCopyRun;
use OCA\Stackiq\Service\ModuleVersionMirror;
use OCA\Stackiq\Service\ModuleVersionMirrorWriter;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * ModuleVersionMirror, ModuleVersionCopyRun and ModuleVersionMirrorWriter.
 */
class ModuleVersionMirrorWriterTest extends TestCase {

	/**
	 * A version object as OpenRegister returns it.
	 *
	 * @param array<string, mixed> $data The object data
	 *
	 * @return ObjectEntityInterface
	 */
	private function version(array $data): ObjectEntityInterface {
		$version = $this->createMock(ObjectEntityInterface::class);
		$version->method('getObject')->willReturn($data);
		$version->method('getUuid')->willReturn('version-1');
		$version->method('getRegister')->willReturn('5');
		$version->method('getSchema')->willReturn('9');

		return $version;
	}//end version()

	/**
	 * A writer whose locator places "module" in register 5, schema 8.
	 *
	 * @param LoggerInterface|null $logger The logger, or a dummy
	 *
	 * @return ModuleVersionMirrorWriter
	 */
	private function writer(?LoggerInterface $logger = null): ModuleVersionMirrorWriter {
		$locator = $this->createMock(ObjectTypeLocatorInterface::class);
		$locator->method('getRegisterIdForObjectType')->willReturn(5);
		$locator->method('getSchemaIdForObjectType')->willReturn(8);

		return new ModuleVersionMirrorWriter(settingsService: $locator, logger: ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end writer()

	/**
	 * Only a non-empty string is text; a reference is a string, or the id or uuid of an object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
	 */
	public function testTextAndReferenceOf(): void {
		$mirror = new ModuleVersionMirror();

		$this->assertSame('x', $mirror->text(value: 'x'));
		$this->assertNull($mirror->text(value: ''));
		$this->assertNull($mirror->text(value: 5));
		$this->assertSame('m-1', $mirror->referenceOf(value: 'm-1'));
		$this->assertSame('m-2', $mirror->referenceOf(value: ['id' => 'm-2', 'uuid' => 'u']));
		$this->assertSame('u-3', $mirror->referenceOf(value: ['uuid' => 'u-3']));
		$this->assertNull($mirror->referenceOf(value: ['name' => 'no id']));
		$this->assertSame(
			['modulePublicationDate' => '2026-01-01', 'moduleRegisteredBy' => null],
			$mirror->mirrorOf(module: ['publicationDate' => '2026-01-01', 'registeredBy' => ''])
		);
	}//end testTextAndReferenceOf()

	/**
	 * A version is public only from its application's publication date on; a registering supplier alone does not make it public.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
	 */
	public function testIsPublicNowFollowsOnlyThePublicationDate(): void {
		$mirror = new ModuleVersionMirror();

		$this->assertTrue($mirror->isPublicNow(mirror: ['modulePublicationDate' => '2020-01-01T00:00:00+00:00']));
		$this->assertFalse($mirror->isPublicNow(mirror: ['modulePublicationDate' => '2999-01-01T00:00:00+00:00']), 'a future date is not public yet');
		$this->assertFalse($mirror->isPublicNow(mirror: ['modulePublicationDate' => '']));
		$this->assertFalse($mirror->isPublicNow(mirror: ['modulePublicationDate' => 'not a date']));
		$this->assertFalse($mirror->isPublicNow(mirror: ['moduleRegisteredBy' => 'org-1']));
	}//end testIsPublicNowFollowsOnlyThePublicationDate()

	/**
	 * A copy run pages from its offset and adds up written and failed counts.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
	 */
	public function testCopyRunPagesAndTotals(): void {
		$run = new ModuleVersionCopyRun(versionQuery: ['module' => 'm-1', '_limit' => 50], mirror: ['moduleRegisteredBy' => null]);

		$this->assertSame(['module' => 'm-1', '_limit' => 50, '_offset' => 0], $run->pageQuery());
		$run->offset = 50;
		$run->addPage(['written' => 3, 'failed' => 1]);
		$run->addPage(['written' => 2, 'failed' => 0]);

		$this->assertSame(['module' => 'm-1', '_limit' => 50, '_offset' => 50], $run->pageQuery());
		$this->assertSame(['written' => 5, 'failed' => 1], $run->result);
	}//end testCopyRunPagesAndTotals()

	/**
	 * A version that already carries the mirror is not written again.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
	 */
	public function testAnUnchangedMirrorIsNotWritten(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('saveObject');

		$written = $this->writer()->write(
			objects: $objects,
			version: $this->version(['modulePublicationDate' => '2026-01-01', 'moduleRegisteredBy' => null]),
			mirror: ['modulePublicationDate' => '2026-01-01', 'moduleRegisteredBy' => null]
		);

		$this->assertFalse($written);
	}//end testAnUnchangedMirrorIsNotWritten()

	/**
	 * A changed mirror is merged into the version and saved over it as the system, without validation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
	 */
	public function testAChangedMirrorIsSavedOverTheVersion(): void {
		$saved = [];
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options, bool $_rbac, bool $_multitenancy) use (&$saved): ObjectEntityInterface {
				$saved[] = [$object, $options, $_rbac, $_multitenancy];
				return $this->createMock(ObjectEntityInterface::class);
			}
		);

		$written = $this->writer()->write(
			objects: $objects,
			version: $this->version(['version' => '1.0', 'modulePublicationDate' => null]),
			mirror: ['modulePublicationDate' => '2026-01-01', 'moduleRegisteredBy' => 'org-1']
		);

		$this->assertTrue($written);
		$this->assertCount(1, $saved);
		[$object, $options, $rbac, $multitenancy] = $saved[0];
		$this->assertSame(['version' => '1.0', 'modulePublicationDate' => '2026-01-01', 'moduleRegisteredBy' => 'org-1'], $object);
		$this->assertSame('version-1', $options->uuid);
		$this->assertSame('5', $options->target->register);
		$this->assertSame('9', $options->target->schema);
		$this->assertFalse($options->policy->validation);
		$this->assertFalse($rbac);
		$this->assertFalse($multitenancy);
	}//end testAChangedMirrorIsSavedOverTheVersion()

	/**
	 * A failed write that would depublish a public version logs critical; any other failure logs an error.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
	 */
	public function testAFailedWriteLogsCriticalOnlyWhenItWouldDepublish(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('saveObject')->willThrowException(new RuntimeException('database gone'));

		$depublishing = $this->createMock(LoggerInterface::class);
		$depublishing->expects($this->once())->method('critical')->with(
			$this->stringContains('the version stays public'),
			['uuid' => 'version-1', 'error' => 'database gone']
		);
		$depublishing->expects($this->never())->method('error');
		$this->assertNull(
			$this->writer(logger: $depublishing)->write(
				objects: $objects,
				version: $this->version(['modulePublicationDate' => '2020-01-01']),
				mirror: ['modulePublicationDate' => null, 'moduleRegisteredBy' => null]
			)
		);

		$publishing = $this->createMock(LoggerInterface::class);
		$publishing->expects($this->never())->method('critical');
		$publishing->expects($this->once())->method('error')->with($this->stringContains('could not copy the publication'));
		$this->assertNull(
			$this->writer(logger: $publishing)->write(
				objects: $objects,
				version: $this->version(['modulePublicationDate' => null]),
				mirror: ['modulePublicationDate' => '2020-01-01', 'moduleRegisteredBy' => null]
			)
		);
	}//end testAFailedWriteLogsCriticalOnlyWhenItWouldDepublish()

	/**
	 * Following the module reads it as the system from the module schema and copies its fields.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
	 */
	public function testFollowModuleCopiesTheApplicationsFields(): void {
		$module = $this->createMock(ObjectEntityInterface::class);
		$module->method('getObject')->willReturn(['publicationDate' => '2026-02-01', 'registeredBy' => 'org-7']);

		$found = [];
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			static function (int|string $id, ?ObjectFindOptions $options, bool $_rbac, bool $_multitenancy) use (&$found, $module): ?ObjectEntityInterface {
				$found[] = [$id, $options->register, $options->schema, $_rbac, $_multitenancy];
				return $module;
			}
		);
		$saved = [];
		$objects->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): ObjectEntityInterface {
				$saved[] = $object;
				return $this->createMock(ObjectEntityInterface::class);
			}
		);

		$count = $this->writer()->followModule(objects: $objects, version: $this->version(['module' => ['id' => 'm-1']]));

		$this->assertSame(1, $count);
		$this->assertSame([['m-1', 5, 8, false, false]], $found);
		$this->assertSame('2026-02-01', $saved[0]['modulePublicationDate']);
		$this->assertSame('org-7', $saved[0]['moduleRegisteredBy']);
	}//end testFollowModuleCopiesTheApplicationsFields()

	/**
	 * Without a module reference nothing is read; an unreadable module clears the mirror, and a version without one is left alone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
	 */
	public function testFollowModuleWithoutOrWithAnUnreadableModule(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->exactly(2))->method('find')->willThrowException(new RuntimeException('gone'));
		$saved = [];
		$objects->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): ObjectEntityInterface {
				$saved[] = $object;
				return $this->createMock(ObjectEntityInterface::class);
			}
		);
		$writer = $this->writer();

		$this->assertSame(0, $writer->followModule(objects: $objects, version: $this->version([])));
		$this->assertSame(
			1,
			$writer->followModule(objects: $objects, version: $this->version(['module' => 'm-1', 'modulePublicationDate' => '2026-01-01']))
		);
		$this->assertNull($saved[0]['modulePublicationDate'], 'an unreadable application leaves the version unpublished');
		$this->assertSame(
			0,
			$writer->followModule(objects: $objects, version: $this->version(['module' => 'm-1'])),
			'nothing changes when the version already has no mirror'
		);
	}//end testFollowModuleWithoutOrWithAnUnreadableModule()
}//end class
