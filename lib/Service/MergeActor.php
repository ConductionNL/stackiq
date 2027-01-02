<?php

/**
 * StackIQ MergeActor
 *
 * The signed-in user a merge dry run is attributed to in the audit log.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/organisation-merge/spec.md#scenario-dry-run-writes-an-audit-entry-without-a-completion-count
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCP\IUserSession;
use Psr\Container\ContainerInterface;

/**
 * Reads the acting user's UID from the session the container holds.
 *
 * @spec openspec/specs/organisation-merge/spec.md#scenario-dry-run-writes-an-audit-entry-without-a-completion-count
 */
final class MergeActor {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The container that holds the user session.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The signed-in user's UID, or null without a session or user.
	 *
	 * @return string|null The UID, or null.
	 *
	 * @spec openspec/specs/organisation-merge/spec.md#scenario-dry-run-writes-an-audit-entry-without-a-completion-count
	 */
	public function uid(): ?string {
		try {
			$session = $this->container->get(IUserSession::class);
		} catch (\Exception) {
			return null;
		}

		if ($session instanceof IUserSession === false) {
			return null;
		}

		return $session->getUser()?->getUID();
	}//end uid()
}//end class
