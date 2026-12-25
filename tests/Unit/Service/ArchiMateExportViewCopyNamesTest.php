<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ArchiMateExportService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A copied view is named after its "Titel view SWC" property, or after the original view,
 * followed by the organisation's full name.
 *
 * @spec openspec/specs/org-archimate-export/spec.md
 */
#[CoversClass(ArchiMateExportService::class)]
final class ArchiMateExportViewCopyNamesTest extends TestCase {
	/**
	 * Copy one view for an organisation and return the copy's name.
	 *
	 * @param array  $view    The original view XML data.
	 * @param string $orgName The organisation name.
	 *
	 * @return string The copied view's name.
	 */
	private function copiedName(array $view, string $orgName): string {
		$service = (new ReflectionClass(ArchiMateExportService::class))->newInstanceWithoutConstructor();
		$logger  = new ReflectionClass(ArchiMateExportService::class);
		$prop    = $logger->getProperty('logger');
		$prop->setAccessible(true);
		$prop->setValue($service, new \Psr\Log\NullLogger());
		$method = new ReflectionMethod($service, 'copyAndEnrichViews');
		$method->setAccessible(true);

		$copies = $method->invoke(
			$service,
			[
				'baseObjects'     => [['section' => 'view', 'identifier' => 'id-1', 'xml' => $view]],
				'orgName'         => $orgName,
				'appElements'     => [],
				'relationships'   => [],
				'sourcePropDefId' => 'pd-bron',
			]
		);

		$this->assertCount(1, $copies);
		return $copies[0]['xml']['name']['_value'];
	}

	/**
	 * A view with a "Titel view SWC" property.
	 *
	 * @return array The view XML data.
	 */
	private function titledView(): array {
		return [
			'_identifier' => 'id-1',
			'name'        => ['_value' => 'BBN poster'],
			'properties'  => ['property' => ['_propertyDefinitionRef' => 'pd-1', 'name' => 'Titel view SWC', 'value' => ['_value' => 'Applicatieservices bestuur']]],
		];
	}

	public function testTheTitelViewSwcPropertyNamesTheCopyWithTheOrganisation(): void {
		$this->assertSame('Applicatieservices bestuur Zeist', $this->copiedName($this->titledView(), 'Zeist'));
	}

	public function testAViewWithoutTheTitleFallsBackToItsOwnName(): void {
		$view = ['_identifier' => 'id-1', 'name' => ['_value' => 'BBN poster']];

		$this->assertSame('BBN poster Zeist', $this->copiedName($view, 'Zeist'));
	}

	public function testALongOrganisationNameIsNotTruncated(): void {
		$this->assertSame(
			'Applicatieservices bestuur Samenwerkingsverband Regio Eindhoven',
			$this->copiedName($this->titledView(), 'Samenwerkingsverband Regio Eindhoven')
		);
	}
}
