<?php

/**
 * Stand-in for OpenRegister's GenericStoreController, for unit tests run
 * without OpenRegister on the class path.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Controller;

/**
 * Records the constructor arguments the leaf app passes.
 */
class GenericStoreController {

	/**
	 * Constructor.
	 *
	 * @param string $appName  The leaf app id.
	 * @param object $request  The request.
	 * @param object $services The store services bundle.
	 */
	public function __construct(
		public readonly string $appName,
		public readonly object $request,
		public readonly object $services,
	) {
	}//end __construct()
}//end class
