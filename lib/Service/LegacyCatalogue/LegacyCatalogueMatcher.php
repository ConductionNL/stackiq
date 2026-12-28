<?php

/**
 * Legacy catalogue matcher
 *
 * Decides, for one row of an export from the previous catalogue, whether its
 * supplier, product and version match an object stackiq already holds or are
 * to be created as a concept.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\LegacyCatalogue
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\LegacyCatalogue;

/**
 * Matches a normalised export row against the organisations, modules and versions stackiq holds.
 *
 * A supplier matches on its KvK number (an organisation's `registrationNumber`), then on its exact
 * name; a product matches a module of the matched supplier on its exact name; a version matches a
 * version of the matched module on its version number. Nothing is matched by a fuzzy guess: whatever
 * does not match exactly is created, and everything below a created object is created too.
 *
 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
 */
final class LegacyCatalogueMatcher {

	/**
	 * The decision for an object stackiq already holds.
	 */
	public const MATCHED = 'matched';

	/**
	 * The decision for an object to be created as a concept.
	 */
	public const CREATE = 'create';

	/**
	 * Organisation ids by KvK number.
	 *
	 * @var array<string, string>
	 */
	private array $suppliersByKvk = [];

	/**
	 * Organisation ids by exact name; a name two organisations share is left out.
	 *
	 * @var array<string, string|null>
	 */
	private array $suppliersByName = [];

	/**
	 * Module ids by supplier id and exact name.
	 *
	 * @var array<string, array<string, string>>
	 */
	private array $modules = [];

	/**
	 * Version ids by module id and version number.
	 *
	 * @var array<string, array<string, string>>
	 */
	private array $versions = [];

	/**
	 * Constructor: indexes the objects a row can match.
	 *
	 * @param array<int, array<string, mixed>> $organisations Organisations with `id`, `name` and `registrationNumber`.
	 * @param array<int, array<string, mixed>> $modules       Modules with `id`, `name` and `provider`.
	 * @param array<int, array<string, mixed>> $versions      Module versions with `id`, `module` and `version`.
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
	 */
	public function __construct(array $organisations, array $modules, array $versions) {
		foreach ($organisations as $organisation) {
			$this->indexOrganisation(organisation: $organisation);
		}

		foreach ($modules as $module) {
			$this->indexModule(module: $module);
		}

		foreach ($versions as $version) {
			$this->indexVersion(version: $version);
		}
	}//end __construct()

	/**
	 * Index one module under its supplier and exact name, keeping the first of a duplicate.
	 *
	 * @param array<string, mixed> $module A module with `id`, `name` and `provider`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
	 */
	private function indexModule(array $module): void {
		$moduleId   = self::reference(value: $module['id'] ?? null);
		$supplierId = self::reference(value: $module['provider'] ?? null);
		$name       = self::text(value: $module['name'] ?? null);
		if ($moduleId === '' || $supplierId === '' || $name === '') {
			return;
		}

		$this->modules[$supplierId][$name] ??= $moduleId;
	}//end indexModule()

	/**
	 * Index one module version under its module and version number, keeping the first of a duplicate.
	 *
	 * @param array<string, mixed> $version A version with `id`, `module` and `version`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
	 */
	private function indexVersion(array $version): void {
		$versionId = self::reference(value: $version['id'] ?? null);
		$moduleId  = self::reference(value: $version['module'] ?? null);
		$number    = self::text(value: $version['version'] ?? null);
		if ($versionId === '' || $moduleId === '' || $number === '') {
			return;
		}

		$this->versions[$moduleId][$number] ??= $versionId;
	}//end indexVersion()

	/**
	 * The decisions for one row: supplier, product and version, each matched (with the id) or create.
	 *
	 * @param array<string, mixed> $row The normalised row: `supplierKvk`, `supplierName`, `product` and `version`.
	 *
	 * @return array<string, array{decision: string, id: string|null}> The `supplier`, `product` and `version` decisions.
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
	 */
	public function decide(array $row): array {
		$supplierId = $this->matchSupplier(kvk: self::kvk(value: $row['supplierKvk'] ?? null), name: self::text(value: $row['supplierName'] ?? null));

		$productId = self::known(ids: ($this->modules[(string)$supplierId] ?? []), name: ($row['product'] ?? null));
		$versionId = self::known(ids: ($this->versions[(string)$productId] ?? []), name: ($row['version'] ?? null));

		return [
			'supplier' => self::decision(id: $supplierId),
			'product'  => self::decision(id: $productId),
			'version'  => self::decision(id: $versionId),
		];
	}//end decide()

