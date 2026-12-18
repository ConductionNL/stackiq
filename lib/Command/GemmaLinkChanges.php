<?php

/**
 * Stackiq GEMMA link changes
 *
 * The link properties the GEMMA standard links command writes, worked out by
 * comparing the stored objects with what the linker derives from them.
 *
 * @category Command
 * @package  OCA\Stackiq\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Command;

use OCA\Stackiq\Service\HelperFactory;
use Psr\Log\LoggerInterface;

/**
 * Reads the GEMMA objects, derives their standard links and keeps only those
 * that differ from what is stored.
 *
 * @category Command
 * @package  OCA\Stackiq\Command
 *
 * @spec openspec/specs/archimate-import/spec.md
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class GemmaLinkChanges {

	/**
	 * The link properties the linker derives.
	 */
	private const LINK_PROPERTIES = ['recommendedStandards', 'mandatoryStandards', 'standards', 'linkedStandardVersions', 'standard'];

	/**
	 * Build the comparison.
	 *
	 * @param LoggerInterface $logger The logger the linker reports to.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Read the elements and relationships in the linker's import shape.
	 *
	 * @param object                $objectService The OpenRegister ObjectService.
	 * @param string                $register      The GEMMA register slug.
	 * @param array<string, string> $schemas       The schema slug per section: element, then relationship.
	 *
	 * @return array<int, array<string, mixed>> The elements, then the relationships.
	 *
	 * @spec openspec/specs/archimate-import/spec.md
	 */
	public function read(object $objectService, string $register, array $schemas): array {
		$pages   = new ObjectPages(objectService: $objectService);
		$objects = [];
		foreach ($schemas as $section => $schema) {
			foreach ($pages->allAsSystem(register: $register, schema: $schema) as $payload) {
				$payload['@self']['id'] ??= $payload['id'] ?? null;
				$payload['section'] = $section;
				$objects[] = $payload;
			}
		}

		return $objects;
	}//end read()

	/**
	 * The link properties to write, per object id: only those that differ from what is stored.
	 *
	 * @param array<int, array<string, mixed>> $stored The objects as stored.
	 *
	 * @return array<string, array<string, mixed>> The changed link properties by object id.
	 *
	 * @spec openspec/specs/archimate-import/spec.md
	 */
	public function changes(array $stored): array {
		$linked  = (new HelperFactory())->gemmaStandardLinker(logger: $this->logger)->link(objects: $stored);
		$changes = [];
		foreach ($linked as $position => $object) {
			foreach (self::LINK_PROPERTIES as $property) {
				if (array_key_exists($property, $object) === true
					&& $this->same(stored: $stored[$position][$property] ?? null, derived: $object[$property]) === false
				) {
					$changes[(string) $object['@self']['id']][$property] = $object[$property];
				}
			}
		}

		return $changes;
	}//end changes()

	/**
	 * Whether a stored link value already holds the derived one, in any order.
	 *
	 * @param mixed $stored  The stored value.
	 * @param mixed $derived The derived value.
	 *
	 * @return bool True when nothing needs writing.
	 */
	private function same(mixed $stored, mixed $derived): bool {
		if (is_array($stored) === true && is_array($derived) === true) {
			$stored  = array_values($stored);
			$derived = array_values($derived);
			sort($stored);
			sort($derived);
		}

		return $stored === $derived;
	}//end same()
}//end class
