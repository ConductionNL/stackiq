<?php

/**
 * Analysis stub of OpenRegister's lifecycle TransitionEngine for psalm (the app runs against the real class).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude A declaration-only mirror of OpenRegister's class; the requirement lives in OpenRegister.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Contract\ObjectEntityInterface;

/**
 * The one method stackiq calls: a named transition run as the system after the app checked the caller.
 */
class TransitionEngine {

	/**
	 * Apply a named transition as the system.
	 *
	 * @param string               $objectId The object.
	 * @param string               $action   The transition.
	 * @param string               $app      The app that checked the caller.
	 * @param array<string, mixed> $data     Input values.
	 *
	 * @return ObjectEntityInterface
	 */
	public function transitionAsSystem(string $objectId, string $action, string $app, array $data = []): ObjectEntityInterface {
		throw new \LogicException('stub');
	}
}
