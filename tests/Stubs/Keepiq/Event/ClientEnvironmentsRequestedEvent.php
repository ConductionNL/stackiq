<?php

/**
 * A stand-in for keepiq's ClientEnvironmentsRequestedEvent, as the listener reads it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Keepiq\Event;

use OCP\EventDispatcher\Event;

/**
 * Carries a client organisation id and collects `{ref, label}` rows.
 */
class ClientEnvironmentsRequestedEvent extends Event {

	/**
	 * The rows answered.
	 *
	 * @var list<array{ref: string, label: string}>
	 */
	public array $environments = [];

	/**
	 * Constructor.
	 *
	 * @param string $clientOrganisationId The client asked about.
	 */
	public function __construct(private readonly string $clientOrganisationId) {
		parent::__construct();
	}//end __construct()

	/**
	 * The client asked about.
	 *
	 * @return string
	 */
	public function getClientOrganisationId(): string {
		return $this->clientOrganisationId;
	}//end getClientOrganisationId()

	/**
	 * Add one environment.
	 *
	 * @param string $ref   The environment id.
	 * @param string $label Its address.
	 *
	 * @return void
	 */
	public function addEnvironment(string $ref, string $label): void {
		$this->environments[] = ['ref' => $ref, 'label' => $label];
	}//end addEnvironment()
}//end class
