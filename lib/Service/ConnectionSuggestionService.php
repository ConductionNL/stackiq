<?php

/**
 * Connection suggestions for a usage.
 *
 * Derives, for one usage, the connections the catalogue already knows that
 * the organisation has not recorded yet: the connections of the usage's
 * application whose other end the organisation also uses, or a national
 * provision (REQ-DCN-001), and the connections of the usage it replaces
 * (REQ-DCN-002). Suggestions are computed on every request and never stored;
 * accepting one writes it into the usage's connections, dismissing one
 * records its id on the usage.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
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

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Kernel\Contracts\ConnectionSuggestionServiceInterface;
use OCA\Stackiq\Service\ConnectionSuggestion\SuggestionShape;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use Override;
use RuntimeException;

/**
 * Suggests, accepts and dismisses derived connections of a usage.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Both suggestion sources and accept/dismiss share one set of queries.
 * @SuppressWarnings(PHPMD.StaticAccess) RelationRefs is a pure reader of relation values.
 *
 * @spec openspec/specs/derived-connections/spec.md
 */
class ConnectionSuggestionService implements ConnectionSuggestionServiceInterface {
	/**
	 * Reason: the other end is in the organisation's landscape.
	 *
	 * @var string
	 */
	public const REASON_SHARED_LANDSCAPE = 'shared-landscape';

	/**
	 * Reason: the connection belonged to the usage this one replaces.
	 *
	 * @var string
	 */
	public const REASON_CARRY_OVER = SuggestionShape::REASON_CARRY_OVER;

	/**
	 * Id prefix of a draft connection that does not exist yet.
	 *
	 * @var string
	 */
	public const DRAFT_PREFIX = SuggestionShape::DRAFT_PREFIX;

	/**
	 * The most usages or connections one query reads.
	 *
	 * @var integer
	 */
	private const LIMIT = 500;

	/**
	 * Shapes suggestions and carried-over drafts.
	 *
	 * @var SuggestionShape
	 */
	private readonly SuggestionShape $shape;

	/**
	 * Constructor.
	 *
	 * @param RegisterConfigReaderInterface $config Locates the usage and connection schemas and OpenRegister.
	 * @param SuggestionShape|null          $shape  Shapes suggestions and carried-over drafts.
	 */
	public function __construct(
		private readonly RegisterConfigReaderInterface $config,
		?SuggestionShape $shape = null,
	) {
		$this->shape = ($shape ?? new SuggestionShape());
	}//end __construct()

	/**
	 * A usage, or null when it does not exist or the caller may not read it.
	 *
	 * @param string $usageUuid The usage.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/derived-connections/spec.md#requirement-req-dcn-003-only-the-organisation-that-owns-the-usage-accepts-or-dismisses-its-suggestions
	 */
	#[Override]
	public function findUsage(string $usageUuid): ?array {
		$usage = $this->readObject(type: 'usage', uuid: $usageUuid);
		if ($usage === null) {
			return null;
		}

		return ['id' => (string)$usage->getUuid()] + $usage->getObject();
	}//end findUsage()

	/**
	 * Read one object of a type, or null when it cannot be read.
	 *
	 * @param string $type `usage` or `connection`.
	 * @param string $uuid The object uuid.
	 *
	 * @return object|null The object.
	 */
	private function readObject(string $type, string $uuid): ?object {
		try {
			return $this->objects()->find(
				id: $uuid,
				options: new ObjectFindOptions(
					register: $this->config->getRegisterIdForObjectType($type),
					schema: $this->config->getSchemaIdForObjectType($type)
				)
			);
		} catch (\Throwable) {
			return null;
		}
	}//end readObject()

	/**
	 * Whether an organisation may change a usage: it is the usage's consumer or one of its participants.
	 *
	 * @param array<string, mixed> $usage        The usage.
	 * @param string|null          $organisation The caller's active organisation.
	 *
	 * @return boolean
	 *
	 * @spec openspec/specs/derived-connections/spec.md#requirement-req-dcn-003-only-the-organisation-that-owns-the-usage-accepts-or-dismisses-its-suggestions
	 */
	#[Override]
	public function mayChange(array $usage, ?string $organisation): bool {
		if ($organisation === null || $organisation === '') {
			return false;
		}

		if (RelationRefs::ref(value: ($usage['consumer'] ?? null)) === $organisation) {
			return true;
		}

		return in_array($organisation, RelationRefs::refs(values: ($usage['participants'] ?? [])), true);
	}//end mayChange()

