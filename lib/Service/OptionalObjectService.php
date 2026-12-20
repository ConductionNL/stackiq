<?php

/**
 * Optional object service
 *
 * OpenRegister's object service when it is installed, null when it is not.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves the ObjectService contract lazily, so a service works without OpenRegister.
 *
 * It asks for the CONTRACT and narrows on the CONTRACT (ADR-084): gating on the
 * concrete ObjectService class returned null for anything that satisfies the
 * published interface without being that exact class, which is every double a
 * leaf app can build, and an ownership check then fell through to its
 * fail-closed arm.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md
 */
final class OptionalObjectService {
	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container that may hold OpenRegister's ObjectService.
	 * @param LoggerInterface    $logger    Logger for a failed resolve.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The object service, or null when the container cannot give one; a failure is logged at debug level.
	 *
	 * @param string $owner The class asking, named in the log line.
	 *
	 * @return ObjectServiceInterface|null
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md
	 */
	public function resolve(string $owner): ?ObjectServiceInterface {
		try {
			$service = $this->container->get(ObjectServiceInterface::class);
			if ($service instanceof ObjectServiceInterface) {
				return $service;
			}
		} catch (Throwable $e) {
			$this->logger->debug($owner . ': ObjectService not resolvable', ['error' => $e->getMessage()]);
		}

		return null;
	}//end resolve()
}//end class
