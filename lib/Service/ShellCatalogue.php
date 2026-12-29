<?php

/**
 * The catalogue register and its object types, for the shell's first paint.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/fe-shell-navigation/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The app's own register (slug `stackiq`) with the id, slug and title of
 * every schema it carries: what the Dashboard's catalogue tables count.
 *
 * The page hands this to the shell as initial state, so the tables send
 * their one count request as soon as they mount instead of after a read of
 * the whole settings answer. It is the same register entry `/api/settings`
 * lists under `availableRegisters`, without the schema properties, read
 * with OpenRegister's own access rules. Without OpenRegister, the register
 * or its schemas there is nothing to hand over and the tables read the
 * settings as before.
 *
 * @spec openspec/specs/fe-shell-navigation/spec.md
 */
final class ShellCatalogue {

	/**
	 * The slug of the register the catalogue lives in.
	 *
	 * @var string
	 */
	public const REGISTER_SLUG = 'stackiq';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Looks OpenRegister's register and schema mappers up when asked
	 * @param LoggerInterface    $logger    Logs a register that cannot be read
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The register's id and title and its schemas, or null.
	 *
	 * @return array{id: int, slug: string, title: string, schemas: list<array{id: int, slug: string, title: string}>}|null
	 *
	 * @spec openspec/specs/fe-shell-navigation/spec.md
	 */
	public function describe(): ?array {
		try {
			$register = $this->container->get(EntryType\EntryReferences::REGISTER_MAPPER)->find(self::REGISTER_SLUG);
			$schemas  = $this->schemasOf(register: $register);
		} catch (\Throwable $e) {
			$this->logger->debug('ShellCatalogue: the catalogue register could not be read', ['error' => $e->getMessage()]);
			return null;
		}

		if ($schemas === []) {
			return null;
		}

		return [
			'id'      => (int) $register->getId(),
			'slug'    => self::REGISTER_SLUG,
			'title'   => (string) $register->getTitle(),
			'schemas' => $schemas,
		];
	}//end describe()

	/**
	 * The id, slug and title of each schema the register holds.
	 *
	 * @param object $register The register entity.
	 *
	 * @return list<array{id: int, slug: string, title: string}>
	 */
	private function schemasOf(object $register): array {
		$ids = array_values(array_filter(array_map('intval', (array) $register->getSchemas())));
		if ($ids === []) {
			return [];
		}

		$schemas = [];
		foreach ($this->container->get(EntryType\EntryReferences::SCHEMA_MAPPER)->findMultipleOptimized($ids) as $schema) {
			$schemas[] = [
				'id'    => (int) $schema->getId(),
				'slug'  => (string) $schema->getSlug(),
				'title' => (string) $schema->getTitle(),
			];
		}

		return $schemas;
	}//end schemasOf()
}//end class
