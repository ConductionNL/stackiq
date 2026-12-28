<?php

/**
 * Tests for the description of a federation pull.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/adopt-connection-registry/specs/admin-integrations/spec.md#requirement-req-stackiq-conn-002-a-save-asks-integriq-to-look-again-and-a-run-reports-what-it-met
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ConnectionReportService;
use OCA\Stackiq\Service\FederationPullDescription;
use OCA\Stackiq\Service\ReportText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * What a federation pull says about the connection, and the text helpers it uses.
 *
 *
 * @spec openspec/changes/adopt-connection-registry/specs/admin-integrations/spec.md#requirement-req-stackiq-conn-002-a-save-asks-integriq-to-look-again-and-a-run-reports-what-it-met
 */
#[CoversClass(\OCA\Stackiq\Service\FederationPullDescription::class)]
#[CoversClass(\OCA\Stackiq\Service\ReportText::class)]
final class FederationPullDescriptionTest extends TestCase {

	/**
	 * Federation switched off says nothing.
	 *
	 * @return void
	 */
	public function testAPullBlockedBecauseFederationIsOffSaysNothing(): void {
		$pull = ['ok' => false, 'reason' => ConnectionReportService::PULL_REASON_SWITCHED_OFF];

		$this->assertNull((new FederationPullDescription())->describe(pull: $pull));
	}//end testAPullBlockedBecauseFederationIsOffSaysNothing()

	/**
	 * A missing OpenCatalogi is reported as unavailable.
	 *
	 * @return void
	 */
	public function testAMissingOpenCatalogiIsUnavailable(): void {
		$pull = ['ok' => false, 'reason' => 'OpenCatalogi unavailable'];

		$this->assertSame(
			['unavailable', 'Federation needs the OpenCatalogi app, and it is not installed.'],
			(new FederationPullDescription())->describe(pull: $pull)
		);
	}//end testAMissingOpenCatalogiIsUnavailable()

	/**
	 * Any other failure is an error that carries the trimmed reason; no reason at all still says it failed.
	 *
	 * @return void
	 */
	public function testAnyOtherFailureIsAnErrorWithTheTrimmedReason(): void {
		$describe = new FederationPullDescription();

		$this->assertSame(
			['error', 'The last federation pull failed: timeout'],
			$describe->describe(pull: ['ok' => false, 'reason' => '  timeout  '])
		);
		$this->assertSame(
			['error', 'The last federation pull failed: '],
			$describe->describe(pull: [])
		);
	}//end testAnyOtherFailureIsAnErrorWithTheTrimmedReason()

	/**
	 * A pull with no peers says none is added yet.
	 *
	 * @return void
	 */
	public function testAPullWithoutPeersSaysNoneIsAdded(): void {
		$this->assertSame(
			['unconfigured', 'Federation is on, and no peer catalog is added yet.'],
			(new FederationPullDescription())->describe(pull: ['ok' => true, 'peers' => []])
		);
		$this->assertSame(
			['unconfigured', 'Federation is on, and no peer catalog is added yet.'],
			(new FederationPullDescription())->describe(pull: ['ok' => true])
		);
	}//end testAPullWithoutPeersSaysNoneIsAdded()

	/**
	 * One answering peer is singular, several are counted.
	 *
	 * @return void
	 */
	public function testAnsweringPeersAreSingularOrCounted(): void {
		$describe = new FederationPullDescription();
		$one      = $describe->describe(pull: ['ok' => true, 'peers' => [['ok' => true, 'peer' => 'https://a.example']]]);
		$three    = $describe->describe(
			pull: ['ok' => true, 'peers' => [['ok' => true], ['ok' => true], ['ok' => true]]]
		);

		$this->assertSame(['configured', 'The peer catalog answered the last pull.'], $one);
		$this->assertSame(['configured', 'All 3 peer catalogs answered the last pull.'], $three);
	}//end testAnsweringPeersAreSingularOrCounted()

	/**
	 * Some peers failing is limited and names the first failed peer by host only.
	 *
	 * @return void
	 */
	public function testSomePeersFailingIsLimitedAndNamesTheFirstHostOnly(): void {
		$pull = [
			'ok'    => true,
			'peers' => [
				['ok' => true, 'peer' => 'https://good.example/api'],
				['ok' => false, 'peer' => 'https://user:secret@bad.example:8443/path?token=1', 'reason' => 'connection refused'],
				['ok' => false, 'peer' => 'https://worse.example', 'reason' => 'second failure'],
			],
		];

		$this->assertSame(
			['limited', '1 of 3 peer catalogs answered the last pull. bad.example did not: connection refused'],
			(new FederationPullDescription())->describe(pull: $pull)
		);
	}//end testSomePeersFailingIsLimitedAndNamesTheFirstHostOnly()

	/**
	 * Every peer failing is an error, and a peer without a usable URL is called "A peer".
	 *
	 * @return void
	 */
	public function testEveryPeerFailingIsAnErrorAndAPeerWithoutUrlIsAPeer(): void {
		$pull = ['ok' => true, 'peers' => [['ok' => false, 'reason' => 'gone'], ['ok' => false, 'peer' => 'no-host', 'reason' => 'x']]];

		$this->assertSame(
			['error', 'No peer catalog answered the last pull. A peer did not: gone'],
			(new FederationPullDescription())->describe(pull: $pull)
		);
	}//end testEveryPeerFailingIsAnErrorAndAPeerWithoutUrlIsAPeer()

	/**
	 * A reason longer than the limit is cut and ends in an ellipsis; one at the limit is kept whole.
	 *
	 * @return void
	 */
	public function testALongReasonIsCutAtTheLimit(): void {
		$text  = new ReportText();
		$exact = str_repeat('a', ReportText::REASON_LIMIT);
		$long  = str_repeat('b', ReportText::REASON_LIMIT) . 'c';

		$this->assertSame($exact, $text->shorten(text: $exact));
		$this->assertSame(str_repeat('b', ReportText::REASON_LIMIT) . '...', $text->shorten(text: $long));
		$this->assertSame('word...', $text->shorten(text: 'word' . str_repeat(' ', ReportText::REASON_LIMIT) . 'tail'));
	}//end testALongReasonIsCutAtTheLimit()
}//end class
