<?php

/**
 * ContactPersonUserDetailsAnswer: the rows and the failure answer.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ContactPersonUserDetailsAnswer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The answer over a mocked logger.
 */
#[CoversClass(\OCA\Stackiq\Service\ContactPersonUserDetailsAnswer::class)]
class ContactPersonUserDetailsAnswerTest extends TestCase {

	/**
	 * Each contact person becomes one array of its id, uuid, object, register, schema and dates.
	 *
	 * @return void
	 */
	public function testEachContactPersonBecomesOneRow(): void {
		$person = new class {
			public function getId(): int { return 7; }
			public function getUuid(): string { return 'u-7'; }
			public function getObject(): array { return ['name' => 'Anna']; }
			public function getRegister(): string { return 'r'; }
			public function getSchema(): string { return 's'; }
			public function getCreated(): string { return '2026-12-01'; }
			public function getModified(): string { return '2026-12-02'; }
		};

		$answer = new ContactPersonUserDetailsAnswer(logger: $this->createMock(LoggerInterface::class));

		$this->assertSame(
			[['id' => 7, 'uuid' => 'u-7', 'object' => ['name' => 'Anna'], 'register' => 'r', 'schema' => 's', 'created' => '2026-12-01', 'modified' => '2026-12-02']],
			$answer->rows(contactPersons: [$person])
		);
		$this->assertSame([], $answer->rows(contactPersons: []));
	}//end testEachContactPersonBecomesOneRow()

	/**
	 * A failed lookup is logged with its organisation and answered with a 500 that names the failure.
	 *
	 * @return void
	 */
	public function testAFailureIsLoggedAndAnsweredWithA500(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains('Failed to get contact persons with user details'),
			$this->callback(static fn (array $context): bool => $context['organizationUuid'] === 'org-1' && $context['error'] === 'down')
		);

		$response = (new ContactPersonUserDetailsAnswer(logger: $logger))->failure(exception: new RuntimeException('down'), organizationUuid: 'org-1');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['success' => false, 'message' => 'Failed to get contact persons with user details: down'], $response->getData());
	}//end testAFailureIsLoggedAndAnsweredWithA500()
}//end class
