<?php

/**
 * Tells OpenRegister which shared organisations this app publishes as open data.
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
 *
 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
 */

declare(strict_types=1);

namespace OCA\Stackiq\Listener;

use OCA\OpenRegister\Event\OrganisationPublicationRequestedEvent;
use OCA\Stackiq\Service\Organisation\OrganisationProfileReader;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * Answers OpenRegister's OrganisationPublicationRequestedEvent (REQ-ORP-108).
 *
 * An organisation whose `catalogOrganization` profile is published (its
 * publication date has come, no depublication date has) is published on the
 * shared `nc-organisation` projection too, so a visitor of the public
 * catalogue can read its name and registration numbers. While organisations
 * are still this app's own schema, nothing is published here. Without an
 * OpenRegister that asks, the listener never runs.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
 */
class OrganisationPublicationListener implements IEventListener {
	/**
	 * Constructor.
	 *
	 * @param OrganisationProfileReader $profiles The profile reader.
	 * @param ITimeFactory              $time     The clock.
	 */
	public function __construct(
		private readonly OrganisationProfileReader $profiles,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Publish every asked organisation whose profile is published.
	 *
	 * @param Event $event The event to handle.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof OrganisationPublicationRequestedEvent === false) {
			return;
		}

		$now = $this->time->getDateTime()->format(DATE_ATOM);
		foreach ($this->profiles->publishedOrganisations(candidates: $event->getCandidates(), now: $now) as $uuid) {
			$event->publish($uuid);
		}
	}//end handle()
}//end class
