<?php

/**
 * Stackiq OwnershipMove
 *
 * One move of entries from a source organisation to a target organisation:
 * re-points `@self.organisation` and the type's owning field on an entry's data.
 *
 * @category Service
 * @package  OCA\Stackiq\Service\Organisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-move-between-organisations/specs/move-between-organisations/spec.md#requirement-req-mbo-001-an-administrator-moves-chosen-entries-to-another-organisation-and-they-keep-their-identity
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Organisation;

/**
 * A move of entries between two organisations.
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-move-between-organisations/specs/move-between-organisations/spec.md#requirement-req-mbo-001-an-administrator-moves-chosen-entries-to-another-organisation-and-they-keep-their-identity
 */
final class OwnershipMove {

	/**
	 * Name the two organisations of the move.
	 *
	 * @param string $source The organisation the entries leave
	 * @param string $target The organisation the entries join
	 */
	public function __construct(
		private readonly string $source,
		private readonly string $target
	) {
	}//end __construct()

	/**
	 * The data of an entry owned by the target: `@self.organisation` and the
	 * owning field re-pointed, everything else as it was.
	 *
	 * @param array<string, mixed> $data   The entry
	 * @param string               $schema Its schema
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-move-between-organisations/specs/move-between-organisations/spec.md#requirement-req-mbo-001-an-administrator-moves-chosen-entries-to-another-organisation-and-they-keep-their-identity
	 */
	public function applyTo(array $data, string $schema): array {
		$self = $data['@self'] ?? [];
		if (is_array($self) === false) {
			$self = [];
		}

		$self['organisation'] = $this->target;
		$data['@self']        = $self;

		return $this->reassignOwningField(data: $data, schema: $schema);
	}//end applyTo()

	/**
	 * Point the schema's owning field at the target when it names the source or no one;
	 * a field naming a third organisation is left as it is.
	 *
	 * @param array<string, mixed> $data   The object data
	 * @param string               $schema The schema slug
	 *
	 * @return array<string, mixed>
	 */
	private function reassignOwningField(array $data, string $schema): array {
		$map   = new OwnershipMap();
		$field = $map->owningFieldOf(schema: $schema);
		if ($field === null) {
			return $data;
		}

		$owner = $map->referenceId(value: ($data[$field] ?? null));
		if ($owner === '' || $owner === $this->source) {
			$data[$field] = $this->target;
		}

		return $data;
	}//end reassignOwningField()
}//end class
