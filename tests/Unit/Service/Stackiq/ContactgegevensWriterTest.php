<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Stackiq;

use OCA\Stackiq\Service\Stackiq\ContactgegevensWriter;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * Unit tests for the role mapping, email lookup, object service and failure
 * handling of ContactgegevensWriter.
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
class ContactgegevensWriterTest extends TestCase {

	private function writer(array $installedApps = ['openregister']): ContactgegevensWriter {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn($installedApps);

		return new ContactgegevensWriter(
			_container: $this->createMock(ContainerInterface::class),
			_appManager: $appManager,
			_logger: $this->createMock(LoggerInterface::class),
		);
	}

	private function call(ContactgegevensWriter $writer, string $method, array $args): mixed {
		$ref = new ReflectionMethod($writer, $method);
		$ref->setAccessible(true);
		return $ref->invokeArgs($writer, $args);
	}

	public function testFirstContactGetsEveryRole(): void {
		$roles = $this->call($this->writer(), 'mapRoleToRoles', ['viewer', true]);
		$this->assertContains('Functioneel-beheerder', $roles);
		$this->assertContains('maintainer', $roles);
		$this->assertCount(6, $roles);
	}

	public function testKnownFunctionMapsToItsRoles(): void {
		$this->assertSame(
			['Functioneel-beheerder', 'Gebruik-beheerder'],
			$this->call($this->writer(), 'mapRoleToRoles', ['  Senior Manager ', false])
		);
		$this->assertSame(
			['VNG-raadpleger'],
			$this->call($this->writer(), 'mapRoleToRoles', ['VNG contact', false])
		);
	}

	public function testUnknownFunctionGetsTheReaderRole(): void {
		$this->assertSame(
			['Gebruik-raadpleger'],
			$this->call($this->writer(), 'mapRoleToRoles', ['astronaut', false])
		);
	}

	public function testEmailPrefersEmailThenFallsBackToEmailadres(): void {
		$w = $this->writer();
		$this->assertSame('a@x.nl', $this->call($w, 'contactEmail', [['email' => 'a@x.nl', 'e-mailadres' => 'b@x.nl']]));
		$this->assertSame('b@x.nl', $this->call($w, 'contactEmail', [['e-mailadres' => 'b@x.nl']]));
		$this->assertSame('', $this->call($w, 'contactEmail', [[]]));
	}

	public function testPersonFieldsCarryTitleAndDefaults(): void {
		$fields = $this->call($this->writer(), 'contactPersonFields', [['voornaam' => 'Jan', 'achternaam' => 'Berg', 'email' => 'j@x.nl']]);
		$this->assertSame('Jan Berg', $fields['title']);
		$this->assertSame('', $fields['tussenvoegsel']);
		$this->assertSame('', $fields['telefoon']);
		$this->assertSame('j@x.nl', $fields['email']);
	}

	public function testObjectServiceRefusesWhenOpenRegisterIsMissing(): void {
		$this->expectException(RuntimeException::class);
		$this->writer(installedApps: ['files'])->objectService();
	}
}
