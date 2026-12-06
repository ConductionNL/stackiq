<?php

/**
 * Tests for OrganisationPublicationListener.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Listener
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

namespace OCA\Stackiq\Tests\Unit\Listener;

use DateTime;
use OCA\OpenRegister\Event\OrganisationPublicationRequestedEvent;
use OCA\Stackiq\Listener\OrganisationPublicationListener;
use OCA\Stackiq\Service\Organisation\OrganisationProfileReader;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

/**
 * The listener publishes what the profiles publish, for the asked candidates, at the clock's moment.
 */
class OrganisationPublicationListenerTest extends TestCase {

	/**
	 * The asked candidates and the clock reach the reader; its answer is published.
	 *
	 * @return void
	 */
	public function testTheProfilesAnswerIsPublished(): void {
		$profiles = $this->createMock(originalClassName: OrganisationProfileReader::class);
		$profiles->expects($this->once())
			->method('publishedOrganisations')
			->with(['org-1', 'org-2'], '2026-12-06T12:00:00+00:00')
			->willReturn(['org-2']);
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-12-06T12:00:00+00:00'));

		$event = new OrganisationPublicationRequestedEvent(candidates: ['org-1', 'org-2']);
		(new OrganisationPublicationListener(profiles: $profiles, time: $time))->handle($event);

		$this->assertSame(expected: ['org-2'], actual: $event->getPublished());
	}//end testTheProfilesAnswerIsPublished()

	/**
	 * Another event is left alone.
	 *
	 * @return void
	 */
	public function testAnotherEventIsIgnored(): void {
		$profiles = $this->createMock(originalClassName: OrganisationProfileReader::class);
		$profiles->expects($this->never())->method('publishedOrganisations');

		(new OrganisationPublicationListener(profiles: $profiles, time: $this->createMock(originalClassName: ITimeFactory::class)))->handle(new Event());

		$this->addToAssertionCount(1);
	}//end testAnotherEventIsIgnored()
}//end class
