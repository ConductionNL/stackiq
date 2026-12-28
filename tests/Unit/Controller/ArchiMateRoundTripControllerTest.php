<?php

/**
 * The admin route that answers the last ArchiMate round-trip check.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/archimate-round-trip-check/spec.md#requirement-req-art-005-the-data-tab-shall-show-the-last-round-trip-check
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use OCA\Stackiq\Controller\ArchiMateRoundTripController;
use OCA\Stackiq\Service\ArchiMate\LastRoundTripCheck;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\IAppConfig;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\Stackiq\Controller\ArchiMateRoundTripController::class)]
#[UsesClass(\OCA\Stackiq\Service\AppConfigJson::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\LastRoundTripCheck::class)]
final class ArchiMateRoundTripControllerTest extends TestCase {

	/**
	 * The controller over a stored value.
	 *
	 * @param string $stored The stored last check.
	 *
	 * @return ArchiMateRoundTripController
	 */
	private function controller(string $stored = ''): ArchiMateRoundTripController {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturn($stored);

		return new ArchiMateRoundTripController(
			appName: 'stackiq',
			request: $this->createMock(originalClassName: IRequest::class),
			lastCheck: new LastRoundTripCheck(config: $config)
		);
	}//end controller()

	/**
	 * The route is admin-only: no attribute or annotation lets anyone else in.
	 *
	 * @return void
	 */
	public function testOnlyAnAdminMayReadTheLastCheck(): void {
		$method = new ReflectionMethod(objectOrMethod: ArchiMateRoundTripController::class, method: 'last');

		$this->assertSame(expected: [], actual: $method->getAttributes(name: NoAdminRequired::class));
		$this->assertSame(expected: [], actual: $method->getAttributes(name: PublicPage::class));
		$this->assertStringNotContainsString(needle: '@NoAdminRequired', haystack: (string) $method->getDocComment());
		$this->assertStringNotContainsString(needle: '@PublicPage', haystack: (string) $method->getDocComment());
	}//end testOnlyAnAdminMayReadTheLastCheck()

	/**
	 * Before any check an admin reads `last: null`.
	 *
	 * @return void
	 */
	public function testAnAdminReadsNullBeforeAnyCheck(): void {
		$response = $this->controller()->last();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['success' => true, 'last' => null], actual: $response->getData());
	}//end testAnAdminReadsNullBeforeAnyCheck()

	/**
	 * An admin reads the stored last check.
	 *
	 * @return void
	 */
	public function testAnAdminReadsTheLastCheck(): void {
		$stored = '{"imported":true,"lossless":true,"categories":{},"fileName":"model.xml","checkedAt":"2026-10-02T09:41:00+00:00"}';

		$data = $this->controller(stored: $stored)->last()->getData();

		$this->assertSame(expected: 'model.xml', actual: $data['last']['fileName']);
		$this->assertSame(expected: '2026-10-02T09:41:00+00:00', actual: $data['last']['checkedAt']);
	}//end testAnAdminReadsTheLastCheck()
}//end class
