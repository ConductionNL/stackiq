<?php

/**
 * The properties of the register stackiq ships, per schema, with why no import pack may write each one.
 *
 * Read from the register file and every register.d fragment (ADR-037). A
 * property is refused when any of its definitions makes it a relation or a
 * file (`relation`), or hides it from forms or calculates it (`system`); a
 * relation wins. Split out of CmdbImportPackRules so the rules stay readable.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Cmdb;

use OCA\Stackiq\Exception\CmdbImportException;

/**
 * Reads the register's properties per schema and why no pack may write them.
 *
 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
 */
class CmdbRegisterSchemaFields {

	/**
	 * Per schema, once read: each property name and why no pack may write it.
	 *
	 * @var array<string, array<string, string>>|null
	 */
	private ?array $fields = null;

	/**
	 * Constructor.
	 *
	 * @param string $settingsDirectory Directory of the register file and its fragments.
	 *
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 */
	public function __construct(
		private string $settingsDirectory,
	) {
	}//end __construct()

	/**
	 * The properties per schema of the register stackiq ships, fragments included, each with why no pack may write it.
	 *
	 * A property is refused when any of its definitions makes it a relation
	 * or a file (`relation`), or hides it from forms or calculates it (`system`);
	 * a relation wins.
	 *
	 * @return array<string, array<string, string>>
	 *
	 * @throws CmdbImportException MAPPING_UNAVAILABLE when the register file or one of its fragments cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 */
	public function fields(): array {
		if ($this->fields !== null) {
			return $this->fields;
		}

		$decodedFiles = $this->registerDocuments();

		$fields = [];
		foreach ($decodedFiles as $decoded) {
			$fields = self::withDocumentReasons(fields: $fields, decoded: $decoded);
		}

		$this->fields = $fields;
		return $fields;
	}//end fields()

	/**
	 * Add the properties of every schema one register document defines to the reasons found so far.
	 *
	 * @param array<string, array<string, string>> $fields The reasons so far, per schema and property.
	 * @param array<string, mixed> $decoded The register file or a fragment, decoded.
	 *
	 * @return array<string, array<string, string>>
	 */
	private static function withDocumentReasons(array $fields, array $decoded): array {
		foreach (($decoded['components']['schemas'] ?? []) as $schema => $definition) {
			$reasons = self::withSchemaReasons(reasons: ($fields[(string)$schema] ?? []), definition: $definition);
			if ($reasons !== []) {
				$fields[(string)$schema] = $reasons;
			}
		}

		return $fields;
	}//end withDocumentReasons()

	/**
	 * Add one schema definition's properties to the reasons found so far: a relation wins, another reason
	 * replaces ''.
	 *
	 * @param array<string, string> $reasons The schema's reasons from earlier documents, by property.
	 * @param mixed $definition The schema definition in this document.
	 *
	 * @return array<string, string>
	 */
	private static function withSchemaReasons(array $reasons, mixed $definition): array {
		$calculations = (array)($definition['configuration']['x-openregister-calculations'] ?? []);
		foreach ((array)($definition['properties'] ?? []) as $property => $propertyDefinition) {
			$reason = self::reasonOf(definition: $propertyDefinition, calculated: array_key_exists((string)$property, $calculations));
			$before = ($reasons[(string)$property] ?? '');
			if ($before !== 'relation' && $reason !== '') {
				$before = $reason;
			}

			$reasons[(string)$property] = $before;
		}

		return $reasons;
	}//end withSchemaReasons()

	/**
	 * The register file and every fragment, decoded; fails closed when one cannot be read.
	 *
	 * A fragment carries the same protection as the register (a hidden or
	 * calculated field), so a skipped fragment would let a pack write it.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws CmdbImportException MAPPING_UNAVAILABLE when the register file or one of its fragments cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 */
	private function registerDocuments(): array {
		$decodedFiles = [
			$this->readOrFail(file: $this->settingsDirectory . '/softwarecatalogus_register.json', what: 'The stackiq register definition'),
		];

		$fragments = glob($this->settingsDirectory . '/register.d/*.json');
		if ($fragments === false) {
			throw self::unavailable(problem: 'The stackiq register fragments cannot be listed');
		}

		foreach ($fragments as $file) {
			$decodedFiles[] = $this->readOrFail(file: $file, what: 'The stackiq register fragment ' . basename($file));
		}

		return $decodedFiles;
	}//end registerDocuments()