	/**
	 * The suggestions for a usage, each `{id, connection, name, otherModule,
	 * nationalProvision, type, direction, reason, draft, from}`.
	 *
	 * @param array<string, mixed> $usage The usage, as findUsage() returns it.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/derived-connections/spec.md#requirement-req-dcn-001-stackiq-suggests-the-known-connections-of-an-application-inside-the-organisations-landscape
	 * @spec openspec/specs/derived-connections/spec.md#requirement-req-dcn-002-a-replacing-usage-is-offered-the-connections-of-the-usage-it-replaces
	 */
	#[Override]
	public function suggestFor(array $usage): array {
		$module = RelationRefs::ref(value: ($usage['module'] ?? null));
		$organisation = RelationRefs::ref(value: ($usage['consumer'] ?? null));
		if ($module === null || $organisation === null) {
			return [];
		}

		$others = $this->otherUsages(usage: $usage, organisation: $organisation);

		// Carry-over first: a connection the older usage already had is offered
		// for that reason even when it also lies in the landscape (a national
		// provision always does), so the more specific reason wins the dedupe.
		$candidates = array_merge(
			$this->carryOverSuggestions(parts: ['usage' => $usage, 'module' => $module, 'others' => $others]),
			$this->landscapeSuggestions(module: $module, landscape: self::landscapeModules(others: $others))
		);
		return self::unseen(usage: $usage, candidates: $candidates);
	}//end suggestFor()

	/**
	 * The organisation's usages other than this one.
	 *
	 * @param array<string, mixed> $usage        The usage.
	 * @param string               $organisation The organisation that consumes it.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function otherUsages(array $usage, string $organisation): array {
		return array_values(
			array_filter(
				$this->search(type: 'usage', filters: ['consumer' => $organisation]),
				static fn (array $other): bool => ($other['id'] ?? null) !== ($usage['id'] ?? null)
			)
		);
	}//end otherUsages()

	/**
	 * The candidates, first one per id, without the connections the usage already has or dismissed.
	 *
	 * @param array<string, mixed>       $usage      The usage.
	 * @param list<array<string, mixed>> $candidates The candidate suggestions, the preferred reason first.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function unseen(array $usage, array $candidates): array {
		$skip = array_flip(
			array_merge(
				RelationRefs::refs(values: ($usage['koppelingen'] ?? [])),
				RelationRefs::refs(values: ($usage['dismissedConnectionSuggestions'] ?? []))
			)
		);
		$suggestions = [];
		foreach ($candidates as $suggestion) {
			if (isset($skip[$suggestion['id']]) === false && isset($suggestions[$suggestion['id']]) === false) {
				$suggestions[$suggestion['id']] = $suggestion;
			}
		}

		return array_values($suggestions);
	}//end unseen()

	/**
	 * Accept suggestions: existing connections join the usage's connections; a
	 * draft is created first, with status `in development`.
	 *
	 * @param array<string, mixed> $usage The usage.
	 * @param list<string>         $ids   The suggestion ids to accept; ids that are not current suggestions are ignored.
	 *
	 * @return list<string> The connection uuids added to the usage.
	 *
	 * @spec openspec/specs/derived-connections/spec.md#requirement-req-dcn-002-a-replacing-usage-is-offered-the-connections-of-the-usage-it-replaces
	 */
	#[Override]
	public function accept(array $usage, array $ids): array {
		$added = [];
		foreach ($this->chosen(usage: $usage, ids: $ids) as $suggestion) {
			$connection = $suggestion['connection'];
			if ($suggestion['draft'] === true) {
				$connection = $this->createDraft(draft: $suggestion['draftObject']);
			}

			$added[] = $connection;
		}

		if ($added !== []) {
			$usage['koppelingen'] = array_values(array_unique(array_merge(RelationRefs::refs(values: ($usage['koppelingen'] ?? [])), $added)));
			$this->saveUsage(usage: $usage);
		}

		return $added;
	}//end accept()

	/**
	 * Dismiss suggestions: their ids are kept on the usage so they are not suggested again.
	 *
	 * @param array<string, mixed> $usage The usage.
	 * @param list<string>         $ids   The suggestion ids to dismiss; ids that are not current suggestions are ignored.
	 *
	 * @return list<string> The ids dismissed.
	 *
	 * @spec openspec/specs/derived-connections/spec.md#requirement-req-dcn-001-stackiq-suggests-the-known-connections-of-an-application-inside-the-organisations-landscape
	 */
	#[Override]
	public function dismiss(array $usage, array $ids): array {
		$dismissed = array_map(static fn (array $suggestion): string => $suggestion['id'], $this->chosen(usage: $usage, ids: $ids));
		if ($dismissed !== []) {
			$usage['dismissedConnectionSuggestions'] = array_values(
				array_unique(array_merge(RelationRefs::refs(values: ($usage['dismissedConnectionSuggestions'] ?? [])), $dismissed))
			);
			$this->saveUsage(usage: $usage);
		}

		return $dismissed;
	}//end dismiss()

