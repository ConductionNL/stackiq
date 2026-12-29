<?php

/**
 * The shape of a connection suggestion and of a carried-over draft.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\ConnectionSuggestion
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/derived-connections/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\ConnectionSuggestion;

use OCA\Stackiq\Service\RelationRefs;

/**
 * Turns connections into suggestions: as they are, or as a draft that moves one end to a successor application.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) RelationRefs is a pure reader of relation values.
 *
 * @spec openspec/specs/derived-connections/spec.md
 */
final class SuggestionShape {
	/**
	 * Reason: the connection belonged to the usage this one replaces.
	 *
	 * @var string
	 */
	public const REASON_CARRY_OVER = 'carry-over';

	/**
	 * Id prefix of a draft connection that does not exist yet.
	 *
	 * @var string
	 */
	public const DRAFT_PREFIX = 'draft:';

	/**
	 * The fields a draft connection copies from the connection it carries over.
	 *
	 * @var list<string>
	 */
	private const DRAFT_FIELDS = ['name', 'type', 'dataExchangeDirection', 'nonMunicipalProvision', 'integrationType', 'moduleA', 'moduleB'];

	/**
	 * The suggestion shape.
	 *
	 * @param array<string, mixed>                                       $connection The connection.
	 * @param array{otherModule: ?string, reason: string, from: ?string} $context    The other application (or null), why
	 *                                                                             it is suggested, and the usage it
	 *                                                                             carries over from (or null).
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/derived-connections/spec.md#requirement-req-dcn-001-stackiq-suggests-the-known-connections-of-an-application-inside-the-organisations-landscape
	 */
	public function suggestion(array $connection, array $context): array {
		return [
			'id' => (string)($connection['id'] ?? ''),
			'connection' => (string)($connection['id'] ?? ''),
			'name' => (string)($connection['name'] ?? ''),
			'otherModule' => $context['otherModule'],
			'nationalProvision' => RelationRefs::ref(value: ($connection['nonMunicipalProvision'] ?? null)),
			'type' => ($connection['type'] ?? null),
			'direction' => ($connection['dataExchangeDirection'] ?? null),
			'reason' => $context['reason'],
			'draft' => false,
			'from' => $context['from'],
		];
	}//end suggestion()

	/**
	 * One carried-over connection: as it is for a new version of the same
	 * application, or as a draft in which the successor takes the replaced
	 * application's end. Null when the connection does not touch the replaced application.
	 *
	 * @param array<string, mixed>                                      $connection The original connection.
	 * @param array{replaced: string, successor: ?string, from: string} $carry      The application of the usage it comes
	 *                                                                              from, the successor application (null
	 *                                                                              when the application is the same) and
	 *                                                                              the usage it comes from.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/derived-connections/spec.md#requirement-req-dcn-002-a-replacing-usage-is-offered-the-connections-of-the-usage-it-replaces
	 */
	public function carried(array $connection, array $carry): ?array {
		if ($carry['successor'] === null) {
			return $this->carriedAsIs(connection: $connection, carry: $carry);
		}

		return $this->asDraft(connection: $connection, carry: $carry);
	}//end carried()

	/**
	 * The carried-over suggestion as it is: the connection, with the carry-over reason and the usage it comes from.
	 *
	 * @param array<string, mixed>                                      $connection The original connection.
	 * @param array{replaced: string, successor: ?string, from: string} $carry      What carries over.
	 *
	 * @return array<string, mixed>
	 */
	private function carriedAsIs(array $connection, array $carry): array {
		$context = [
			'otherModule' => $this->otherEnd(connection: $connection, module: $carry['replaced']),
			'reason'      => self::REASON_CARRY_OVER,
			'from'        => $carry['from'],
		];
		return $this->suggestion(connection: $connection, context: $context);
	}//end carriedAsIs()

	/**
	 * The carried-over suggestion as a draft that moves the replaced application's end to the successor, or null
	 * when the connection does not touch the replaced application.
	 *
	 * @param array<string, mixed>                                     $connection The original connection.
	 * @param array{replaced: string, successor: string, from: string} $carry      What carries over, with a successor.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/derived-connections/spec.md#requirement-req-dcn-002-a-replacing-usage-is-offered-the-connections-of-the-usage-it-replaces
	 */
	public function asDraft(array $connection, array $carry): ?array {
		$end = $this->endOf(connection: $connection, module: $carry['replaced']);
		if ($end === null) {
			return null;
		}

		$suggestion = $this->carriedAsIs(connection: $connection, carry: $carry);
		$suggestion['id'] = self::DRAFT_PREFIX . (string)($connection['id'] ?? '');
		$suggestion['connection'] = null;
		$suggestion['draft'] = true;
		$suggestion['draftObject'] = $this->draftOf(connection: $connection, move: ['end' => $end, 'successor' => $carry['successor']]);
		return $suggestion;
	}//end asDraft()

	/**
	 * The side of the connection that points at the module, or null when neither does.
	 *
	 * @param array<string, mixed> $connection The connection.
	 * @param string               $module     The module uuid.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/derived-connections/spec.md#requirement-req-dcn-002-a-replacing-usage-is-offered-the-connections-of-the-usage-it-replaces
	 */
	public function endOf(array $connection, string $module): ?string {
		foreach (['moduleA', 'moduleB'] as $side) {
			if (RelationRefs::ref(value: ($connection[$side] ?? null)) === $module) {
				return $side;
			}
		}

		return null;
	}//end endOf()

	/**
	 * The application at the other end of a connection, or null.
	 *
	 * @param array<string, mixed> $connection The connection.
	 * @param string               $module     This end.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/derived-connections/spec.md#requirement-req-dcn-001-stackiq-suggests-the-known-connections-of-an-application-inside-the-organisations-landscape
	 */
	public function otherEnd(array $connection, string $module): ?string {
		$moduleA = RelationRefs::ref(value: ($connection['moduleA'] ?? null));
		if ($moduleA === $module) {
			return RelationRefs::ref(value: ($connection['moduleB'] ?? null));
		}

		return $moduleA;
	}//end otherEnd()

	/**
	 * The draft connection that moves one end to the successor application.
	 *
	 * @param array<string, mixed>                  $connection The original connection.
	 * @param array{end: string, successor: string} $move       The side that moves and the successor application it moves to.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/derived-connections/spec.md#requirement-req-dcn-002-a-replacing-usage-is-offered-the-connections-of-the-usage-it-replaces
	 */
	public function draftOf(array $connection, array $move): array {
		$draft = array_intersect_key($connection, array_flip(self::DRAFT_FIELDS));
		$draft[$move['end']] = $move['successor'];
		$draft['status'] = 'in development';
		$draft['longDescription'] = 'Carried over from connection ' . (string)($connection['name'] ?? '') . ' (' . (string)($connection['id'] ?? '') . ').';
		return $draft;
	}//end draftOf()
}//end class
