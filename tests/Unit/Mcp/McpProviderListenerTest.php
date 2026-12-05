<?php

/**
 * Tests for McpProviderListener.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/mcp-tool-surface/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Mcp;

use OCA\OpenRegister\Mcp\RegisterMcpToolProvidersEvent;
use OCA\Stackiq\Mcp\McpProviderListener;
use OCA\Stackiq\Mcp\StackiqToolProvider;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

/**
 * Stackiq announces its tool provider on OpenRegister's registration event.
 */
class McpProviderListenerTest extends TestCase {

	/**
	 * The listener puts Stackiq's provider on the collector.
	 *
	 * @return void
	 */
	public function testTheProviderIsRegisteredOnTheEvent(): void {
		$provider = $this->createMock(originalClassName: StackiqToolProvider::class);
		$event    = new RegisterMcpToolProvidersEvent();

		(new McpProviderListener(provider: $provider))->handle($event);

		$this->assertSame(expected: [$provider], actual: $event->getProviders());
	}//end testTheProviderIsRegisteredOnTheEvent()

	/**
	 * Another event is ignored.
	 *
	 * @return void
	 */
	public function testAnotherEventIsIgnored(): void {
		$provider = $this->createMock(originalClassName: StackiqToolProvider::class);

		(new McpProviderListener(provider: $provider))->handle(new Event());

		$this->addToAssertionCount(count: 1);
	}//end testAnotherEventIsIgnored()
}//end class
