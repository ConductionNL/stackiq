<?php

/**
 * The stored last ArchiMate round-trip check.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\ArchiMate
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

namespace OCA\Stackiq\Tests\Unit\Service\ArchiMate;

use DateTimeImmutable;
use OCA\Stackiq\Service\ArchiMate\LastRoundTripCheck;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Stackiq\Service\ArchiMate\LastRoundTripCheck::class)]
#[UsesClass(\OCA\Stackiq\Service\AppConfigJson::class)]
final class LastRoundTripCheckTest extends TestCase {

	/**
	 * The app configuration double, backed by one stored value.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $config;

	/**
	 * The stored value.
	 *
	 * @var string
	 */
	private string $stored = '';

	/**
	 * A config double whose writes are read back.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->stored = '';
		$this->config = $this->createMock(originalClassName: IAppConfig::class);
		$this->config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->assertSame(expected: 'stackiq', actual: $app);
				$this->assertSame(expected: LastRoundTripCheck::CONFIG_KEY, actual: $key);
				$this->stored = $value;
				return true;
			}
		);
		$this->config->method('getValueString')->willReturnCallback(
			fn (): string => $this->stored
		);
	}//end setUp()

	/**
	 * Before any check the last check is null.
	 *
	 * @return void
	 */
	public function testNoCheckReadsNull(): void {
		$this->assertNull(actual: (new LastRoundTripCheck(config: $this->config))->read());
	}//end testNoCheckReadsNull()

	/**
	 * A recorded report reads back with its file name and time, without the success flag.
	 *
	 * @return void
	 */
	public function testARecordedReportReadsBackWithFileAndTime(): void {
		$store = new LastRoundTripCheck(config: $this->config);
		$report = [
			'success' => true,
			'mode' => 'before-import',
			'imported' => true,
			'lossless' => false,
			'categories' => ['elements' => ['source' => 28500, 'result' => 28497, 'missing' => 3, 'extra' => 0, 'changed' => 0, 'examples' => []]],
		];

		$stored = $store->record(report: $report, fileName: 'GEMMA-2026-09.xml', checkedAt: new DateTimeImmutable('2026-10-02T09:41:00+00:00'));

		$this->assertSame(expected: 'GEMMA-2026-09.xml', actual: $stored['fileName']);
		$this->assertSame(expected: '2026-10-02T09:41:00+00:00', actual: $stored['checkedAt']);
		$this->assertArrayNotHasKey(key: 'success', array: $stored);
		$this->assertSame(expected: $stored, actual: $store->read());
		$this->assertSame(expected: 3, actual: $store->read()['categories']['elements']['missing']);
	}//end testARecordedReportReadsBackWithFileAndTime()

	/**
	 * At most ten examples per category are kept.
	 *
	 * @return void
	 */
	public function testAtMostTenExamplesPerCategoryAreKept(): void {
		$examples = [];
		for ($i = 0; $i < 50; $i++) {
			$examples[] = ['kind' => 'missing', 'identifier' => 'id-' . $i];
		}

		$stored = (new LastRoundTripCheck(config: $this->config))->record(
			report: ['imported' => true, 'categories' => ['elements' => ['source' => 50, 'missing' => 50, 'examples' => $examples]]],
			fileName: 'model.xml',
			checkedAt: new DateTimeImmutable('2026-11-30T12:00:00+00:00')
		);

		$this->assertCount(expectedCount: LastRoundTripCheck::MAX_EXAMPLES, haystack: $stored['categories']['elements']['examples']);
		$this->assertSame(expected: 'id-0', actual: $stored['categories']['elements']['examples'][0]['identifier']);
	}//end testAtMostTenExamplesPerCategoryAreKept()

	/**
	 * A not-imported answer is kept as it is.
	 *
	 * @return void
	 */
	public function testANotImportedAnswerIsKept(): void {
		$store = new LastRoundTripCheck(config: $this->config);

		$store->record(
			report: ['mode' => 'against-imported', 'imported' => false, 'message' => 'This model is not imported.'],
			fileName: 'other.xml',
			checkedAt: new DateTimeImmutable('2026-11-30T12:00:00+00:00')
		);

		$this->assertFalse(condition: $store->read()['imported']);
	}//end testANotImportedAnswerIsKept()

	/**
	 * A value that is not a stored check reads as null.
	 *
	 * @return void
	 */
	public function testABrokenValueReadsNull(): void {
		$store = new LastRoundTripCheck(config: $this->config);

		$this->stored = '{not json';
		$this->assertNull(actual: $store->read());

		$this->stored = '{"imported":true}';
		$this->assertNull(actual: $store->read());
	}//end testABrokenValueReadsNull()
}//end class
