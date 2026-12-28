<?php

/**
 * The organisation export's file name carries only safe characters.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ArchiMateService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Which characters of an organisation name reach the export's file name.
 *
 * @spec openspec/specs/org-archimate-export/spec.md#scenario-file-name-sanitizes-special-characters-in-organization-name
 */
class ArchiMateExportFileNameTest extends TestCase {

	/**
	 * The file name part for a name.
	 *
	 * @param string $name The organisation name.
	 *
	 * @return string The part.
	 */
	private function part(string $name): string {
		$method = new ReflectionMethod(objectOrMethod: ArchiMateService::class, method: 'fileNamePart');

		return $method->invoke(null, $name);

	}//end part()

	/**
	 * Spaces become underscores and apostrophes, slashes and quotes are dropped.
	 *
	 * @return void
	 */
	public function testSpecialCharactersAreDropped(): void {
		self::assertSame(expected: 'Gemeente_s-Hertogenbosch', actual: $this->part(name: "Gemeente 's-Hertogenbosch"));
		self::assertSame(expected: 'Zuid_Noord', actual: $this->part(name: 'Zuid /Noord"'));
		self::assertSame(expected: 'Gemeente_Test', actual: $this->part(name: 'Gemeente Test'));

	}//end testSpecialCharactersAreDropped()

	/**
	 * Letters with accents stay, and a name with nothing usable gets a fixed part.
	 *
	 * @return void
	 */
	public function testLettersWithAccentsStayAndAnEmptyNameGetsAFixedPart(): void {
		self::assertSame(expected: 'Zoëterwoude', actual: $this->part(name: 'Zoëterwoude'));
		self::assertSame(expected: 'organisation', actual: $this->part(name: "'/\""));
		self::assertSame(expected: 'organisation', actual: $this->part(name: ''));

	}//end testLettersWithAccentsStayAndAnEmptyNameGetsAFixedPart()

}//end class