	/**
	 * The id the product or version name stands for among those of its supplier or product, or null when it is unknown.
	 *
	 * @param array<string, string> $ids  The ids by name under the supplier or product; empty when that is unknown.
	 * @param mixed                 $name The product or version name of the row.
	 *
	 * @return string|null The id, or null.
	 */
	private static function known(array $ids, mixed $name): ?string {
		return ($ids[self::text(value: $name)] ?? null);
	}//end known()

	/**
	 * Adds one organisation to the KvK and name indexes.
	 *
	 * @param array<string, mixed> $organisation The organisation.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
	 */
	private function indexOrganisation(array $organisation): void {
		$organisationId = self::reference(value: $organisation['id'] ?? null);
		if ($organisationId === '') {
			return;
		}

		$kvk = self::kvk(value: $organisation['registrationNumber'] ?? null);
		if ($kvk !== '') {
			$this->suppliersByKvk[$kvk] ??= $organisationId;
		}

		$name = self::text(value: $organisation['name'] ?? null);
		if ($name === '') {
			return;
		}

		$this->indexName(name: $name, organisationId: $organisationId);
	}//end indexOrganisation()

	/**
	 * Index an organisation name, or mark it ambiguous when another organisation already has it.
	 *
	 * @param string $name           The normalised organisation name.
	 * @param string $organisationId The organisation id.
	 *
	 * @return void
	 */
	private function indexName(string $name, string $organisationId): void {
		if (array_key_exists($name, $this->suppliersByName) === true && $this->suppliersByName[$name] !== $organisationId) {
			// Two organisations with this name: a name alone cannot say which one is meant.
			$this->suppliersByName[$name] = null;
			return;
		}

		$this->suppliersByName[$name] = $organisationId;
	}//end indexName()

	/**
	 * The id of the organisation a supplier matches: on KvK number first, then on exact name.
	 *
	 * @param string $kvk  The supplier's KvK number, or ''.
	 * @param string $name The supplier's name, or ''.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
	 */
	private function matchSupplier(string $kvk, string $name): ?string {
		if ($kvk !== '' && isset($this->suppliersByKvk[$kvk]) === true) {
			return $this->suppliersByKvk[$kvk];
		}

		if ($name === '') {
			return null;
		}

		return ($this->suppliersByName[$name] ?? null);
	}//end matchSupplier()

	/**
	 * One decision: matched with the id, or create.
	 *
	 * @param string|null $id The matched id, or null.
	 *
	 * @return array{decision: string, id: string|null}
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
	 */
	private static function decision(?string $id): array {
		if ($id === null) {
			return ['decision' => self::CREATE, 'id' => null];
		}

		return ['decision' => self::MATCHED, 'id' => $id];
	}//end decision()

	/**
	 * A related object's id, whether stored as a string or as an object with `id` or `uuid`.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
	 */
	private static function reference(mixed $value): string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? $value['uuid'] ?? null);
		}

		return self::text(value: $value);
	}//end reference()

	/**
	 * A KvK number: eight digits once spaces and dots are removed, else ''.
	 *
	 * @param mixed $value The stored or exported value.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
	 */
	private static function kvk(mixed $value): string {
		$digits = str_replace([' ', '.'], '', self::text(value: $value));
		if (preg_match('/^\d{8}$/', $digits) !== 1) {
			return '';
		}

		return $digits;
	}//end kvk()

	/**
	 * A scalar as trimmed text; anything else as ''.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
	 */
	private static function text(mixed $value): string {
		if (is_string($value) === true) {
			return trim($value);
		}

		if (is_int($value) === true || is_float($value) === true) {
			return (string) $value;
		}

		return '';
	}//end text()
}//end class