	/**
	 * A JSON file decoded to an array; fails closed when it cannot be read.
	 *
	 * @param string $file The file.
	 * @param string $what What the file is, for the message.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws CmdbImportException MAPPING_UNAVAILABLE when the file cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 */
	private function readOrFail(string $file, string $what): array {
		$decoded = $this->decodeJson(file: $file);
		if ($decoded === null) {
			throw self::unavailable(problem: $what . ' cannot be read');
		}

		return $decoded;
	}//end readOrFail()

	/**
	 * The exception for a register that cannot be read, so the packs cannot be checked.
	 *
	 * @param string $problem What could not be done.
	 *
	 * @return CmdbImportException
	 *
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 */
	private static function unavailable(string $problem): CmdbImportException {
		return new CmdbImportException(
			errorCode: CmdbImportException::MAPPING_UNAVAILABLE,
			message: $problem . ', so the CMDB import packs cannot be checked'
		);
	}//end unavailable()

	/**
	 * Why no pack may write a property: `relation`, `system`, or '' for a plain, writable one.
	 *
	 * @param mixed $definition The property definition.
	 * @param bool $calculated Whether the schema calculates the property.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 */
	private static function reasonOf(mixed $definition, bool $calculated): string {
		if (self::isRelationOrFile(definition: $definition) === true) {
			return 'relation';
		}

		if (self::isSystemOwned(definition: $definition, calculated: $calculated) === true) {
			return 'system';
		}

		return '';
	}//end reasonOf()

	/**
	 * Whether a property definition, or that of its items, points at another object or holds a file.
	 *
	 * A reference, an inverse or write-back relation, a uuid, an object
	 * configuration that relates or names a schema, or a file; a nested
	 * object with no schema is a plain value.
	 *
	 * @param mixed $definition The property definition.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 */
	private static function isRelationOrFile(mixed $definition): bool {
		if (is_array($definition) === false) {
			return false;
		}

		if (array_filter(self::relationMarkers(definition: $definition)) !== []) {
			return true;
		}

		return self::isRelationOrFile(definition: ($definition['items'] ?? null));
	}//end isRelationOrFile()

	/**
	 * The values that mark a property definition as a relation or a file; all falsy for a plain one.
	 *
	 * @param array<string, mixed> $definition The property definition.
	 *
	 * @return array<int, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 */
	private static function relationMarkers(array $definition): array {
		$configuration = $definition['objectConfiguration'] ?? [];
		if (is_array($configuration) === false) {
			$configuration = [];
		}

		return [
			($definition['$ref'] ?? null),
			($definition['inversedBy'] ?? null),
			($definition['writeBack'] ?? null),
			($configuration['schema'] ?? null),
			($definition['format'] ?? null) === 'uuid',
			($configuration['handling'] ?? null) === 'related-object',
			($definition['type'] ?? null) === 'file',
		];
	}//end relationMarkers()

	/**
	 * Whether a property definition is hidden from forms or calculated.
	 *
	 * Such a field is written by another subsystem (the service desk
	 * exchange stamps, the calculated suggestions), not edited by people.
	 *
	 * @param mixed $definition The property definition.
	 * @param bool $calculated Whether the schema calculates the property.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 */
	private static function isSystemOwned(mixed $definition, bool $calculated): bool {
		if ($calculated === true) {
			return true;
		}

		return is_array($definition) === true && ($definition['hideOnForm'] ?? false) === true;
	}//end isSystemOwned()

	/**
	 * A JSON file decoded to an array, or null when it cannot be read.
	 *
	 * @param string $file The file.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 */
	private function decodeJson(string $file): ?array {
		if (is_readable($file) === false) {
			return null;
		}

		$content = file_get_contents($file);
		if (is_string($content) === false) {
			return null;
		}

		$decoded = json_decode($content, true);
		if (is_array($decoded) === false) {
			return null;
		}

		return $decoded;
	}//end decodeJson()
}//end class
