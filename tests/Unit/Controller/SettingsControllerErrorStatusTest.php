<?php

/**
 * The HTTP status the settings controller gives an error message.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/settings-admin-controller/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use OCA\Stackiq\Controller\SettingsController;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Pins the message-to-status table: configuration 400, not found 404, validation 422, anything else 500.
 */
class SettingsControllerErrorStatusTest extends TestCase {

	/**
	 * Messages and the status each one gets, one per phrase of the table.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function messages(): array {
		return [
			'not configured' => ['Register is not configured', 400],
			'missing configuration' => ['Missing Configuration for AMEF', 400],
			'invalid configuration' => ['Invalid configuration value', 400],
			'file not found' => ['File not found: model.xml', 404],
			'not found' => ['Schema not found', 404],
			'missing file' => ['Missing file in the upload', 404],
			'validation' => ['Validation failed on node 3', 422],
			'invalid xml' => ['Invalid XML at line 4', 422],
			'parsing error' => ['Parsing error in the model', 422],
			'malformed' => ['Malformed identifier', 422],
			'could not be parsed' => ['The file could not be parsed', 422],
			'anything else' => ['Connection reset', 500],
			'empty' => ['', 500],
			'configuration wins over not found' => ['Register not configured and not found', 400],
			'not found wins over validation' => ['Validation target not found', 404],
		];
	}//end messages()

	/**
	 * Each phrase gives its status.
	 *
	 * @param string $message  The error message.
	 * @param int    $expected The expected HTTP status.
	 *
	 * @return void
	 *
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('messages')]
	public function testAMessageGetsTheStatusOfItsPhrase(string $message, int $expected): void {
		$reflection = new ReflectionClass(SettingsController::class);
		$controller = $reflection->newInstanceWithoutConstructor();
		$method     = $reflection->getMethod('getHttpStatusForErrorMessage');
		$method->setAccessible(true);

		$this->assertSame($expected, $method->invoke($controller, $message));
	}//end testAMessageGetsTheStatusOfItsPhrase()
}//end class
