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
 * @spec openspec/changes/archive/2026-11-30-bio-measures-shipped-and-not-met/specs/bio-compliance-assessment/spec.md#requirement-the-bio-20-measures-ship-with-the-app-and-show-their-level-req-bio-010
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
 * @spec openspec/changes/archive/2026-11-30-bio-measures-shipped-and-not-met/specs/bio-compliance-assessment/spec.md#requirement-the-bio-20-measures-ship-with-the-app-and-show-their-level-req-bio-010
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
	 * @param LoggerInterface $logger Logger.
	 *
	 * @spec openspec/changes/archive/2026-11-30-bio-measures-shipped-and-not-met/specs/bio-compliance-assessment/spec.md#requirement-the-bio-20-measures-ship-with-the-app-and-show-their-level-req-bio-010
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The register configuration without the seeds whose natural key is already held under another slug.
	 *
	 * A failed read leaves that schema's seeds as they are: the import then
	 * behaves as before, matching on slug alone.
	 *
	 * @param array<string, mixed>          $config The merged register configuration.
	 * @param RegisterConfigReaderInterface $reader Where the stored objects are read.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-30-bio-measures-shipped-and-not-met/specs/bio-compliance-assessment/spec.md#requirement-the-bio-20-measures-ship-with-the-app-and-show-their-level-req-bio-010
	 */
	public function withoutHeldSeeds(array $config, RegisterConfigReaderInterface $reader): array {
		$objects = $config['components']['objects'] ?? null;
		if (is_array($objects) === false || $objects === []) {
			return $config;
		}

		$config['components']['objects'] = self::dropHeld(objects: $objects, held: $this->heldPerSchema(reader: $reader));
		return $config;
	}//end withoutHeldSeeds()

	/**
	 * The stored natural keys per schema; a schema that cannot be read is left out.
	 *
	 * @param RegisterConfigReaderInterface $reader The register config reader.
	 *
	 * @return array<string, mixed>
	 */
	private function heldPerSchema(RegisterConfigReaderInterface $reader): array {
		$held = [];
		foreach (array_keys(self::KEYS) as $schema) {
			try {
				$held[$schema] = self::heldKeys(reader: $reader, schema: $schema);
			} catch (\Throwable $e) {
				$this->logger->warning(
					'SeedNaturalKeys: could not read the stored ' . $schema . ' objects; seeds are matched on slug only',
					['exception' => $e]
				);
			}
		}

		return $held;
	}//end heldPerSchema()

	/**
	 * The listed objects minus the seeds whose key a stored object of another slug holds.
	 *
	 * Objects of schemas without a natural key, and seeds without the key,
	 * pass unchanged. A stored object with the seed's own slug is the seed
	 * itself: it stays, so OpenRegister keeps updating it.
	 *
	 * @param list<mixed>                          $objects The listed objects.
	 * @param array<string, array<string, string>> $held    Per schema: stored key value => the slug of the object holding it.
	 *
	 * @return list<mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-30-bio-measures-shipped-and-not-met/specs/bio-compliance-assessment/spec.md#requirement-the-bio-20-measures-ship-with-the-app-and-show-their-level-req-bio-010
	 */
	public static function dropHeld(array $objects, array $held): array {
		$kept = [];
		foreach ($objects as $object) {
			if (self::isHeldElsewhere(object: $object, held: $held) === false) {
				$kept[] = $object;
			}
		}

		return $kept;
	}//end dropHeld()

	/**
	 * Whether a listed object is a keyed seed whose key a stored object of another slug holds.
	 *
	 * @param mixed                                $object The listed object.
	 * @param array<string, array<string, string>> $held   Per schema: stored key value => slug.
	 *
	 * @return bool
	 */
	private static function isHeldElsewhere(mixed $object, array $held): bool {
		$schema = '';
		if (is_array($object) === true) {
			$schema = (string)($object['@self']['schema'] ?? '');
		}

		if (isset(self::KEYS[$schema], $held[$schema]) === false) {
			return false;
		}

		$value = self::normalise(value: $object[self::KEYS[$schema]] ?? null);
		if ($value === '' || array_key_exists($value, $held[$schema]) === false) {
			return false;
		}

		return $held[$schema][$value] !== (string)($object['@self']['slug'] ?? '');
	}//end isHeldElsewhere()

	/**
	 * The key values the stored objects of a schema hold, each with the slug of its object.
	 *
	 * @param RegisterConfigReaderInterface $reader Where the stored objects are read.
	 * @param string                        $schema The schema slug.
	 *
	 * @return array<string, string>
	 */
	private static function heldKeys(RegisterConfigReaderInterface $reader, string $schema): array {
		$objectService = $reader->getObjectService();
		$registerId    = $reader->getRegisterIdForObjectType($schema);
		$schemaId      = $reader->getSchemaIdForObjectType($schema);
		if ($objectService === null || $registerId === null || $schemaId === null) {
			return [];
		}

		$query = ['@self' => ['register' => $registerId, 'schema' => $schemaId], '_limit' => self::MAX_HELD];
		$rows  = $objectService->searchObjects(query: $query, _rbac: false, _multitenancy: false);
		if (is_array($rows) === false) {
			return [];
		}

		return self::keysOf(rows: $rows, schema: $schema);
	}//end heldKeys()

	/**
	 * The first object slug that holds each key value in the rows.
	 *
	 * @param array<mixed> $rows   The search rows.
	 * @param string       $schema The schema slug.
	 *
	 * @return array<string, string> The slug by key value.
	 */
	private static function keysOf(array $rows, string $schema): array {
		$held = [];
		foreach ($rows as $row) {
			$data  = self::rowData(row: $row);
			$value = self::normalise(value: $data[self::KEYS[$schema]] ?? null);
			if ($value !== '' && array_key_exists($value, $held) === false) {
				$held[$value] = (string)($data['@self']['slug'] ?? $data['slug'] ?? '');
			}
		}

		return $held;
	}//end keysOf()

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
