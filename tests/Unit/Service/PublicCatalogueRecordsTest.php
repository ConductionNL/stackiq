<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\PortfolioReportDerivation;
use OCA\Stackiq\Service\PublicCatalogueRecords;
use OCA\Stackiq\Service\SettingsService;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * REQ-PORT-005: the published applications as a public record list.
 */
final class PublicCatalogueRecordsTest extends TestCase {
	/** @var array<int, array<string, mixed>> */
	private array $queries = [];

	public function testTheListHoldsOnlyPublishedApplicationsWithSupplierAndLicence(): void {
		$entries = $this->records()->entries();

		self::assertSame([['id' => 'openzaak', 'title' => 'OpenZaak', 'subtitle' => 'Conduction · EUPL-1.2']], $entries);
		foreach ($this->queries as $query) {
			self::assertArrayHasKey('_limit', $query);
		}
	}//end testTheListHoldsOnlyPublishedApplicationsWithSupplierAndLicence()

	public function testARecordNamesTheReferenceComponents(): void {
		$record = $this->records()->record(id: 'openzaak');

		self::assertSame('OpenZaak', $record['title']);
		self::assertSame([['component' => 'Zaakregistratiecomponent']], $record['rows']);
		self::assertSame('Conduction', $record['summary'][0]['value']);
		self::assertSame('EUPL-1.2', $record['summary'][1]['value']);
	}//end testARecordNamesTheReferenceComponents()

	/**
	 * A supplier on the shared organisation is named from the register serving it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function testASharedSupplierIsNamedFromTheRegisterServingIt(): void {
		$entries = $this->records(organisationRegister: 12)->entries();

		self::assertSame(expected: 'Conduction · EUPL-1.2', actual: $entries[0]['subtitle']);
		$supplierQueries = array_values(array_filter($this->queries, static fn (array $query): bool => $query['@self']['schema'] === 21));
		self::assertCount(expectedCount: 1, haystack: $supplierQueries);
		self::assertSame(expected: 12, actual: $supplierQueries[0]['@self']['register']);
	}//end testASharedSupplierIsNamedFromTheRegisterServingIt()

	public function testAnUnpublishedApplicationHasNoRecord(): void {
		self::assertNull($this->records()->record(id: 'draft'));
		self::assertNull($this->records()->record(id: 'withdrawn'));
		self::assertNull($this->records()->record(id: 'future'));
	}//end testAnUnpublishedApplicationHasNoRecord()

	public function testPublishedMeansTheDateHasComeAndNoDepublicationHas(): void {
		$records = $this->records();
		$now = new DateTimeImmutable('2026-10-23T12:00:00+00:00');

		self::assertTrue($records->isPublished(module: ['publicationDate' => '2026-10-22T00:00:00+00:00'], now: $now));
		self::assertTrue($records->isPublished(module: ['publicationDate' => '2026-10-22T00:00:00+00:00', 'depublicationDate' => '2026-11-01T00:00:00+00:00'], now: $now));
		self::assertFalse($records->isPublished(module: ['publicationDate' => '2026-10-22T00:00:00+00:00', 'depublicationDate' => '2026-10-23T00:00:00+00:00'], now: $now));
		self::assertFalse($records->isPublished(module: ['publicationDate' => '2026-10-24T00:00:00+00:00'], now: $now));
		self::assertFalse($records->isPublished(module: [], now: $now));
	}//end testPublishedMeansTheDateHasComeAndNoDepublicationHas()

	public function testWithoutAModuleSchemaTheListIsEmptyAndNothingIsSearched(): void {
		self::assertSame([], $this->records(config: ['register' => '1', 'organisatie_schema' => '21'])->entries());
		self::assertSame([], $this->records(config: ['module_schema' => '22'])->entries());
		self::assertSame([], $this->queries);
	}//end testWithoutAModuleSchemaTheListIsEmptyAndNothingIsSearched()

	public function testAFailingSearchGivesAnEmptyListAndAWarning(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')
			->with('PublicCatalogueRecords: search failed', ['error' => 'index down']);

		self::assertSame([], $this->records(logger: $logger, failure: new \RuntimeException('index down'))->entries());
	}//end testAFailingSearchGivesAnEmptyListAndAWarning()

	/**
	 * @param int                  $organisationRegister The register the organisations are in.
	 * @param array<string, mixed> $config               The voorzieningen config.
	 * @param LoggerInterface|null $logger               The logger; null is a NullLogger.
	 * @param \Throwable|null      $failure              What every search throws; null searches the fixture.
	 */
	private function records(
		int $organisationRegister = 1,
		array $config = ['register' => '1', 'module_schema' => '22', 'organisatie_schema' => '21'],
		?LoggerInterface $logger = null,
		?\Throwable $failure = null
	): PublicCatalogueRecords {
		$modules = [
			['id' => 'openzaak', 'name' => 'OpenZaak', 'provider' => 'conduction', 'licence' => 'EUPL-1.2', 'referenceComponents' => [['id' => 'zrc']], 'publicationDate' => '2026-01-01T00:00:00+00:00'],
			['id' => 'draft', 'name' => 'Draft app', 'provider' => 'conduction'],
			['id' => 'withdrawn', 'name' => 'Old app', 'publicationDate' => '2025-01-01T00:00:00+00:00', 'depublicationDate' => '2026-01-01T00:00:00+00:00'],
			['id' => 'future', 'name' => 'Next app', 'publicationDate' => '2099-01-01T00:00:00+00:00'],
			// Published but without a name: a record without a title is left out of the list.
			['id' => 'nameless', 'name' => '  ', 'provider' => 'conduction', 'publicationDate' => '2026-01-01T00:00:00+00:00'],
		];
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('searchObjectsPaginated')->willReturnCallback(
			function (
				array $query,
				bool $_rbac=true,
				bool $_multitenancy=true,
				bool $deleted=false,
				?array $ids=null
			) use ($modules, $failure): array {
				if ($failure !== null) {
					throw $failure;
				}

				// The id selection travels beside the query (SearchSelection::fromQuery); fold it back for the assertions.
				if ($ids !== null) {
					$paging = ['_limit' => true, '_page' => true];
					$query  = array_diff_key($query, $paging) + ['id' => $ids] + array_intersect_key($query, $paging);
				}

				$this->queries[] = $query;
				$rows = match ($query['@self']['schema']) {
					22 => $modules,
					21 => [['id' => 'conduction', 'name' => 'Conduction']],
					30 => [['id' => 'zrc', 'name' => 'Zaakregistratiecomponent']],
				};
				if (isset($query['id']) === true) {
					$rows = array_values(array_filter($rows, static fn (array $row): bool => in_array($row['id'], $query['id'], true)));
				}

				return ['results' => $rows, 'total' => count($rows)];
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getVoorzieningenConfig')->willReturn($config);
		$settings->method('getAmefConfig')->willReturn(['register' => '2', 'element_schema' => '30']);
		$settings->method('getRegisterIdForObjectType')->with('organization')->willReturn($organisationRegister);
		$settings->method('getSchemaIdForObjectType')->with('organization')->willReturn(21);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new PublicCatalogueRecords($settings, $container, new PortfolioReportDerivation(), ($logger ?? new NullLogger()), $l10n);
	}//end records()
}//end class
