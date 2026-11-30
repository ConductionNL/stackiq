<?php

/**
 * Seed Natural Keys for Stackiq
 *
 * OpenRegister finds a shipped seed object again by register, schema and
 * slug. Some reference data has a natural key of its own (a BIO measure's
 * code) that an administrator may already have entered by hand, under a
 * slug the seed does not know. Before the register is imported, this drops
 * each shipped seed whose natural key a stored object of another slug
 * already holds, so the import neither duplicates nor overwrites it.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/bio-measures-shipped-and-not-met/specs/bio-compliance-assessment/spec.md#requirement-the-bio-20-measures-ship-with-the-app-and-show-their-level-req-bio-010
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Settings;

use Psr\Log\LoggerInterface;

/**
 * Keeps shipped seeds from duplicating objects that already hold their natural key.
 *
 * @spec openspec/changes/bio-measures-shipped-and-not-met/specs/bio-compliance-assessment/spec.md#requirement-the-bio-20-measures-ship-with-the-app-and-show-their-level-req-bio-010
 */
class SeedNaturalKeys {

	/**
	 * Schema slug => the property that identifies its objects.
	 *
	 * @var array<string, string>
	 */
	public const KEYS = [
		'bioMeasure' => 'code',
	];

	/**
	 * The most stored objects read per schema to learn the held keys.
	 */
	private const MAX_HELD = 5000;

	/**
	 * Constructor.
	 *
	 * @param CatalogueLocator $catalogue Where the catalogue lives in OpenRegister.
	 * @param LoggerInterface  $logger    Logger.
	 *
	 * @spec openspec/changes/bio-measures-shipped-and-not-met/specs/bio-compliance-assessment/spec.md#requirement-the-bio-20-measures-ship-with-the-app-and-show-their-level-req-bio-010
	 */
	public function __construct(
		private readonly CatalogueLocator $catalogue,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The register configuration without the seeds whose natural key is already held under another slug.
	 *
	 * A failed read leaves the configuration as it is: the import then
	 * behaves as before, matching on slug alone.
	 *
	 * @param array<string, mixed> $config The merged register configuration.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/bio-measures-shipped-and-not-met/specs/bio-compliance-assessment/spec.md#requirement-the-bio-20-measures-ship-with-the-app-and-show-their-level-req-bio-010
	 */
	public function withoutHeldSeeds(array $config): array {
		$objects = $config['components']['objects'] ?? null;
		if (is_array($objects) === false || $objects === []) {
			return $config;
		}

		foreach (self::KEYS as $schema => $key) {
			try {
				$held = $this->heldKeys(schema: $schema, key: $key);
			} catch (\Throwable $e) {
				$this->logger->warning(
					'SeedNaturalKeys: could not read the stored ' . $schema . ' objects; seeds are matched on slug only',
					['exception' => $e]
				);
				continue;
			}

			$objects = self::dropHeld(objects: $objects, schema: $schema, key: $key, held: $held);
		}

		$config['components']['objects'] = $objects;
		return $config;
	}//end withoutHeldSeeds()

	/**
	 * The seeds of one schema minus those whose key a stored object of another slug holds.
	 *
	 * Objects of other schemas, and seeds without the key, pass unchanged. A
	 * stored object with the seed's own slug is the seed itself: it stays, so
	 * OpenRegister keeps updating it.
	 *
	 * @param list<array<string, mixed>> $objects The listed objects.
	 * @param string                     $schema  The schema slug.
	 * @param string                     $key     The identifying property.
	 * @param array<string, string>      $held    Stored key value => the slug of the object holding it.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/bio-measures-shipped-and-not-met/specs/bio-compliance-assessment/spec.md#requirement-the-bio-20-measures-ship-with-the-app-and-show-their-level-req-bio-010
	 */
	public static function dropHeld(array $objects, string $schema, string $key, array $held): array {
		if ($held === []) {
			return $objects;
		}

		$kept = [];
		foreach ($objects as $object) {
			if (self::isHeldElsewhere(object: $object, schema: $schema, key: $key, held: $held) === false) {
				$kept[] = $object;
			}
		}

		return $kept;
	}//end dropHeld()

	/**
	 * Whether a listed object is a seed of the schema whose key another stored object holds.
	 *
	 * @param mixed                 $object The listed object.
	 * @param string                $schema The schema slug.
	 * @param string                $key    The identifying property.
	 * @param array<string, string> $held   Stored key value => slug.
	 *
	 * @return bool
	 */
	private static function isHeldElsewhere(mixed $object, string $schema, string $key, array $held): bool {
		if (is_array($object) === false || ($object['@self']['schema'] ?? null) !== $schema) {
			return false;
		}

		$value = self::normalise(value: $object[$key] ?? null);
		if ($value === '' || array_key_exists($value, $held) === false) {
			return false;
		}

		return $held[$value] !== (string)($object['@self']['slug'] ?? '');
	}//end isHeldElsewhere()

	/**
	 * The key values the stored objects of a schema hold, each with the slug of its object.
	 *
	 * @param string $schema The schema slug.
	 * @param string $key    The identifying property.
	 *
	 * @return array<string, string>
	 */
	private function heldKeys(string $schema, string $key): array {
		$objectService = $this->catalogue->getObjectService();
		$registerId    = $this->catalogue->getRegisterIdForObjectType($schema);
		$schemaId      = $this->catalogue->getSchemaIdForObjectType($schema);
		if ($objectService === null || $registerId === null || $schemaId === null) {
			return [];
		}

		$rows = $objectService->searchObjects(
			query: [
				'@self'  => ['register' => $registerId, 'schema' => $schemaId],
				'_limit' => self::MAX_HELD,
			],
			_rbac: false,
			_multitenancy: false
		);

		if (is_array($rows) === false) {
			return [];
		}

		$held = [];
		foreach ($rows as $row) {
			$data  = self::rowData(row: $row);
			$value = self::normalise(value: $data[$key] ?? null);
			if ($value !== '' && array_key_exists($value, $held) === false) {
				$held[$value] = (string)($data['@self']['slug'] ?? $data['slug'] ?? '');
			}
		}

		return $held;
	}//end heldKeys()

	/**
	 * A search row as an array, whether OpenRegister returned an array or an entity.
	 *
	 * @param mixed $row The row.
	 *
	 * @return array<string, mixed>
	 */
	private static function rowData(mixed $row): array {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$row = $row->jsonSerialize();
		}

		if (is_array($row) === false) {
			return [];
		}

		return $row;
	}//end rowData()

	/**
	 * A key value compared without surrounding space or case.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function normalise(mixed $value): string {
		if (is_scalar($value) === false) {
			return '';
		}

		return strtolower(trim((string)$value));
	}//end normalise()
}//end class
