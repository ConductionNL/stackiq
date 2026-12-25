<?php

/**
 * Reads the slug of an OpenRegister schema once per request.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Environment
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Schema slugs by schema id, looked up through the container's schema mapper.
 */
class SchemaSlugCache {

	/**
	 * Schema slugs by schema id.
	 *
	 * @var array<string, string|null>
	 */
	private array $slugs = [];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The slug of a schema, or null when the id is empty or the schema is not readable.
	 *
	 * @param mixed  $schemaId The schema id on an object.
	 * @param string $owner    The class name used in the log line of an unreadable schema.
	 *
	 * @return string|null The slug.
	 */
	public function slugOf(mixed $schemaId, string $owner): ?string {
		if ($schemaId === null || $schemaId === '') {
			return null;
		}

		$key = (string) $schemaId;
		if (array_key_exists($key, $this->slugs) === false) {
			$this->slugs[$key] = $this->read(schemaId: $schemaId, owner: $owner);
		}

		return $this->slugs[$key];
	}//end slugOf()

	/**
	 * Read one slug from the schema mapper; null (logged) when it fails.
	 *
	 * @param mixed  $schemaId The schema id.
	 * @param string $owner    The class name for the log line.
	 *
	 * @return string|null The slug.
	 */
	private function read(mixed $schemaId, string $owner): ?string {
		try {
			$mapper = $this->container->get('OCA\OpenRegister\Db\SchemaMapper');
			return $mapper->find($schemaId, [], _rbac: false, _multitenancy: false)->getSlug();
		} catch (Throwable $exception) {
			$context = ['schema' => (string) $schemaId, 'exception' => $exception->getMessage()];
			$this->container->get(LoggerInterface::class)->debug($owner.': schema not readable', $context);
			return null;
		}
	}//end read()
}//end class
