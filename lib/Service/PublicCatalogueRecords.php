<?php

/**
 * The published applications, as a public record list for the portal.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/portal-public-software-catalogue/specs/portal-contribution/spec.md#requirement-req-port-005-stackiq-offers-the-published-applications-as-a-public-record-list
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use DateTimeImmutable;
use OCA\Stackiq\Kernel\Contracts\PublicCatalogueRecordsInterface;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\IL10N;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Reads the published applications for a visitor without a session.
 *
 * What a visitor sees is decided here: only published applications, only plain
 * text. Portaliq reads it through the public record list the portal
 * contribution declares.
 *
 * @spec openspec/changes/portal-public-software-catalogue/specs/portal-contribution/spec.md#requirement-req-port-005-stackiq-offers-the-published-applications-as-a-public-record-list
 */
class PublicCatalogueRecords implements PublicCatalogueRecordsInterface {
	use ParsesStoredDates;

	/**
	 * The most applications the list reads.
	 */
	public const LIMIT = 500;

	/**
	 * Constructor.
	 *
	 * @param RegisterConfigReaderInterface $settingsService Resolves the register and schema ids.
	 * @param ContainerInterface $container Lazy OpenRegister lookups.
	 * @param PortfolioReportDerivation $relations Normalises results and relation ids.
	 * @param LoggerInterface $logger Logger.
	 * @param IL10N $l10n Translates the record's labels.
	 */
	public function __construct(
		private readonly RegisterConfigReaderInterface $settingsService,
		private readonly ContainerInterface $container,
		private readonly PortfolioReportDerivation $relations,
		private readonly LoggerInterface $logger,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The published applications as `{id, title, subtitle}`.
	 *
	 * @return list<array<string, string>> The entries.
	 *
	 * @spec openspec/changes/portal-public-software-catalogue/specs/portal-contribution/spec.md#requirement-req-port-005-stackiq-offers-the-published-applications-as-a-public-record-list
	 */
	#[Override]
	public function entries(): array {
		$now = new DateTimeImmutable();
		$modules = array_values(array_filter(
			$this->modules(filter: []),
			fn (array $module): bool => $this->isPublished(module: $module, now: $now)
		));
		$supplierIds = array_map(fn (array $module): string => $this->relations->resolveRelationId(value: $module['provider'] ?? null), $modules);
		$suppliers = $this->supplierNames(ids: $supplierIds);

		$entries = [];
		foreach ($modules as $module) {
			$id = $this->objectId(object: $module);
			$title = trim((string)($module['name'] ?? ''));
			if ($id === '' || $title === '') {
				continue;
			}

			$entries[] = [
				'id' => $id,
				'title' => $title,
				'subtitle' => $this->subtitle(module: $module, suppliers: $suppliers),
			];
		}

		return $entries;
	}//end entries()

	/**
	 * One published application, or null when it is not published.
	 *
	 * @param string $id The application id.
	 *
	 * @return array<string, mixed>|null `{title, subtitle, summary, columns, rows}`.
	 *
	 * @spec openspec/changes/portal-public-software-catalogue/specs/portal-contribution/spec.md#requirement-req-port-005-stackiq-offers-the-published-applications-as-a-public-record-list
	 */
	#[Override]
	public function record(string $id): ?array {
		$module = $this->modules(filter: ['id' => [$id]])[0] ?? null;
		if ($module === null || $this->isPublished(module: $module, now: new DateTimeImmutable()) === false) {
			return null;
		}

		return $this->publishedRecord(module: $module);
	}//end record()

	/**
	 * The public record of a published application.
	 *
	 * @param array<string, mixed> $module The application.
	 *
	 * @return array<string, mixed> `{title, subtitle, summary, columns, rows}`.
	 */
	private function publishedRecord(array $module): array {
		$summary = $this->recordSummary(module: $module);
		$rows = $this->componentRows(module: $module);

		return [
			'title' => (string)($module['name'] ?? ''),
			'subtitle' => (string)($module['shortDescription'] ?? ''),
			'summary' => $summary,
			'columns' => [['key' => 'component', 'label' => $this->l10n->t('Reference component')]],
			'rows' => $rows,
		];
	}//end publishedRecord()

	/**
	 * The supplier, licence and website of an application.
	 *
	 * @param array<string, mixed> $module The application.
	 *
	 * @return list<array{label: string, value: string}> The summary lines.
	 */
	private function recordSummary(array $module): array {
		$supplierId = $this->relations->resolveRelationId(value: $module['provider'] ?? null);
		$suppliers = $this->supplierNames(ids: [$supplierId]);

		return [
			['label' => $this->l10n->t('Supplier'), 'value' => $suppliers[$supplierId] ?? ''],
			['label' => $this->l10n->t('Licence'), 'value' => $this->licence(module: $module)],
			['label' => $this->l10n->t('Website'), 'value' => (string)($module['website'] ?? '')],
		];
	}//end recordSummary()

	/**
	 * One row per reference component of an application that has a name, in order.
	 *
	 * @param array<string, mixed> $module The application.
	 *
	 * @return list<array{component: string}> The rows.
	 */
	private function componentRows(array $module): array {
		$componentIds = array_map(
			fn (mixed $value): string => $this->relations->resolveRelationId(value: $value),
			(array)($module['referenceComponents'] ?? [])
		);
		$components = $this->componentNames(ids: $componentIds);

		$rows = [];
		foreach ($componentIds as $componentId) {
			if (isset($components[$componentId]) === true) {
				$rows[] = ['component' => $components[$componentId]];
			}
		}

		return $rows;
	}//end componentRows()

	/**
	 * Whether an application is published now.
	 *
	 * @param array<string, mixed> $module The application.
	 * @param DateTimeImmutable $now The moment.
	 *
	 * @return bool True when the publication date has come and no depublication date has.
	 *
	 * @spec openspec/changes/portal-public-software-catalogue/specs/portal-contribution/spec.md#requirement-req-port-005-stackiq-offers-the-published-applications-as-a-public-record-list
	 */
	public function isPublished(array $module, DateTimeImmutable $now): bool {
		$published = $this->storedDate(value: $module['publicationDate'] ?? null);
		if ($published === null || $published > $now) {
			return false;
		}

		$withdrawn = $this->storedDate(value: $module['depublicationDate'] ?? null);

		return $withdrawn === null || $withdrawn > $now;
	}//end isPublished()

	/**
	 * The modules, bounded, RBAC off: the publication rule above is the gate.
	 *
	 * @param array<string, mixed> $filter Extra query filters.
	 *
	 * @return list<array<string, mixed>> The modules, empty when the register is not configured or unreadable.
	 */
	private function modules(array $filter): array {
		$config = $this->settingsService->getVoorzieningenConfig();
		$registerId = (int)($config['register'] ?? 0);
		$schemaId = (int)($config['module_schema'] ?? 0);
		if ($registerId === 0 || $schemaId === 0) {
			return [];
		}

		return $this->search(query: ['@self' => ['register' => $registerId, 'schema' => $schemaId], '_limit' => self::LIMIT] + $filter);
	}//end modules()

	/**
	 * The names of the suppliers, by id.
	 *
	 * A supplier is an organisation, read from the register its schema lives in:
	 * the catalogue register while organisations are local, the register serving
	 * OpenRegister's shared organisation once they resolve to it (its name is the
	 * identity facet the shared organisation holds).
	 *
	 * @param array<int, string> $ids The organisation ids.
	 *
	 * @return array<string, string> Names by id.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function supplierNames(array $ids): array {
		return $this->names(
			ids: $ids,
			registerId: (int)($this->settingsService->getRegisterIdForObjectType('organization') ?? 0),
			schemaId: (int)($this->settingsService->getSchemaIdForObjectType('organization') ?? 0)
		);
	}//end supplierNames()

	/**
	 * The names of the GEMMA reference components, by id.
	 *
	 * @param array<int, string> $ids The component ids.
	 *
	 * @return array<string, string> Names by id.
	 */
	private function componentNames(array $ids): array {
		$config = $this->settingsService->getAmefConfig();

		return $this->names(ids: $ids, registerId: (int)($config['register'] ?? 0), schemaId: (int)($config['element_schema'] ?? 0));
	}//end componentNames()

	/**
	 * The names of related objects, by id.
	 *
	 * @param array<int, string> $ids        The ids.
	 * @param int                $registerId The register they live in, 0 when none is configured.
	 * @param int                $schemaId   Their schema, 0 when none is configured.
	 *
	 * @return array<string, string> Names by id.
	 */
	private function names(array $ids, int $registerId, int $schemaId): array {
		$ids = array_values(array_unique(array_filter($ids)));
		if ($ids === [] || $registerId === 0 || $schemaId === 0) {
			return [];
		}

		$names = [];
		foreach ($this->search(query: ['@self' => ['register' => $registerId, 'schema' => $schemaId], 'id' => $ids, '_limit' => count($ids)]) as $object) {
			$names[$this->objectId(object: $object)] = (string)($object['name'] ?? '');
		}

		return $names;
	}//end names()

	/**
	 * One bounded search; a failure reads as nothing found.
	 *
	 * @param array<string, mixed> $query The query.
	 *
	 * @return list<array<string, mixed>> The normalised results.
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchSelection is a stateless adapter between OpenRegister search signatures.
	 */
	private function search(array $query): array {
		try {
			$result = (new SearchSelection())->paginatedUnscoped(service: $this->container->get('OCA\OpenRegister\Service\ObjectService'), query: $query);
		} catch (\Throwable $e) {
			$this->logger->warning('PublicCatalogueRecords: search failed', ['error' => $e->getMessage()]);
			return [];
		}

		return array_values($this->relations->normalizeResults(results: $result['results'] ?? []));
	}//end search()

	/**
	 * The line under an application's name: supplier and licence.
	 *
	 * @param array<string, mixed> $module The application.
	 * @param array<string, string> $suppliers Supplier names by id.
	 *
	 * @return string The subtitle.
	 */
	private function subtitle(array $module, array $suppliers): string {
		$supplier = $suppliers[$this->relations->resolveRelationId(value: $module['provider'] ?? null)] ?? '';

		return implode(' · ', array_filter([$supplier, $this->licence(module: $module)]));
	}//end subtitle()

	/**
	 * The open source licence, or the licence type.
	 *
	 * @param array<string, mixed> $module The application.
	 *
	 * @return string The licence.
	 */
	private function licence(array $module): string {
		$licence = trim((string)($module['licence'] ?? ''));
		if ($licence !== '') {
			return $licence;
		}

		return trim((string)($module['licentietype'] ?? ''));
	}//end licence()

	/**
	 * An object's id.
	 *
	 * @param array<string, mixed> $object The object.
	 *
	 * @return string The id.
	 */
	private function objectId(array $object): string {
		return $this->relations->resolveRelationId(value: $object['id'] ?? ($object['@self']['id'] ?? null));
	}//end objectId()
}//end class
