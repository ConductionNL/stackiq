<?php

/**
 * Tests for which decision apps the listener registrar wires to the decision-concluded listener.
 *
 * The call that fails here does not fail on a healthy disk, so the test
 * reaches the branch through the namespaced function shadows
 * (tests/Unit/Support/function-shadows.php).
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\EventListener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\EventListener;

use OCA\Stackiq\EventListener\DecisionConcludedListener;
use OCA\Stackiq\EventListener\ListenerRegistrar;
use OCA\Stackiq\Kernel\Contracts\ContractApprovalServiceInterface;
use OCA\Stackiq\Tests\Unit\Support\FunctionShadow;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use OCA\Stackiq\EventListener\CatalogueListenerRegistrar;
use OCA\Stackiq\EventListener\EnvironmentListenerRegistrar;
use OCA\Stackiq\EventListener\ObjectGuardRegistrar;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Stackiq\EventListener\ListenerRegistrar::class)]
#[CoversClass(\ListenerRegistrar::class)]
#[UsesClass(\CatalogueListenerRegistrar::class)]
#[UsesClass(\EnvironmentListenerRegistrar::class)]
#[UsesClass(\ObjectGuardRegistrar::class)]
final class ListenerRegistrarDecisionEventsTest extends TestCase {

	/**
	 * Drop the overrides.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * The events the registrar wires to the decision-concluded listener.
	 *
	 * @return array<int, string>
	 */
	private function decisionEvents(): array {
		$listeners = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$listeners): void {
				$listeners[] = [$event, $listener];
			}
		);

		(new ListenerRegistrar())->register($context);

		return array_values(
			array_map(
				static fn (array $pair): string => $pair[0],
				array_filter($listeners, static fn (array $pair): bool => $pair[1] === DecisionConcludedListener::class)
			)
		);
	}//end decisionEvents()

	/**
	 * Only a decision app that is installed gets the listener; an absent one is skipped.
	 *
	 * @return void
	 */
	public function testOnlyAnInstalledDecisionAppsEventIsListenedTo(): void {
		[$decidiq, $decidesk] = ContractApprovalServiceInterface::DECISION_CONCLUDED_EVENTS;
		FunctionShadow::override(
			'class_exists',
			static fn (array $args, callable $real): bool => match ($args[0]) {
				$decidiq => true,
				$decidesk => false,
				default => $real(...$args),
			}
		);

		self::assertSame([$decidiq], $this->decisionEvents());
	}//end testOnlyAnInstalledDecisionAppsEventIsListenedTo()

	/**
	 * Without either decision app nothing is wired to the decision-concluded listener.
	 *
	 * @return void
	 */
	public function testWithoutADecisionAppNothingIsListenedTo(): void {
		FunctionShadow::override(
			'class_exists',
			static fn (array $args, callable $real): bool => in_array($args[0], ContractApprovalServiceInterface::DECISION_CONCLUDED_EVENTS, true) ? false : $real(...$args)
		);

		self::assertSame([], $this->decisionEvents());
	}//end testWithoutADecisionAppNothingIsListenedTo()
}//end class
