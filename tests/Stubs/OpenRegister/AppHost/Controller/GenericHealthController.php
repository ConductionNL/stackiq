<?php

/**
 * Test-only stand-in for OpenRegister's GenericHealthController.
 *
 * Loaded only by ApplicationGenericObservabilityControllersTest, in a process
 * of its own, so no other test sees it. It records the named arguments the
 * app's factory builds it with.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Stubs
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Controller;

/**
 * Records its constructor arguments.
 */
class GenericHealthController {

	/**
	 * Constructor.
	 */
	public function __construct(
		public readonly string $appName,
		public readonly object $request,
		public readonly object $manifestLoader,
		public readonly object $executor,
	) {
	}//end __construct()
}//end class
