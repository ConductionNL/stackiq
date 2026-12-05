<?php

/**
 * Hands this app's MCP tool provider to OpenRegister when it collects providers.
 *
 * @category Listener
 * @package  OCA\Stackiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Stackiq\Listener;

use OCA\Stackiq\Mcp\StackiqToolProvider;
use OCA\OpenRegister\Mcp\RegisterMcpToolProvidersEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * Registers StackiqToolProvider on OpenRegister's RegisterMcpToolProvidersEvent.
 *
 * OpenRegister dispatches the event once, when the tool catalogue is first
 * read, so the provider is only built then. Without OpenRegister the event
 * never fires and this listener does nothing.
 *
 * @implements IEventListener<Event>
 */
class McpToolProvidersListener implements IEventListener {
	/**
	 * Constructor.
	 *
	 * @param StackiqToolProvider $provider This app's tool provider.
	 */
	public function __construct(
		private readonly StackiqToolProvider $provider,
	) {
	}//end __construct()

	/**
	 * Register the provider on the event.
	 *
	 * @param Event $event The event to handle.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mcp-tool-surface/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof RegisterMcpToolProvidersEvent === false) {
			return;
		}

		$event->registerProvider($this->provider);
	}//end handle()
}//end class