	/**
	 * The connections of the application whose other end the organisation uses, or that end at a national provision.
	 *
	 * @param string              $module    The usage's application.
	 * @param array<string, true> $landscape The applications the organisation's other usages use, as keys.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function landscapeSuggestions(string $module, array $landscape): array {
		$suggestions = [];
		foreach ($this->connectionsOf(module: $module) as $connection) {
			$otherEnd = $this->shape->otherEnd(connection: $connection, module: $module);
			// Without another application the connection counts when it ends at a national provision.
			$reached = isset($landscape[(string)$otherEnd]);
			if ($otherEnd === null) {
				$reached = (RelationRefs::ref(value: ($connection['nonMunicipalProvision'] ?? null)) !== null);
			}

			if ($reached === true) {
				$context = ['otherModule' => $otherEnd, 'reason' => self::REASON_SHARED_LANDSCAPE, 'from' => null];
				$suggestions[] = $this->shape->suggestion(connection: $connection, context: $context);
			}
		}

		return $suggestions;
	}//end landscapeSuggestions()

	/**
	 * The applications the organisation's other usages use, as keys.
	 *
	 * @param list<array<string, mixed>> $others The organisation's other usages.
	 *
	 * @return array<string, true>
	 */
	private static function landscapeModules(array $others): array {
		$landscape = [];
		foreach ($others as $other) {
			$landscape[(string)RelationRefs::ref(value: ($other['module'] ?? null))] = true;
		}

		unset($landscape['']);
		return $landscape;
	}//end landscapeModules()

	/**
	 * The connections of the organisation's usages this one replaces: the same
	 * application at another version, or an application whose planned
	 * replacement is this one, offered as drafts from the successor.
	 *
	 * @param array $parts Keyed by usage, module, others: The usage; The usage's application; The organisation's other usages.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/derived-connections/spec.md#requirement-req-dcn-002-a-replacing-usage-is-offered-the-connections-of-the-usage-it-replaces
	 */
	private function carryOverSuggestions(array $parts): array {
		$suggestions = [];
		foreach ($parts['others'] as $other) {
			$carry = self::carryFrom(other: $other, parts: $parts);
			if ($carry === null) {
				continue;
			}

			foreach ($this->connectionsByUuid(uuids: RelationRefs::refs(values: ($other['koppelingen'] ?? []))) as $connection) {
				$suggestions[] = $this->shape->carried(connection: $connection, carry: $carry);
			}
		}

		return array_values(array_filter($suggestions, static fn (?array $suggestion): bool => $suggestion !== null));
	}//end carryOverSuggestions()

	/**
	 * What carries over from another usage: its application, the successor (null for a new version of the same
	 * application) and its id. Null when the other usage is not replaced by this one.
	 *
	 * @param array<string, mixed> $other The organisation's other usage.
	 * @param array                $parts Keyed by usage and module: the usage and its application.
	 *
	 * @return array{replaced: string, successor: ?string, from: string}|null
	 */
	private static function carryFrom(array $other, array $parts): ?array {
		$sameApplication = self::isNewVersion(other: $other, parts: $parts);
		if ($sameApplication === false && RelationRefs::ref(value: ($other['plannedReplacement'] ?? null)) !== $parts['module']) {
			return null;
		}

		$successor = $parts['module'];
		if ($sameApplication === true) {
			$successor = null;
		}

		$replaced = (string)RelationRefs::ref(value: ($other['module'] ?? null));
		return ['replaced' => $replaced, 'successor' => $successor, 'from' => (string)($other['id'] ?? '')];
	}//end carryFrom()

	/**
	 * Whether another usage is the same application as this usage, at another version.
	 *
	 * @param array<string, mixed> $other The organisation's other usage.
	 * @param array                $parts Keyed by usage and module: the usage and its application.
	 *
	 * @return bool
	 */
	private static function isNewVersion(array $other, array $parts): bool {
		if (RelationRefs::ref(value: ($other['module'] ?? null)) !== $parts['module']) {
			return false;
		}

		return RelationRefs::ref(value: ($other['moduleVersion'] ?? null)) !== RelationRefs::ref(value: ($parts['usage']['moduleVersion'] ?? null));
	}//end isNewVersion()

