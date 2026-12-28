<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\EventListener;

use OCA\Stackiq\EventListener\CatalogueListenerRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The registrar wires every listener class to an existing event class.
 */
#[CoversClass(\OCA\Stackiq\EventListener\CatalogueListenerRegistrar::class)]
final class CatalogueListenerRegistrarTest extends TestCase {

	/**
	 * Every registration names an event and a listener class that exist, with no duplicate pair.
	 *
	 * @return void
	 */
	public function testEveryRegistrationNamesExistingClasses(): void {
		$pairs = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$pairs, $context): IRegistrationContext {
				$pairs[] = [$event, $listener];
				return $context;
			}
		);

		(new CatalogueListenerRegistrar())->register($context);

		self::assertCount(18, $pairs);
		self::assertCount(18, array_unique(array_map(static fn (array $p): string => $p[0].'|'.$p[1], $pairs)));
		foreach ($pairs as [$event, $listener]) {
			self::assertTrue(class_exists($event) || interface_exists($event), $event);
			self::assertTrue(class_exists($listener), $listener);
		}
	}//end testEveryRegistrationNamesExistingClasses()
}//end class
