<?php

/**
 * Tests for SuggestionShape: a connection as a suggestion, and as a carried-over draft.
 *
 * @category Tests
 * @package  OCA\Stackiq\Tests\Unit\Service\ConnectionSuggestion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/derived-connections/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\ConnectionSuggestion;

use OCA\Stackiq\Service\ConnectionSuggestion\SuggestionShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SuggestionShape.
 */
#[CoversClass(SuggestionShape::class)]
#[UsesClass(\OCA\Stackiq\Service\RelationRefs::class)]
class SuggestionShapeTest extends TestCase {

	/**
	 * A connection from application A to application B, with a national provision.
	 *
	 * @var array<string, mixed>
	 */
	private const CONNECTION = [
		'id' => 'c-1',
		'name' => 'Zaken to DMS',
		'type' => 'api',
		'dataExchangeDirection' => 'both',
		'nonMunicipalProvision' => 'prov-1',
		'integrationType' => 'rest',
		'moduleA' => 'app-a',
		'moduleB' => 'app-b',
		'description' => 'not copied into a draft',
	];

	/**
	 * The shape under test.
	 *
	 * @var SuggestionShape
	 */
	private SuggestionShape $shape;

	/**
	 * Create the shape.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->shape = new SuggestionShape();
	}//end setUp()

	/**
	 * A suggestion carries the connection's fields and the given context, and is not a draft.
	 *
	 * @return void
	 */
	public function testSuggestionCarriesTheConnectionAndItsContext(): void {
		$suggestion = $this->shape->suggestion(
			connection: self::CONNECTION,
			context: ['otherModule' => 'app-b', 'reason' => 'shared-landscape', 'from' => null]
		);

		self::assertSame(
			[
				'id' => 'c-1',
				'connection' => 'c-1',
				'name' => 'Zaken to DMS',
				'otherModule' => 'app-b',
				'nationalProvision' => 'prov-1',
				'type' => 'api',
				'direction' => 'both',
				'reason' => 'shared-landscape',
				'draft' => false,
				'from' => null,
			],
			$suggestion
		);
	}//end testSuggestionCarriesTheConnectionAndItsContext()

	/**
	 * The other end is B seen from A, A seen from B, and A for an application at neither end.
	 *
	 * @return void
	 */
	public function testOtherEndAndEndOf(): void {
		self::assertSame('app-b', $this->shape->otherEnd(connection: self::CONNECTION, module: 'app-a'));
		self::assertSame('app-a', $this->shape->otherEnd(connection: self::CONNECTION, module: 'app-b'));
		self::assertSame('app-a', $this->shape->otherEnd(connection: self::CONNECTION, module: 'app-x'));

		self::assertSame('moduleA', $this->shape->endOf(connection: self::CONNECTION, module: 'app-a'));
		self::assertSame('moduleB', $this->shape->endOf(connection: self::CONNECTION, module: 'app-b'));
		self::assertNull($this->shape->endOf(connection: self::CONNECTION, module: 'app-x'));
	}//end testOtherEndAndEndOf()

	/**
	 * For a new version of the same application the connection carries over as it is.
	 *
	 * @return void
	 */
	public function testCarriedForTheSameApplicationIsTheConnectionItself(): void {
		$suggestion = $this->shape->carried(
			connection: self::CONNECTION,
			carry: ['replaced' => 'app-a', 'successor' => null, 'from' => 'usage-old']
		);

		self::assertNotNull($suggestion);
		self::assertSame('c-1', $suggestion['id']);
		self::assertSame('c-1', $suggestion['connection']);
		self::assertSame('app-b', $suggestion['otherModule']);
		self::assertSame(SuggestionShape::REASON_CARRY_OVER, $suggestion['reason']);
		self::assertSame('usage-old', $suggestion['from']);
		self::assertFalse($suggestion['draft']);
		self::assertArrayNotHasKey('draftObject', $suggestion);
	}//end testCarriedForTheSameApplicationIsTheConnectionItself()

	/**
	 * For a successor the connection becomes a draft in which the successor takes the replaced end.
	 *
	 * @return void
	 */
	public function testCarriedForASuccessorIsADraftOnTheSuccessor(): void {
		$suggestion = $this->shape->carried(
			connection: self::CONNECTION,
			carry: ['replaced' => 'app-b', 'successor' => 'app-new', 'from' => 'usage-old']
		);

		self::assertNotNull($suggestion);
		self::assertSame('draft:c-1', $suggestion['id']);
		self::assertNull($suggestion['connection']);
		self::assertTrue($suggestion['draft']);
		self::assertSame('app-a', $suggestion['otherModule']);
		self::assertSame(
			[
				'name' => 'Zaken to DMS',
				'type' => 'api',
				'dataExchangeDirection' => 'both',
				'nonMunicipalProvision' => 'prov-1',
				'integrationType' => 'rest',
				'moduleA' => 'app-a',
				'moduleB' => 'app-new',
				'status' => 'in development',
				'longDescription' => 'Carried over from connection Zaken to DMS (c-1).',
			],
			$suggestion['draftObject']
		);
	}//end testCarriedForASuccessorIsADraftOnTheSuccessor()

	/**
	 * A connection that does not touch the replaced application does not carry over to a successor.
	 *
	 * @return void
	 */
	public function testCarriedForASuccessorRefusesAConnectionOffTheReplacedApplication(): void {
		self::assertNull(
			$this->shape->carried(
				connection: self::CONNECTION,
				carry: ['replaced' => 'app-x', 'successor' => 'app-new', 'from' => 'usage-old']
			)
		);
	}//end testCarriedForASuccessorRefusesAConnectionOffTheReplacedApplication()

	/**
	 * Called directly, asDraft moves the replaced end to the successor, and refuses a connection off that application.
	 *
	 * @return void
	 */
	public function testAsDraftMovesTheReplacedEnd(): void {
		$draft = $this->shape->asDraft(
			connection: self::CONNECTION,
			carry: ['replaced' => 'app-a', 'successor' => 'app-new', 'from' => 'usage-old']
		);

		self::assertNotNull($draft);
		self::assertSame('draft:c-1', $draft['id']);
		self::assertSame('app-b', $draft['otherModule']);
		self::assertSame('usage-old', $draft['from']);
		self::assertSame('app-new', $draft['draftObject']['moduleA']);
		self::assertSame('app-b', $draft['draftObject']['moduleB']);

		self::assertNull(
			$this->shape->asDraft(
				connection: self::CONNECTION,
				carry: ['replaced' => 'app-x', 'successor' => 'app-new', 'from' => 'usage-old']
			)
		);
	}//end testAsDraftMovesTheReplacedEnd()
}//end class
