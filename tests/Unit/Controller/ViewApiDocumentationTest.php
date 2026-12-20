<?php

/**
 * Tests that the hand-written View API documentation matches the routes and points to the generated documents.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/dashboard-views-api/spec.md
 * @spec openspec/changes/archive/2026-11-25-sharing-generated-api-docs/specs/generated-api-docs/spec.md#requirement-req-gad-003-the-hand-written-documentation-points-to-the-generated-documents
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use OCA\Stackiq\Controller\ApiDocumentationLink;
use OCA\Stackiq\Controller\ViewApiDocumentation;
use PHPUnit\Framework\TestCase;

/**
 * ViewApiDocumentation and ApiDocumentationLink.
 */
class ViewApiDocumentationTest extends TestCase {

	/**
	 * The app's routes, as "VERB url".
	 *
	 * @return list<string>
	 */
	private static function routes(): array {
		$routes = require __DIR__ . '/../../../appinfo/routes.php';
		$all = [];
		foreach ($routes as $group) {
			foreach ($group as $route) {
				if (is_array($route) === true && isset($route['url']) === true) {
					$all[] = strtoupper((string)($route['verb'] ?? 'GET')) . ' ' . $route['url'];
				}
			}
		}

		return $all;
	}//end routes()

	/**
	 * Every documented endpoint is a real route.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-views-api/spec.md
	 */
	public function testEveryDocumentedEndpointIsARoute(): void {
		$routes = self::routes();
		$documented = ViewApiDocumentation::DOCUMENTATION['endpoints'];

		$this->assertNotEmpty($documented);
		foreach ($documented as $endpoint) {
			$this->assertContains($endpoint['method'] . ' ' . $endpoint['path'], $routes, $endpoint['path'] . ' is routed');
			$this->assertStringStartsWith(ViewApiDocumentation::DOCUMENTATION['base_url'], $endpoint['path']);
		}
	}//end testEveryDocumentedEndpointIsARoute()

	/**
	 * Every endpoint with a path parameter documents it as required, and the include flags as optional booleans.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-views-api/spec.md
	 */
	public function testParametersMatchThePaths(): void {
		foreach (ViewApiDocumentation::DOCUMENTATION['endpoints'] as $endpoint) {
			$names = array_column($endpoint['parameters'], 'name');
			preg_match_all('/\{(\w+)\}/', $endpoint['path'], $pathParameters);
			foreach ($pathParameters[1] as $name) {
				$this->assertContains($name, $names, $endpoint['path'] . ' documents {' . $name . '}');
			}

			foreach ($endpoint['parameters'] as $parameter) {
				if (str_starts_with($parameter['name'], 'include_') === true) {
					$this->assertSame('boolean', $parameter['type']);
					$this->assertFalse($parameter['required']);
					continue;
				}

				$this->assertTrue($parameter['required'], $parameter['name'] . ' is a path parameter');
			}
		}
	}//end testParametersMatchThePaths()

	/**
	 * The hand-written documentation is marked deprecated and links the API documentation page and the OpenAPI document.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-sharing-generated-api-docs/specs/generated-api-docs/spec.md#requirement-req-gad-003-the-hand-written-documentation-points-to-the-generated-documents
	 */
	public function testItPointsToTheGeneratedDocuments(): void {
		$link = ViewApiDocumentation::DOCUMENTATION['documentation'];

		$this->assertSame(ApiDocumentationLink::LINK, $link);
		$this->assertSame('/apps/stackiq/api-docs', $link['page']);
		$this->assertSame('/apps/stackiq/api/openapi.json', $link['openapi']);
		$this->assertStringContainsString('deprecated', $link['note']);
		$this->assertContains('GET /api/openapi.json', self::routes(), 'the OpenAPI document is routed');

		$manifest = json_decode((string)file_get_contents(__DIR__ . '/../../../src/manifest.json'), true);
		$this->assertStringContainsString('"route": "/api-docs"', (string)json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), 'the documentation page exists');
	}//end testItPointsToTheGeneratedDocuments()

	/**
	 * The boolean formats list the same number of true and false spellings and examples use documented flags.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-views-api/spec.md
	 */
	public function testBooleanExamplesUseDocumentedFlags(): void {
		$formats = ViewApiDocumentation::DOCUMENTATION['boolean_parameter_formats'];
		$flags = [];
		foreach (ViewApiDocumentation::DOCUMENTATION['endpoints'] as $endpoint) {
			$flags = array_merge($flags, array_column($endpoint['parameters'], 'name'));
		}

		$this->assertCount(count($formats['accepted_true_values']), $formats['accepted_false_values']);
		foreach ($formats['examples'] as $example) {
			parse_str((string)parse_url($example, PHP_URL_QUERY), $query);
			foreach (array_keys($query) as $flag) {
				$this->assertContains($flag, $flags, $example);
			}
		}
	}//end testBooleanExamplesUseDocumentedFlags()
}//end class
