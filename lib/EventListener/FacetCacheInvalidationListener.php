<?php

/**
 * Clears the cached facet counts when a catalogue object changes
 *
 * @category  EventListener
 * @package   OCA\Stackiq\EventListener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-results-are-cached
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\EventListener;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Stackiq\Service\FacetService;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\ICacheFactory;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Drops every cached facet response once an object in the voorzieningen register is created,
 * updated or deleted, so the next facet request recomputes the counts from the changed modules,
 * services and their GEMMA links instead of serving them for up to 30 minutes.
 *
 * The cache key carries the filters, the search and the caller's RBAC context, so no single
 * key can be named for a change: the whole prefix is cleared. Clearing is a cache call only,
 * no outbound I/O and no write, so it runs inline.
 *
 * @category EventListener
 * @package  OCA\Stackiq\EventListener
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-results-are-cached
 */
class FacetCacheInvalidationListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param CatalogueLocator $catalogue    The voorzieningen register configuration.
	 * @param ICacheFactory    $cacheFactory The cache factory the facet cache comes from.
	 * @param LoggerInterface  $logger       The logger.
	 */
	public function __construct(
		private readonly CatalogueLocator $catalogue,
		private readonly ICacheFactory $cacheFactory,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Clear the facet cache when the changed object lives in the voorzieningen register.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-results-are-cached
	 */
	#[Override]
	public function handle(Event $event): void {
		$object = match (true) {
			$event instanceof ObjectCreatedEvent, $event instanceof ObjectDeletedEvent => $event->getObject(),
			$event instanceof ObjectUpdatedEvent => $event->getNewObject(),
			default => null,
		};
		if ($object === null) {
			return;
		}

		try {
			$registerId = $this->catalogue->getVoorzieningenRegisterId();
			if ($registerId === null || (int)$object->getRegister() !== $registerId) {
				return;
			}

			$this->cacheFactory->createDistributed(prefix: FacetService::CACHE_PREFIX)->clear();
		} catch (Throwable $e) {
			$this->logger->warning('FacetCacheInvalidationListener: could not clear the facet cache', ['error' => $e->getMessage()]);
		}
	}//end handle()
}//end class