	/**
	 * The current suggestions with the requested ids.
	 *
	 * @param array<string, mixed> $usage The usage.
	 * @param list<string>         $ids   The requested ids.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function chosen(array $usage, array $ids): array {
		$wanted = array_flip(array_map('strval', $ids));
		$chosen = [];
		foreach ($this->suggestFor(usage: $usage) as $suggestion) {
			if (isset($wanted[$suggestion['id']]) === true) {
				$chosen[] = $suggestion;
			}
		}

		return $chosen;
	}//end chosen()

	/**
	 * The readable connections with this application at either end.
	 *
	 * @param string $module The application.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function connectionsOf(string $module): array {
		$byId = [];
		foreach (['moduleA', 'moduleB'] as $end) {
			foreach ($this->search(type: 'connection', filters: [$end => $module]) as $connection) {
				$byId[(string)($connection['id'] ?? '')] = $connection;
			}
		}

		return array_values($byId);
	}//end connectionsOf()

	/**
	 * The readable connections with these uuids.
	 *
	 * @param list<string> $uuids The uuids.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function connectionsByUuid(array $uuids): array {
		$connections = [];
		foreach ($uuids as $uuid) {
			$connection = $this->findConnection(uuid: $uuid);
			if ($connection !== null) {
				$connections[] = $connection;
			}
		}

		return $connections;
	}//end connectionsByUuid()

	/**
	 * One readable connection with its uuid as `id`, or null when it cannot be read.
	 *
	 * @param string $uuid The connection uuid.
	 *
	 * @return array<string, mixed>|null
	 */
	private function findConnection(string $uuid): ?array {
		$connection = $this->readObject(type: 'connection', uuid: $uuid);
		if ($connection === null) {
			return null;
		}

		return ['id' => (string)$connection->getUuid()] + $connection->getObject();
	}//end findConnection()

	/**
	 * Objects of one type matching the filters, as arrays with their uuid as `id`, under the caller's RBAC.
	 *
	 * @param string               $type    `usage` or `connection`.
	 * @param array<string, mixed> $filters Property filters.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function search(string $type, array $filters): array {
		$query = $filters + [
			'@self' => [
				'register' => $this->config->getRegisterIdForObjectType($type),
				'schema' => $this->config->getSchemaIdForObjectType($type),
			],
			'_limit' => self::LIMIT,
		];
		$results = ($this->objects()->searchObjectsPaginated(query: $query)['results'] ?? []);

		return array_map(static fn (mixed $result): array => self::asRow(result: $result), array_values($results));
	}//end search()

	/**
	 * One search result as an array with its uuid as `id`.
	 *
	 * @param mixed $result A result: an array, or an object that serialises to one.
	 *
	 * @return array<string, mixed>
	 */
	private static function asRow(mixed $result): array {
		$row = $result;
		if (is_array($row) === false) {
			$row = $result->jsonSerialize();
		}

		$row['id'] = (string)($row['id'] ?? $row['@self']['id'] ?? $row['uuid'] ?? '');
		return $row;
	}//end asRow()

	/**
	 * Create a draft connection and answer its uuid.
	 *
	 * @param array<string, mixed> $draft The connection.
	 *
	 * @return string
	 */
	private function createDraft(array $draft): string {
		$created = $this->objects()->saveObject(
			object: $draft,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(
					register: $this->config->getRegisterIdForObjectType('connection'),
					schema: $this->config->getSchemaIdForObjectType('connection')
				))
		);

		return (string)$created->getUuid();
	}//end createDraft()

	/**
	 * Save the usage.
	 *
	 * @param array<string, mixed> $usage The usage, with its uuid as `id`.
	 *
	 * @return void
	 */
	private function saveUsage(array $usage): void {
		$uuid = (string)$usage['id'];
		unset($usage['id']);
		$this->objects()->saveObject(
			object: $usage,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(
						register: $this->config->getRegisterIdForObjectType('usage'),
						schema: $this->config->getSchemaIdForObjectType('usage')
					),
				uuid: $uuid
			)
		);
	}//end saveUsage()

	/**
	 * OpenRegister's object service.
	 *
	 * @return ObjectServiceInterface
	 *
	 * @throws RuntimeException When OpenRegister is not available.
	 */
	private function objects(): ObjectServiceInterface {
		$objects = $this->config->getObjectService();
		if ($objects === null) {
			throw new RuntimeException('OpenRegister is not available');
		}

		return $objects;
	}//end objects()
}//end class
