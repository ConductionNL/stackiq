<?php

/**
 * Unit tests for the cross-app example sets the setup wizard offers.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Setup
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/setup-example-set-contract/specs/first-time-setup/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Setup;

use OCA\Stackiq\Service\Setup\ExampleSetOffer;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The offer lists the sets with a stackiq part and runs them through OpenRegister.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service\Setup
 *
 * @covers \OCA\Stackiq\Service\Setup\ExampleSetOffer
 */
class ExampleSetOfferTest extends TestCase {

	/**
	 * Only a set that carries a part of stackiq is offered, with its name and loaded state.
	 *
	 * @return void
	 */
	public function testOnlySetsWithAPartOfThisAppAreOffered(): void {
		$offer = new ExampleSetOffer(container: $this->containerWith(service: $this->fakeService()));

		$this->assertSame(
			expected: [['id' => 'conduction', 'name' => 'Conduction', 'loaded' => false, 'createsUsers' => true]],
			actual: $offer->rows()
		);

	}//end testOnlySetsWithAPartOfThisAppAreOffered()

	/**
	 * A dry run queues a check, a load an install; both answer 202.
	 *
	 * @return void
	 */
	public function testADryRunChecksAndALoadInstalls(): void {
		$service = $this->fakeService();
		$offer   = new ExampleSetOffer(container: $this->containerWith(service: $service));

		$check   = $offer->run(sets: ['conduction'], dryRun: true);
		$install = $offer->run(sets: ['conduction'], dryRun: false);

		$this->assertSame(expected: [['check', 'conduction'], ['install', 'conduction']], actual: $service->started);
		$this->assertSame(expected: 202, actual: $check['status']);
		$this->assertSame(expected: 202, actual: $install['status']);
		$this->assertTrue(condition: $install['data']['success']);
		$this->assertSame(expected: ['conduction' => ['id' => 'run-1']], actual: $install['data']['runs']);

	}//end testADryRunChecksAndALoadInstalls()

	/**
	 * A set OpenRegister reports as already running answers 409.
	 *
	 * @return void
	 */
	public function testASetAlreadyRunningAnswers409(): void {
		$service          = $this->fakeService();
		$service->outcome = 'busy';
		$offer            = new ExampleSetOffer(container: $this->containerWith(service: $service));

		$result = $offer->run(sets: ['conduction'], dryRun: false);

		$this->assertSame(expected: 409, actual: $result['status']);
		$this->assertFalse(condition: $result['data']['success']);

	}//end testASetAlreadyRunningAnswers409()

	/**
	 * A set without a stackiq part, or no set at all, is refused before OpenRegister is asked.
	 *
	 * @return void
	 */
	public function testASetWithoutAStackiqPartIsRefused(): void {
		$service = $this->fakeService();
		$offer   = new ExampleSetOffer(container: $this->containerWith(service: $service));

		$this->assertSame(expected: 404, actual: $offer->run(sets: ['other'], dryRun: false)['status']);
		$this->assertSame(expected: 404, actual: $offer->run(sets: [], dryRun: false)['status']);
		$this->assertSame(expected: [], actual: $service->started);

	}//end testASetWithoutAStackiqPartIsRefused()

	/**
	 * The first report after an install shows the new accounts once, as users; the next has none.
	 *
	 * @return void
	 */
	public function testTheRunReportShowsTheNewPasswordsOnce(): void {
		$service      = $this->fakeService();
		$service->run = ['status' => 'done', 'action' => 'install', 'passwords' => ['ann' => 'pw-1', 'bob' => 'pw-2']];
		$offer        = new ExampleSetOffer(container: $this->containerWith(service: $service));

		$first = $offer->report(set: 'conduction');
		$this->assertSame(expected: 200, actual: $first['status']);
		$this->assertSame(
			expected: [['username' => 'ann', 'password' => 'pw-1'], ['username' => 'bob', 'password' => 'pw-2']],
			actual: $first['data']['users']
		);
		$this->assertSame(expected: ['status' => 'done', 'action' => 'install'], actual: $first['data']['run']);

		$this->assertSame(expected: [], actual: $offer->report(set: 'conduction')['data']['users']);

	}//end testTheRunReportShowsTheNewPasswordsOnce()

	/**
	 * A set that never ran answers 404, and a set without a stackiq part is refused before OpenRegister is asked.
	 *
	 * @return void
	 */
	public function testNoReportForASetThatNeverRanOrIsNotOffered(): void {
		$service = $this->fakeService();
		$offer   = new ExampleSetOffer(container: $this->containerWith(service: $service));

		$this->assertSame(expected: 404, actual: $offer->report(set: 'conduction')['status']);
		$this->assertSame(expected: 404, actual: $offer->report(set: 'other')['status']);
		$this->assertSame(expected: ['conduction'], actual: $service->asked);

	}//end testNoReportForASetThatNeverRanOrIsNotOffered()

	/**
	 * Without OpenRegister's example-set service nothing is offered and a run answers 503.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterNothingIsOffered(): void {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no OpenRegister'));
		$offer = new ExampleSetOffer(container: $container);

		$this->assertSame(expected: [], actual: $offer->rows());
		$this->assertSame(expected: 503, actual: $offer->run(sets: ['conduction'], dryRun: false)['status']);
		$this->assertSame(expected: 503, actual: $offer->report(set: 'conduction')['status']);

	}//end testWithoutOpenRegisterNothingIsOffered()

	/**
	 * A container that hands out the given service under OpenRegister's name.
	 *
	 * @param object $service The service.
	 *
	 * @return ContainerInterface The container.
	 */
	private function containerWith(object $service): ContainerInterface {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->with(ExampleSetOffer::SERVICE)->willReturn($service);

		return $container;

	}//end containerWith()

	/**
	 * A stand-in for OpenRegister's example-set service that records what it was asked to start.
	 *
	 * @return object The stand-in.
	 */
	private function fakeService(): object {
		return new class {

			/**
			 * The started runs, as [action, set].
			 *
			 * @var array<int, array{0: string, 1: string}>
			 */
			public array $started = [];

			/**
			 * The outcome every start answers.
			 *
			 * @var string
			 */
			public string $outcome = 'queued';

			/**
			 * The last run status() answers, null when the set never ran.
			 *
			 * @var array<string, mixed>|null
			 */
			public ?array $run = null;

			/**
			 * The sets status() was asked for.
			 *
			 * @var array<int, string>
			 */
			public array $asked = [];

			/**
			 * The last run; like OpenRegister, it hands out the passwords once.
			 *
			 * @param string $set The set id.
			 *
			 * @return array<string, mixed>|null
			 */
			public function status(string $set): ?array {
				$this->asked[] = $set;
				$run           = $this->run;
				if ($this->run !== null) {
					unset($this->run['passwords']);
				}

				return $run;
			}

			/**
			 * The sets OpenRegister knows.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function sets(): array {
				return [
					['id' => 'conduction', 'apps' => ['pipelinq', 'stackiq'], 'loaded' => false, 'run' => null],
					['id' => 'other', 'apps' => ['pipelinq'], 'loaded' => true, 'run' => null],
				];
			}

			/**
			 * Record a start and answer the outcome.
			 *
			 * @param string $action The action.
			 * @param string $set    The set id.
			 *
			 * @return array<string, mixed>
			 */
			public function start(string $action, string $set): array {
				$this->started[] = [$action, $set];
				$run             = null;
				if ($this->outcome === 'queued') {
					$run = ['id' => 'run-1'];
				}

				return ['outcome' => $this->outcome, 'message' => $action.' '.$set, 'run' => $run];
			}
		};

	}//end fakeService()
}//end class
