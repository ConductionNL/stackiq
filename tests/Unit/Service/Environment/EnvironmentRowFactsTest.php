<?php

/**
 * Tests for the pure reads of an environment row and a window.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Environment
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use DateTimeImmutable;
use OCA\Stackiq\Service\Environment\EnvironmentRowFacts;
use OCA\Stackiq\Service\Environment\EnvironmentSummaryService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EnvironmentRowFacts::class)]
#[UsesClass(EnvironmentSummaryService::class)]
final class EnvironmentRowFactsTest extends TestCase {

	/**
	 * Only a string is kept; anything else is an empty string.
	 *
	 * @return void
	 */
	public function testStringOrEmptyKeepsOnlyStrings(): void {
		$this->assertSame('acme', EnvironmentRowFacts::stringOrEmpty(value: 'acme'));
		$this->assertSame('', EnvironmentRowFacts::stringOrEmpty(value: 5));
		$this->assertSame('', EnvironmentRowFacts::stringOrEmpty(value: null));
	}//end testStringOrEmptyKeepsOnlyStrings()

	/**
	 * An app counts as enabled unless it says so otherwise, and an entry without an app id is skipped.
	 *
	 * @return void
	 */
	public function testEnabledAppIdsSkipsDisabledAndMalformedApps(): void {
		$environment = ['apps' => [
			['appId' => 'files'],
			['appId' => 'mail', 'enabled' => false],
			['appId' => 'talk', 'enabled' => true],
			['name' => 'no id'],
			'text',
		]];

		$this->assertSame(['files', 'talk'], EnvironmentRowFacts::enabledAppIds(environment: $environment));
		$this->assertSame([], EnvironmentRowFacts::enabledAppIds(environment: []));
	}//end testEnabledAppIdsSkipsDisabledAndMalformedApps()

	/**
	 * The user count is the reported integer, else 0.
	 *
	 * @return void
	 */
	public function testUserCountIsTheReportedIntegerOrZero(): void {
		$this->assertSame(12, EnvironmentRowFacts::userCount(environment: ['usersTotal' => 12]));
		$this->assertSame(0, EnvironmentRowFacts::userCount(environment: ['usersTotal' => '12']));
		$this->assertSame(0, EnvironmentRowFacts::userCount(environment: []));
	}//end testUserCountIsTheReportedIntegerOrZero()

	/**
	 * An event names an app only with a non-empty string app id.
	 *
	 * @return void
	 */
	public function testNamedAppNeedsANonEmptyString(): void {
		$this->assertSame('files', EnvironmentRowFacts::namedApp(event: ['appId' => 'files']));
		$this->assertNull(EnvironmentRowFacts::namedApp(event: ['appId' => '']));
		$this->assertNull(EnvironmentRowFacts::namedApp(event: ['appId' => 7]));
		$this->assertNull(EnvironmentRowFacts::namedApp(event: []));
	}//end testNamedAppNeedsANonEmptyString()

	/**
	 * A window is open when it names an environment and is planned (the default) or in progress.
	 *
	 * @return void
	 */
	public function testAWindowIsOpenWhenPlannedOrRunningOnAnEnvironment(): void {
		$this->assertTrue(EnvironmentRowFacts::isOpenOnEnvironment(window: ['environment' => 'prod']));
		$this->assertTrue(EnvironmentRowFacts::isOpenOnEnvironment(window: ['environment' => 'prod', 'status' => 'in progress']));
		$this->assertFalse(EnvironmentRowFacts::isOpenOnEnvironment(window: ['environment' => 'prod', 'status' => 'done']));
		$this->assertFalse(EnvironmentRowFacts::isOpenOnEnvironment(window: ['status' => 'planned']));
	}//end testAWindowIsOpenWhenPlannedOrRunningOnAnEnvironment()

	/**
	 * A named environment must be a non-empty string.
	 *
	 * @return void
	 */
	public function testANamedEnvironmentIsNotEmpty(): void {
		$this->assertTrue(EnvironmentRowFacts::isOpenOnNamedEnvironment(window: ['environment' => 'prod']));
		$this->assertFalse(EnvironmentRowFacts::isOpenOnNamedEnvironment(window: ['environment' => '']));
		$this->assertFalse(EnvironmentRowFacts::isOpenOnNamedEnvironment(window: ['environment' => 'prod', 'status' => 'cancelled']));
	}//end testANamedEnvironmentIsNotEmpty()

	/**
	 * A start is within the range from the earliest start up to, not including, the latest.
	 *
	 * @return void
	 */
	public function testAStartIsWithinFromUpToButNotUntil(): void {
		$from  = new DateTimeImmutable('2026-12-01');
		$until = new DateTimeImmutable('2026-12-10');

		$this->assertTrue(EnvironmentRowFacts::startsWithin(start: new DateTimeImmutable('2026-12-01'), range: ['from' => $from, 'until' => $until]));
		$this->assertFalse(EnvironmentRowFacts::startsWithin(start: new DateTimeImmutable('2026-12-10'), range: ['from' => $from, 'until' => $until]));
		$this->assertFalse(EnvironmentRowFacts::startsWithin(start: new DateTimeImmutable('2026-11-30'), range: ['from' => $from, 'until' => $until]));
		$this->assertTrue(EnvironmentRowFacts::startsWithin(start: new DateTimeImmutable('2030-01-01'), range: ['from' => $from, 'until' => null]));
		$this->assertFalse(EnvironmentRowFacts::startsWithin(start: null, range: ['from' => $from, 'until' => null]));
	}//end testAStartIsWithinFromUpToButNotUntil()

	/**
	 * The open releases are the distinct, sorted names of windows still planned or running.
	 *
	 * @return void
	 */
	public function testOpenReleasesAreDistinctSortedNames(): void {
		$windows = [
			['release' => 'v2', 'environment' => 'prod'],
			['release' => 'v1', 'environment' => 'test', 'status' => 'in progress'],
			['release' => 'v2', 'environment' => 'test'],
			['release' => 'v0', 'environment' => 'prod', 'status' => 'done'],
			['release' => '', 'environment' => 'prod'],
			['environment' => 'prod'],
		];

		$this->assertSame(['v1', 'v2'], EnvironmentRowFacts::openReleases(windows: $windows));
	}//end testOpenReleasesAreDistinctSortedNames()
}//end class
