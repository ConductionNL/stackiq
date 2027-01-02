<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

/**
 * The actor a merge dry run is audited under.
 *
 * @spec openspec/specs/organisation-merge/spec.md#scenario-dry-run-writes-an-audit-entry-without-a-completion-count
 */

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\MergeActor;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(\OCA\Stackiq\Service\MergeActor::class)]
class MergeActorTest extends TestCase {

	public function testTheSignedInUserIsTheActor(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin1');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$this->assertSame('admin1', (new MergeActor($this->containerReturning($session)))->uid());
	}

	public function testNoUserNoSessionOrNoContainerBindingGivesNull(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$this->assertNull((new MergeActor($this->containerReturning($session)))->uid());
		$this->assertNull((new MergeActor($this->containerReturning(new \stdClass())))->uid());

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('not bound'));
		$this->assertNull((new MergeActor($container))->uid());
	}

	private function containerReturning(object $bound): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(IUserSession::class)->willReturn($bound);
		return $container;
	}
}
