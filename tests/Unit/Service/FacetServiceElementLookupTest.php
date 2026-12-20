<?php

/**
 * Stackiq FacetService element lookup test
 *
 * A module's referenceComponents holds element uuids (a relation field) or,
 * for an inline or imported link, ArchiMate identifiers. The lookup answers
 * both kinds.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/stackiq
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ArchiMateService;
use OCA\Stackiq\Service\FacetService;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCA\Stackiq\Service\ViewQueryBuilder;
use OCP\ICacheFactory;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Element lookup by uuid and by ArchiMate identifier.
 *
 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-endpoint-returns-gemma-dimension-counts
 */
class FacetServiceElementLookupTest extends TestCase {

	private const UUID = '0b6f6a52-7c1e-4b55-9b4b-3a3c1f6f2d11';

	/**
	 * An element found by uuid is answered under its uuid and its identifier;
	 * one found by identifier only under its identifier; uuids and identifiers
	 * are asked for in separate queries.
	 *
	 * @return void
	 */
	public function testElementsAreKeyedByUuidAndByIdentifier(): void {
		$queries = [];
		$archiMate = $this->createMock(ArchiMateService::class);
		$archiMate->method('getElementObjects')->willReturnCallback(
			static function (array $query) use (&$queries): array {
				$queries[] = $query;
				if (isset($query['_ids']) === true) {
					return [['@self' => ['id' => self::UUID], 'identifier' => 'id-by-uuid', 'name' => 'Zaakregistratie']];
				}

				return [['identifier' => 'id-plain', 'name' => 'Documentbeheer']];
			}
		);

		$service = new FacetService(
			$this->createMock(ContainerInterface::class),
			$this->createMock(CatalogueLocator::class),
			$archiMate,
			new ViewQueryBuilder(),
			$this->createMock(IUserSession::class),
			$this->createMock(LoggerInterface::class),
			$this->createMock(ICacheFactory::class)
		);

		$method = new \ReflectionMethod(FacetService::class, 'resolveElementsByIdentifier');
		$method->setAccessible(true);
		$found = $method->invoke($service, [self::UUID, 'id-plain']);

		$this->assertSame(['id-plain', self::UUID, 'id-by-uuid'], array_keys($found));
		$this->assertSame('Zaakregistratie', $found[self::UUID]['name']);
		$this->assertSame($found[self::UUID], $found['id-by-uuid']);
		$this->assertSame('Documentbeheer', $found['id-plain']['name']);
		$this->assertSame(['id-plain'], $queries[0]['identifier']);
		$this->assertSame([self::UUID], $queries[1]['_ids']);
	}//end testElementsAreKeyedByUuidAndByIdentifier()
}//end class
